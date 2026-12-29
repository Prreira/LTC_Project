import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.FileAlreadyExistsException;
import java.nio.file.Files;
import java.nio.file.Path;

import static java.nio.file.LinkOption.NOFOLLOW_LINKS;

public class ExportarCsvDocentes {
    private static final String CABECALHO = "numero_mecanografico;nome;email;ativo";

    public static void exportar(Docente[] docentes, Path destino) throws IOException {
        Path saida = destino.toAbsolutePath().normalize();
        if (Files.exists(saida, NOFOLLOW_LINKS)) {
            throw new FileAlreadyExistsException(saida.toString());
        }

        var fila = new FilaDocentes();
        for (Docente docente : docentes) {
            fila.inserir(docente);
        }

        Path temporario = Files.createTempFile(saida.getParent(), ".docentes-", ".tmp");
        try {
            try (var escritor = Files.newBufferedWriter(temporario, StandardCharsets.UTF_8)) {
                escritor.write(CABECALHO);
                escritor.newLine();

                while (!fila.estaVazia()) {
                    Docente docente = fila.retirarPrimeiro();
                    escritor.write(String.join(";",
                            campoCsv(docente.numeroMecanografico()),
                            campoCsv(docente.nome()),
                            campoCsv(docente.email()),
                            docente.ativo() ? "1" : "0"));
                    escritor.newLine();
                }
            }

            Files.move(temporario, saida);
        } finally {
            Files.deleteIfExists(temporario);
        }
    }

    private static String campoCsv(String campo) throws IOException {
        if (campo.indexOf('\r') >= 0 || campo.indexOf('\n') >= 0) {
            throw new IOException("O CSV de docentes não admite quebras de linha dentro de campos.");
        }
        if (campo.indexOf(';') >= 0 || campo.indexOf('"') >= 0) {
            return "\"" + campo.replace("\"", "\"\"") + "\"";
        }
        return campo;
    }
}
