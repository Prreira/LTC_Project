import com.microsoft.sqlserver.jdbc.SQLServerDataSource;
import java.io.IOException;
import java.net.URISyntaxException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.sql.Connection;
import java.sql.SQLException;
import java.util.Properties;

final class LigacaoSqlServer {
    static Connection ligar(String palavraPasse) throws SQLException {
        Properties configuracao = lerConfiguracao();
        String servidor = valor(configuracao, "LTC_DB_HOST", "localhost");
        String base = valor(configuracao, "LTC_DB_NAME", "LTC_Presencas");
        String utilizador = valor(configuracao, "LTC_DB_USER", "ltc_java");
        String portaTexto = valor(configuracao, "LTC_DB_PORT", "1433");
        if (!servidor.matches("[A-Za-z0-9._-]+") || !base.matches("[A-Za-z0-9_]{1,128}")
                || !portaTexto.matches("[0-9]{1,5}")) {
            throw new SQLException("Configuração SQL inválida. Verifica LTC_DB_HOST, LTC_DB_PORT e LTC_DB_NAME.");
        }
        int porta = Integer.parseInt(portaTexto);
        if (porta < 1 || porta > 65535) {
            throw new SQLException("A porta do SQL Server tem de estar entre 1 e 65535.");
        }

        var fonte = new SQLServerDataSource();
        fonte.setServerName(servidor);
        fonte.setPortNumber(porta);
        fonte.setDatabaseName(base);
        fonte.setEncrypt("true");
        fonte.setTrustServerCertificate(true);
        fonte.setSocketTimeout(15_000);
        return fonte.getConnection(utilizador, palavraPasse);
    }

    private static String valor(Properties configuracao, String nome, String padrao) {
        String configurado = System.getenv(nome);
        return configurado == null || configurado.isEmpty()
                ? configuracao.getProperty(nome, padrao).strip() : configurado;
    }

    private static Properties lerConfiguracao() throws SQLException {
        var configuracao = new Properties();
        try {
            Path origem = Path.of(LigacaoSqlServer.class.getProtectionDomain().getCodeSource().getLocation().toURI());
            Path caminho = Files.isDirectory(origem)
                    ? Path.of("config.properties") : origem.resolveSibling("config.properties");
            if (Files.notExists(caminho)) {
                return configuracao;
            }
            try (var leitor = Files.newBufferedReader(caminho)) {
                configuracao.load(leitor);
            }
        } catch (IOException | URISyntaxException | IllegalArgumentException erro) {
            throw new SQLException("Não foi possível ler config.properties.", erro);
        }
        return configuracao;
    }
}
