import java.sql.Connection;
import java.sql.SQLException;
import java.time.Instant;
import java.time.LocalDate;
import java.time.LocalTime;
import java.time.ZoneId;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.Comparator;
import java.util.List;
import java.util.TimeZone;

public class AulasElegiveis {
    private static final ZoneId LISBOA = ZoneId.of("Europe/Lisbon");

    public record Aula(
            String codigo, String disciplina, String turma, String sala,
            LocalDate data, LocalTime inicio, LocalTime fim, String presenca) {
    }

    public static List<Aula> listar(Connection ligacao, String numero) throws SQLException {
        Instant agora;
        try (var consulta = ligacao.prepareStatement("SELECT SYSUTCDATETIME()");
             var resultado = consulta.executeQuery()) {
            resultado.next();
            var utc = Calendar.getInstance(TimeZone.getTimeZone("UTC"));
            agora = resultado.getTimestamp(1, utc).toInstant();
        }

        String sql = """
                SELECT a.codigo_aula, a.data_aula, a.estado AS estado_aula,
                       h.codigo_disciplina, h.codigo_turma, h.codigo_sala,
                       h.hora_inicio, h.hora_fim, p.estado AS estado_presenca
                FROM dbo.aulas AS a
                JOIN dbo.horarios AS h ON h.codigo_horario = a.codigo_horario
                LEFT JOIN dbo.presencas AS p ON p.codigo_aula = a.codigo_aula
                    AND p.numero_mecanografico = h.numero_mecanografico
                WHERE h.numero_mecanografico = ?
                """;

        List<Aula> aulas = new ArrayList<>();
        try (var consulta = ligacao.prepareStatement(sql)) {
            consulta.setString(1, numero);

            try (var resultado = consulta.executeQuery()) {
                while (resultado.next()) {
                    if (!"PREVISTA".equals(resultado.getString("estado_aula"))) {
                        continue;
                    }

                    LocalDate data = resultado.getDate("data_aula").toLocalDate();
                    LocalTime inicio = resultado.getTime("hora_inicio").toLocalTime();
                    LocalTime fim = resultado.getTime("hora_fim").toLocalTime();
                    if (dentroDaJanela(agora, data, inicio, fim)) {
                        aulas.add(new Aula(
                                resultado.getString("codigo_aula"),
                                resultado.getString("codigo_disciplina"),
                                resultado.getString("codigo_turma"),
                                resultado.getString("codigo_sala"),
                                data, inicio, fim,
                                resultado.getString("estado_presenca")));
                    }
                }
            }
        }

        ordenar(aulas);
        return aulas;
    }

    static boolean dentroDaJanela(Instant agora, LocalDate data, LocalTime inicio, LocalTime fim) {
        Instant abertura = data.atTime(inicio).atZone(LISBOA).toInstant().minusSeconds(900);
        Instant fecho = data.atTime(fim).atZone(LISBOA).toInstant();
        return !agora.isBefore(abertura) && agora.isBefore(fecho);
    }

    private static void ordenar(List<Aula> aulas) {
        Comparator<Aula> ordem = Comparator.comparing(Aula::data)
                .thenComparing(Aula::inicio)
                .thenComparing(Aula::codigo);

        Aula[] vetor = aulas.toArray(Aula[]::new);
        OrdenacaoVetores.insercao(vetor, ordem);
        java.util.Collections.copy(aulas, List.of(vetor));
    }
}
