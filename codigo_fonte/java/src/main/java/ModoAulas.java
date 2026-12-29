import java.io.IOException;
import java.util.Comparator;
import java.util.Locale;

final class ModoAulas {
    private static final Comparator<Aula> POR_CODIGO = Comparator.comparing(Aula::codigo);
    private static final Comparator<Aula> POR_DATA = Comparator.comparing(Aula::data).thenComparing(POR_CODIGO);

    static void executar(Aula[] aulas) throws IOException {
        boolean ordenadoPorCodigo = OrdenacaoVetores.estaOrdenado(aulas, POR_CODIGO);
        System.out.println("Aulas carregadas: " + aulas.length);
        System.out.println("Comandos: listar, ordenar codigo, ordenar data, "
                + "sequencial <código>, binaria <código>, sair");
        while (true) {
            var comando = ModoTecnico.lerComando("Aulas");
            String argumento = comando.argumento();
            switch (comando.nome()) {
                case "listar" -> {
                    for (int i = 0; i < aulas.length && ModoTecnico.continuarListagem(i, aulas.length); i++) {
                        System.out.println(descrever(aulas[i]));
                    }
                    System.out.println("Aulas carregadas: " + aulas.length);
                }
                case "ordenar" -> {
                    switch (argumento) {
                        case "codigo" -> {
                            ordenar(aulas, POR_CODIGO, "código");
                            ordenadoPorCodigo = true;
                        }
                        case "data" -> {
                            ordenar(aulas, POR_DATA, "data e código em caso de empate");
                            ordenadoPorCodigo = false;
                        }
                        default -> System.out.println("Usa ordenar codigo ou ordenar data.");
                    }
                }
                case "sequencial", "binaria" ->
                        pesquisar(aulas, argumento, "binaria".equals(comando.nome()), ordenadoPorCodigo);
                case "sair" -> {
                    return;
                }
                default -> System.out.println("Comando desconhecido.");
            }
        }
    }

    private static void ordenar(Aula[] aulas, Comparator<Aula> comparador, String chave) {
        long comparacoes = OrdenacaoVetores.insercao(aulas, comparador);
        System.out.println("Algoritmo: Insertion Sort");
        System.out.println("Chave: " + chave);
        System.out.println("Aulas ordenadas: " + aulas.length);
        System.out.println("Comparações: " + comparacoes);
    }

    private static void pesquisar(Aula[] aulas, String codigo, boolean binaria, boolean ordenadoPorCodigo) {
        String chave = codigo.strip().toUpperCase(Locale.ROOT);
        if (!chave.matches("[A-Z0-9_-]{1,20}")) {
            System.err.println("Indica um código de aula válido.");
            return;
        }
        if (binaria && !ordenadoPorCodigo) {
            System.err.println("Pesquisa binária indisponível: as aulas têm de estar "
                    + "ordenadas por código crescente.");
            return;
        }

        var resultado = binaria
                ? PesquisaVetores.binaria(aulas, chave, Aula::codigo)
                : PesquisaVetores.sequencial(aulas, chave, Aula::codigo);
        Aula aula = resultado.registo();
        ModoTecnico.mostrarResultado(binaria ? "pesquisa binária" : "pesquisa sequencial",
                "código da aula " + chave, "Aulas carregadas", aulas.length,
                aula == null ? "Aula não encontrada." : "Aula encontrada: " + descrever(aula),
                resultado.comparacoes());
    }

    private static String descrever(Aula aula) {
        return "%s | Horário: %s | Data: %s | Estado: %s"
                .formatted(aula.codigo(), aula.codigoHorario(), aula.data(), aula.estado());
    }
}
