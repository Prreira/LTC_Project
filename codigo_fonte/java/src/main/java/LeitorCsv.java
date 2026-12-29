import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.LocalDate;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.Locale;
import java.util.List;

final class LeitorCsv {
    @FunctionalInterface
    interface Converter<T> {
        T converter(List<String> campos, int numeroLinha) throws IOException;
    }

    private static <T> List<T> ler(Path caminho, List<String> cabecalho, String entidade,
                          Converter<T> converter) throws IOException {
        List<T> registos = new ArrayList<>();
        try (var leitor = Files.newBufferedReader(caminho, StandardCharsets.UTF_8)) {
            String primeiraLinha = leitor.readLine();
            if (primeiraLinha != null && primeiraLinha.startsWith("\uFEFF")) {
                primeiraLinha = primeiraLinha.substring(1);
            }
            if (primeiraLinha == null || !lerCampos(primeiraLinha, 1).equals(cabecalho)) {
                throw new IOException("Cabeçalho do CSV de " + entidade + " incorreto.");
            }

            int numeroLinha = 1;
            String linha;
            while ((linha = leitor.readLine()) != null) {
                numeroLinha++;
                if (linha.isBlank()) {
                    continue;
                }

                List<String> campos = lerCampos(linha, numeroLinha);
                if (campos.size() != cabecalho.size()) {
                    throw erro(numeroLinha, "São esperados " + cabecalho.size() + " campos.");
                }
                registos.add(converter.converter(campos, numeroLinha));
            }
        }
        return registos;
    }

    private static List<String> lerCampos(String linha, int numeroLinha) throws IOException {
        List<String> campos = new ArrayList<>();
        int posicao = 0;

        while (true) {
            if (posicao < linha.length() && linha.charAt(posicao) == '"') {
                var campo = new StringBuilder();
                boolean fechado = false;
                posicao++;

                while (posicao < linha.length()) {
                    char caracter = linha.charAt(posicao++);
                    if (caracter != '"') {
                        campo.append(caracter);
                    } else if (posicao < linha.length() && linha.charAt(posicao) == '"') {
                        campo.append('"');
                        posicao++;
                    } else {
                        fechado = true;
                        break;
                    }
                }

                if (!fechado || (posicao < linha.length() && linha.charAt(posicao) != ';')) {
                    throw erro(numeroLinha, "Campo entre aspas inválido.");
                }
                campos.add(campo.toString());
            } else {
                int separador = linha.indexOf(';', posicao);
                int fim = separador < 0 ? linha.length() : separador;
                String campo = linha.substring(posicao, fim);
                if (campo.indexOf('"') >= 0) {
                    throw erro(numeroLinha, "Aspas inesperadas no campo.");
                }
                campos.add(campo);
                posicao = fim;
            }

            if (posicao == linha.length()) {
                return campos;
            }
            posicao++;
        }
    }

    private static IOException erro(int numeroLinha, String mensagem) {
        return new IOException("Linha " + numeroLinha + ": " + mensagem);
    }

    static Docente[] lerDocentes(Path caminho) throws IOException {
        var cabecalho = List.of("numero_mecanografico", "nome", "email", "ativo");
        return ler(caminho, cabecalho, "docentes", LeitorCsv::converterDocente)
                .toArray(Docente[]::new);
    }

    private static Docente converterDocente(List<String> campos, int numeroLinha) throws IOException {
        String numero = campos.get(0).strip();
        String ativo = campos.get(3).strip();
        if (!numero.matches("[0-9]{6}")) {
            throw erro(numeroLinha, "Número mecanográfico inválido.");
        }
        if (!ativo.equals("0") && !ativo.equals("1")) {
            throw erro(numeroLinha, "O campo ativo deve ser 0 ou 1.");
        }
        return new Docente(numero, campos.get(1).strip(), campos.get(2).strip(), ativo.equals("1"));
    }

    static Aula[] lerAulas(Path caminho) throws IOException {
        var cabecalho = List.of("codigo_aula", "codigo_horario", "data_aula", "estado");
        return ler(caminho, cabecalho, "aulas", LeitorCsv::converterAula)
                .toArray(Aula[]::new);
    }

    private static Aula converterAula(List<String> campos, int numeroLinha) throws IOException {
        String codigo = campos.get(0).strip().toUpperCase(Locale.ROOT);
        String codigoHorario = campos.get(1).strip().toUpperCase(Locale.ROOT);
        if (!codigo.matches("[A-Z0-9_-]{1,20}") || !codigoHorario.matches("[A-Z0-9_-]{1,20}")) {
            throw erro(numeroLinha, "Código de aula ou de horário inválido.");
        }

        LocalDate data;
        try {
            data = LocalDate.parse(campos.get(2).strip());
        } catch (DateTimeParseException erro) {
            throw erro(numeroLinha, "Data da aula inválida. Usa AAAA-MM-DD.");
        }

        String estado = campos.get(3).strip().toUpperCase(Locale.ROOT);
        if (!estado.equals("PREVISTA") && !estado.equals("REALIZADA") && !estado.equals("CANCELADA")) {
            throw erro(numeroLinha, "Estado da aula inválido.");
        }
        return new Aula(codigo, codigoHorario, data, estado);
    }
}
