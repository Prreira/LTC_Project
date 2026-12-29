import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.FileAlreadyExistsException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardOpenOption;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.Random;
import java.util.function.BiFunction;

final class Medicoes {
    static final int AQUECIMENTOS = 5;
    static final int REPETICOES = 10;

    private final Path destino;
    private final String origem;
    private final List<String> linhas = new ArrayList<>();

    Medicoes(Path origem, Path destino) throws IOException {
        if (Files.exists(destino)) {
            throw new FileAlreadyExistsException(destino.toString());
        }
        this.destino = destino;
        this.origem = "\"" + origem.getFileName().toString().replace("\"", "\"\"") + "\"";
        linhas.add("ficheiro;cenario;algoritmo;docentes;repeticao;operacoes;tempo_ns;comparacoes");
    }

    void adicionar(String cenario, String algoritmo, int docentes, int repeticao,
                   int operacoes, long tempo, long comparacoes) {
        linhas.add(origem + ";" + cenario + ";" + algoritmo + ";" + docentes
                + ";" + repeticao + ";" + operacoes + ";" + tempo + ";" + comparacoes);
    }

    void guardar(String descricao) throws IOException {
        Files.write(destino, linhas, StandardCharsets.UTF_8, StandardOpenOption.CREATE_NEW);
        System.out.println(descricao);
        System.out.printf("Por algoritmo e cenário: %d aquecimentos e %d medições.%n",
                AQUECIMENTOS, REPETICOES);
        System.out.println("Medições guardadas: " + (linhas.size() - 1));
        System.out.println("CSV de tempos brutos (ns): " + destino);
    }

    static void ordenacoes(Docente[] docentes, Path origem, Path destino) throws IOException {
        record Cenario(String nome, Docente[] entrada) {}
        var medicoes = new Medicoes(origem, destino);

        Docente[] ordenados = OrdenacaoDocentes.copiaOrdenadaPorNumero(docentes);
        Docente[] inversos = ordenados.clone();
        for (int i = 0, j = inversos.length - 1; i < j; i++, j--) {
            OrdenacaoDocentes.trocar(inversos, i, j);
        }

        List<Cenario> cenarios = List.of(
                new Cenario("original", docentes),
                new Cenario("ordenado", ordenados),
                new Cenario("inverso", inversos)
        );
        for (Cenario cenario : cenarios) {
            for (var algoritmo : OrdenacaoDocentes.ALGORITMOS) {
                for (int i = 0; i < AQUECIMENTOS; i++) {
                    algoritmo.ordenar().applyAsLong(cenario.entrada().clone());
                }

                for (int repeticao = 1; repeticao <= REPETICOES; repeticao++) {
                    Docente[] copia = cenario.entrada().clone();
                    long inicio = System.nanoTime();
                    long comparacoes = algoritmo.ordenar().applyAsLong(copia);
                    long tempo = System.nanoTime() - inicio;

                    if (!OrdenacaoDocentes.estaOrdenadoPorNumero(copia)) {
                        throw new IOException("A ordenação falhou no ensaio: " + algoritmo.nome());
                    }

                    medicoes.adicionar(cenario.nome(), algoritmo.nome(), docentes.length,
                            repeticao, 1, tempo, comparacoes);
                }
            }
        }

        medicoes.guardar("Docentes por cenário: " + docentes.length);
    }

    private static final int CONSULTAS = 1_000;

    private record Pesquisa(String nome, BiFunction<Docente[], String, PesquisaVetores.Resultado<Docente>> procurar) {}
    private record Cenario(String nome, String[] chaves, int encontrados) {}
    private record Lote(long comparacoes, int encontrados) {}

    private static final List<Pesquisa> PESQUISAS = List.of(
            new Pesquisa("Pesquisa sequencial", PesquisaVetores::sequencial),
            new Pesquisa("Pesquisa binária", PesquisaVetores::binaria)
    );

    static void pesquisas(Docente[] docentes, Path origem, Path destino) throws IOException {
        var medicoes = new Medicoes(origem, destino);
        if (docentes.length == 0) {
            throw new IOException("O ensaio requer docentes para preparar pesquisas com sucesso.");
        }

        Docente[] ordenados = OrdenacaoDocentes.copiaOrdenadaPorNumero(docentes);
        List<Cenario> cenarios = List.of(
                new Cenario("sucesso", prepararChavesExistentes(ordenados), CONSULTAS),
                new Cenario("insucesso", prepararChavesAusentes(ordenados), 0)
        );
        for (Cenario cenario : cenarios) {
            for (Pesquisa algoritmo : PESQUISAS) {
                for (int i = 0; i < AQUECIMENTOS; i++) {
                    executarLote(algoritmo, ordenados, cenario.chaves());
                }
                for (int repeticao = 1; repeticao <= REPETICOES; repeticao++) {
                    long inicio = System.nanoTime();
                    Lote lote = executarLote(algoritmo, ordenados, cenario.chaves());
                    long tempo = System.nanoTime() - inicio;
                    if (lote.encontrados() != cenario.encontrados()) {
                        throw new IOException("Número de resultados incorreto no ensaio: "
                                + algoritmo.nome() + " / " + cenario.nome());
                    }
                    medicoes.adicionar(cenario.nome(), algoritmo.nome(), docentes.length,
                            repeticao, CONSULTAS, tempo, lote.comparacoes());
                }
            }
        }

        medicoes.guardar("Docentes: %d | Consultas por lote: %d".formatted(docentes.length, CONSULTAS));
    }

    private static String[] prepararChavesExistentes(Docente[] ordenados) {
        String[] chaves = new String[CONSULTAS];
        chaves[0] = ordenados[0].numeroMecanografico();
        chaves[1] = ordenados[ordenados.length - 1].numeroMecanografico();
        Random aleatorio = new Random(42);
        for (int i = 2; i < chaves.length; i++) {
            chaves[i] = ordenados[aleatorio.nextInt(ordenados.length)].numeroMecanografico();
        }
        return chaves;
    }

    private static String[] prepararChavesAusentes(Docente[] ordenados) throws IOException {
        String[] chaves = new String[CONSULTAS];
        int usadas = 0;
        int numero = 0;
        // O passo é coprimo com 1 000 000, o que permite testar todas as chaves sem repetir.
        for (int i = 0; i < 1_000_000 && usadas < chaves.length; i++) {
            String chave = String.format(Locale.ROOT, "%06d", numero);
            if (PesquisaVetores.binaria(ordenados, chave).registo() == null) {
                chaves[usadas++] = chave;
            }
            numero = (numero + 7_919) % 1_000_000;
        }
        if (usadas == 0) {
            throw new IOException("Não há números mecanográficos livres para preparar o lote de insucesso.");
        }
        for (int i = usadas; i < chaves.length; i++) {
            chaves[i] = chaves[i % usadas];
        }
        return chaves;
    }

    private static Lote executarLote(Pesquisa algoritmo, Docente[] docentes, String[] chaves) {
        long comparacoes = 0;
        int encontrados = 0;
        for (String chave : chaves) {
            PesquisaVetores.Resultado<Docente> resultado = algoritmo.procurar().apply(docentes, chave);
            comparacoes += resultado.comparacoes();
            if (resultado.registo() != null) {
                encontrados++;
            }
        }
        return new Lote(comparacoes, encontrados);
    }
}
