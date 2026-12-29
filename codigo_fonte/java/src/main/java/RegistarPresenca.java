import java.sql.Connection;
import java.sql.SQLException;
import java.sql.Timestamp;
import java.time.Instant;
import java.time.LocalDate;
import java.time.LocalTime;
import java.time.ZoneId;
import java.time.temporal.ChronoUnit;
import java.util.Calendar;
import java.util.TimeZone;

public class RegistarPresenca {
    private static final ZoneId LISBOA = ZoneId.of("Europe/Lisbon");

    public static String registar(Connection ligacao, String numero, String codigoAula)
            throws SQLException {
        var utc = Calendar.getInstance(TimeZone.getTimeZone("UTC"));
        int isolamentoAnterior = ligacao.getTransactionIsolation();

        ligacao.setTransactionIsolation(Connection.TRANSACTION_SERIALIZABLE);
        ligacao.setAutoCommit(false);

        try {
            LocalDate data;
            LocalTime inicio;
            LocalTime fim;
            Instant agora;

            String consultarAula = """
                    SELECT a.data_aula, a.estado, h.hora_inicio, h.hora_fim,
                           SYSUTCDATETIME() AS agora_utc
                    FROM dbo.aulas AS a
                    JOIN dbo.horarios AS h ON h.codigo_horario = a.codigo_horario
                    JOIN dbo.docentes AS d
                        ON d.numero_mecanografico = h.numero_mecanografico
                    WHERE a.codigo_aula = ? AND d.numero_mecanografico = ?
                      AND d.ativo = 1
                    """;

            try (var consulta = ligacao.prepareStatement(consultarAula)) {
                consulta.setString(1, codigoAula);
                consulta.setString(2, numero);

                try (var resultado = consulta.executeQuery()) {
                    if (!resultado.next() || !"PREVISTA".equals(resultado.getString("estado"))) {
                        ligacao.rollback();
                        return "A aula já não está disponível para este docente.";
                    }

                    data = resultado.getDate("data_aula").toLocalDate();
                    inicio = resultado.getTime("hora_inicio").toLocalTime();
                    fim = resultado.getTime("hora_fim").toLocalTime();
                    agora = resultado.getTimestamp("agora_utc", utc).toInstant();
                }
            }

            String consultarPresenca = """
                    SELECT estado, instante_presenca_utc
                    FROM dbo.presencas WITH (UPDLOCK, HOLDLOCK)
                    WHERE numero_mecanografico = ? AND codigo_aula = ?
                    """;

            try (var consulta = ligacao.prepareStatement(consultarPresenca)) {
                consulta.setString(1, numero);
                consulta.setString(2, codigoAula);

                try (var resultado = consulta.executeQuery()) {
                    if (resultado.next()) {
                        String estado = resultado.getString("estado");
                        Instant instante = resultado
                                .getTimestamp("instante_presenca_utc", utc).toInstant();
                        ligacao.rollback();
                        return String.format("Presença existente: %s | %s",
                                estado, instante.atZone(LISBOA));
                    }
                }
            }

            if (!AulasElegiveis.dentroDaJanela(agora, data, inicio, fim)) {
                ligacao.rollback();
                return "O registo já não está disponível para esta aula.";
            }

            String inserirPresenca = """
                    INSERT INTO dbo.presencas
                        (numero_mecanografico, codigo_aula, instante_presenca_utc, estado, origem)
                    VALUES (?, ?, ?, 'REGISTADA', 'JAVA')
                    """;

            try (var inserir = ligacao.prepareStatement(inserirPresenca)) {
                inserir.setString(1, numero);
                inserir.setString(2, codigoAula);
                inserir.setTimestamp(3, Timestamp.from(agora.truncatedTo(ChronoUnit.SECONDS)), utc);
                inserir.executeUpdate();
            }

            ligacao.commit();
            return "Presença registada para " + codigoAula + ".";
        } catch (SQLException erro) {
            ligacao.rollback();
            throw erro;
        } finally {
            ligacao.setAutoCommit(true);
            ligacao.setTransactionIsolation(isolamentoAnterior);
        }
    }
}
