import at.favre.lib.crypto.bcrypt.BCrypt;

import java.nio.CharBuffer;
import java.nio.charset.StandardCharsets;
import java.sql.Connection;
import java.sql.SQLException;

public class AutenticacaoDocente {
    public static String verificar(Connection ligacao, String numero, char[] palavraPasse)
            throws SQLException {
        String sql = """
                SELECT d.ativo, c.palavra_passe_hash
                FROM dbo.docentes AS d
                LEFT JOIN dbo.contas AS c
                    ON c.numero_mecanografico = d.numero_mecanografico
                    AND c.perfil = 'DOCENTE'
                WHERE d.numero_mecanografico = ?
                """;

        try (var consulta = ligacao.prepareStatement(sql)) {
            consulta.setString(1, numero);

            try (var resultado = consulta.executeQuery()) {
                if (!resultado.next()) {
                    return "Docente inexistente.";
                }
                if (!resultado.getBoolean("ativo")) {
                    return "Docente inativo.";
                }

                String hash = resultado.getString("palavra_passe_hash");
                if (hash == null) {
                    return "A conta do docente ainda não foi ativada.";
                }

                boolean valida = StandardCharsets.UTF_8
                        .encode(CharBuffer.wrap(palavraPasse)).remaining() <= 72
                        && BCrypt.verifyer().verify(palavraPasse, hash).verified;

                return valida ? null : "Palavra-passe do docente incorreta.";
            }
        }
    }
}