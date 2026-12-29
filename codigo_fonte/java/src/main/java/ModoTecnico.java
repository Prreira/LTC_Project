import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.nio.file.FileAlreadyExistsException;
import java.nio.file.InvalidPathException;
import java.nio.file.Path;

public class ModoTecnico {
    private static final int REGISTOS_POR_PAGINA = 20;
    private static final BufferedReader ENTRADA = new BufferedReader(new InputStreamReader(System.in));

    record Comando(String nome, String argumento) {
        boolean numeroValido() {
            return argumento.matches("[0-9]{6}");
        }
    }

    static Comando lerComando(String menu) throws IOException {
        System.out.print(menu + "> ");
        System.out.flush();
        String linha = ENTRADA.readLine();
        if (linha == null) {
            return new Comando("sair", "");
        }
        String[] campos = linha.strip().split("\\s+", 2);
        return new Comando(campos[0], campos.length == 2 ? campos[1] : "");
    }

    public static void main(String[] args) {
        String opcao = args.length >= 2 ? args[1] : "";
        boolean precisaArgumento = switch (opcao) {
            case "--binaria", "--medir", "--medir-pesquisas", "--lista",
                    "--sondagem" -> true;
            case "--dispersao" -> args.length == 3;
            default -> false;
        };
        if (args.length == 0 || (precisaArgumento ? args.length != 3 : args.length > 2)) {
            System.err.println("Utilização: ModoTecnico <ficheiro CSV> "
                    + "[<número> | --ordenar | --bubble | --selection | --heap | --comparar "
                    + "| --binaria <número> | --medir <destino.csv> | --lista <número> | --selecao "
                    + "| --medir-pesquisas <destino.csv> "
                    + "| --dispersao [capacidade] | --sondagem <capacidade> | --arvore | --arvore-vazia"
                    + " | --aulas]");
            System.exit(1);
        }

        try {
            Path origem = Path.of(args[0]);
            if (opcao.equals("--aulas")) {
                ModoAulas.executar(LeitorCsv.lerAulas(origem));
                return;
            }

            Docente[] docentes = LeitorCsv.lerDocentes(origem);
            if (args.length == 1) {
                listar(docentes);
                return;
            }
            switch (opcao) {
                case "--medir" -> Medicoes.ordenacoes(docentes, origem, Path.of(args[2]));
                case "--medir-pesquisas" -> Medicoes.pesquisas(docentes, origem, Path.of(args[2]));
                case "--lista" -> testarLista(docentes, args[2]);
                case "--binaria" -> pesquisarBinaria(docentes, args[2]);
                case "--comparar" -> compararOrdenacoes(docentes);
                case "--selecao" -> gerirSelecao(docentes);
                case "--sondagem", "--dispersao" -> {
                    if (args.length == 2) {
                        ModoDispersao.executar(docentes);
                    } else {
                        executarDispersao(docentes, opcao.equals("--sondagem"), args[2]);
                    }
                }
                case "--arvore", "--arvore-vazia" -> executarArvore(docentes, opcao.equals("--arvore"));
                default -> ordenarOuPesquisar(opcao, docentes);
            }
        } catch (FileAlreadyExistsException erro) {
            System.err.println("O CSV de medições já existe. Escolhe outro destino.");
            System.exit(1);
        } catch (IOException | InvalidPathException erro) {
            String mensagem = opcao.equals("--medir") || opcao.equals("--medir-pesquisas")
                    ? "Não foi possível concluir a medição: "
                    : "Não foi possível ler o CSV: ";
            System.err.println(mensagem + erro.getMessage());
            System.exit(1);
        }
    }

    private static void pesquisarBinaria(Docente[] docentes, String numero) {
        if (!OrdenacaoDocentes.estaOrdenadoPorNumero(docentes)) {
            System.err.println("Pesquisa binária indisponível: os docentes têm de estar "
                    + "ordenados por número mecanográfico crescente.");
            System.exit(1);
        }
        mostrarPesquisa("pesquisa binária", numero, docentes.length,
                PesquisaVetores.binaria(docentes, numero));
    }

    private static void executarDispersao(Docente[] docentes, boolean sondagem, String capacidadeTexto)
            throws IOException {
        int capacidade;
        try {
            capacidade = Integer.parseInt(capacidadeTexto);
        } catch (NumberFormatException erro) {
            capacidade = 0;
        }
        if (capacidade < 1) {
            System.err.println("Indica uma capacidade inteira positiva.");
            System.exit(1);
        }

        if (sondagem) {
            ModoDispersao.executar(docentes, new TabelaDispersaoSondagemLinear(capacidade), "sondagem linear");
        } else {
            ModoDispersao.executar(docentes, new TabelaDispersaoEncadeada(capacidade), "encadeamento");
        }
    }

    private static void executarArvore(Docente[] docentes, boolean carregar) throws IOException {
        var arvore = new ArvoreDocentes();
        if (carregar) {
            for (Docente docente : docentes) {
                arvore.inserir(docente);
            }
            System.out.println("Chaves repetidas ignoradas na carga: " + (docentes.length - arvore.tamanho()));
        }

        System.out.println("Árvore binária de pesquisa por número mecanográfico");
        mostrarEstadoArvore(arvore);
        System.out.println("Comandos: inserir <número>, procurar <número>, listar, estado, sair");
        while (true) {
            var comando = lerComando("Árvore");
            String argumento = comando.argumento();
            switch (comando.nome()) {
                case "listar" -> listar(arvore.listarEmOrdem());
                case "estado" -> mostrarEstadoArvore(arvore);
                case "sair" -> {
                    return;
                }
                case "inserir", "procurar" -> {
                    if (!comando.numeroValido()) {
                        System.out.println("Indica um número mecanográfico de seis algarismos.");
                        continue;
                    }
                    if ("inserir".equals(comando.nome())) {
                        Docente docente = PesquisaVetores.sequencial(docentes, argumento).registo();
                        if (docente == null) {
                            System.out.println("Docente não encontrado no CSV: " + argumento);
                        } else if (arvore.inserir(docente)) {
                            System.out.println("Docente inserido: " + argumento);
                        } else {
                            System.out.println("Chave repetida: " + argumento);
                        }
                    } else {
                        mostrarPesquisa("árvore binária de pesquisa", argumento,
                                arvore.tamanho(), arvore.procurar(argumento));
                    }
                }
                default -> System.out.println("Comando desconhecido.");
            }
        }
    }

    private static void mostrarEstadoArvore(ArvoreDocentes arvore) {
        System.out.printf("Docentes na árvore: %d | Altura: %d níveis%n",
                arvore.tamanho(), arvore.altura());
    }

    private static void testarLista(Docente[] docentes, String numero) throws IOException {
        var lista = ListaDocentes.deVetor(docentes);

        System.out.println("Lista simplesmente ligada");
        System.out.println("Docentes antes da remoção: " + lista.tamanho());
        Docente encontrado = lista.procurar(numero);
        System.out.println(encontrado == null
                ? "Docente não encontrado: " + numero
                : "Docente encontrado: " + encontrado.nome());

        Docente removido = lista.remover(numero);
        System.out.println(removido == null
                ? "Nenhum docente foi removido."
                : "Docente removido da lista: " + removido.numeroMecanografico());
        System.out.println("Docentes após a remoção: " + lista.tamanho());
        listar(lista.paraVetor());
    }

    private static void gerirSelecao(Docente[] docentes) throws IOException {
        var selecao = new SelecaoDocentes(docentes);
        System.out.println("Comandos: listar, remover <número>, desfazer, ordenar [numero|nome], "
                + "exportar <ficheiro.csv>, sair");
        System.out.println("Docentes na seleção: " + selecao.tamanho());

        while (true) {
            var comando = lerComando("Seleção");
            String argumento = comando.argumento();
            switch (comando.nome()) {
                case "listar" -> listar(selecao.paraVetor());
                case "remover" -> {
                    if (!comando.numeroValido()) {
                        System.out.println("Utilização: remover <número mecanográfico de seis algarismos>");
                        continue;
                    }

                    Docente removido = selecao.remover(argumento);
                    System.out.println(removido == null
                            ? "Docente não encontrado: " + argumento
                            : "Docente removido: " + removido.numeroMecanografico());
                    System.out.println("Docentes na seleção: " + selecao.tamanho());
                }
                case "desfazer" -> {
                    Docente restaurado = selecao.desfazer();
                    System.out.println(restaurado == null
                            ? "Nenhuma remoção para desfazer."
                            : "Docente restaurado: " + restaurado.numeroMecanografico());
                    System.out.println("Docentes na seleção: " + selecao.tamanho());
                }
                case "ordenar" -> {
                    String chave = argumento.isEmpty() ? "numero" : argumento;
                    var ordem = switch (chave) {
                        case "numero", "número" -> SelecaoDocentes.Ordem.NUMERO;
                        case "nome" -> SelecaoDocentes.Ordem.NOME;
                        default -> null;
                    };
                    if (ordem == null) {
                        System.out.println("Usa ordenar numero ou ordenar nome.");
                        continue;
                    }
                    long comparacoes = selecao.ordenar(ordem);
                    System.out.println("Seleção ordenada por " + ordem.descricao + " (Insertion Sort).");
                    System.out.println("Docentes ordenados: " + selecao.tamanho());
                    System.out.println("Comparações: " + comparacoes);
                }
                case "exportar" -> {
                    if (argumento.isBlank()) {
                        System.out.println("Utilização: exportar <ficheiro.csv>");
                        continue;
                    }
                    exportarSelecao(selecao, argumento);
                }
                case "sair" -> {
                    return;
                }
                default -> System.out.println("Comando desconhecido.");
            }
        }
    }

    private static void exportarSelecao(SelecaoDocentes selecao, String caminho) {
        try {
            ExportarCsvDocentes.exportar(selecao.paraVetor(), Path.of(caminho));
            System.out.printf("Docentes exportados: %d | CSV: %s%n", selecao.tamanho(), caminho);
        } catch (FileAlreadyExistsException erro) {
            System.out.println("O CSV de destino já existe. Escolhe outro nome.");
        } catch (IOException | InvalidPathException erro) {
            System.out.println("Não foi possível exportar a seleção: " + erro.getMessage());
        }
    }

    private static void compararOrdenacoes(Docente[] docentes) {
        System.out.println("Chave: número mecanográfico");
        System.out.println("Docentes carregados: " + docentes.length);
        System.out.printf("%-16s %12s%n", "Algoritmo", "Comparações");
        for (var algoritmo : OrdenacaoDocentes.ALGORITMOS) {
            System.out.printf("%-16s %12d%n", algoritmo.nome(), algoritmo.ordenar().applyAsLong(docentes.clone()));
        }
    }

    private static void ordenarOuPesquisar(String opcao, Docente[] docentes) throws IOException {
        for (var algoritmo : OrdenacaoDocentes.ALGORITMOS) {
            if (algoritmo.opcao().equals(opcao)) {
                long comparacoes = algoritmo.ordenar().applyAsLong(docentes);
                System.out.println("Algoritmo: " + algoritmo.nome());
                System.out.println("Chave: número mecanográfico");
                listar(docentes);
                System.out.println("Comparações: " + comparacoes);
                return;
            }
        }
        if (!opcao.matches("[0-9]{6}")) {
            System.err.println("Opção desconhecida ou número mecanográfico inválido: " + opcao);
            System.exit(1);
        }
        mostrarPesquisa("pesquisa sequencial", opcao, docentes.length, PesquisaVetores.sequencial(docentes, opcao));
    }

    private static void mostrarPesquisa(String algoritmo, String numero, int total,
                                        PesquisaVetores.Resultado<Docente> resultado) {
        var docente = resultado.registo();
        mostrarResultado(algoritmo, "número mecanográfico " + numero, "Docentes carregados", total,
                docente == null ? "Docente não encontrado." : "Docente encontrado: " + docente.nome(),
                resultado.comparacoes());
    }

    static void mostrarResultado(String algoritmo, String chave, String grupo, int total,
                                 String mensagem, int comparacoes) {
        System.out.println("Algoritmo: " + algoritmo);
        System.out.println("Chave: " + chave);
        System.out.println(grupo + ": " + total);
        System.out.println(mensagem);
        System.out.println("Comparações: " + comparacoes);
    }

    /** Pausa no fim de cada página. Com a entrada ou a saída redirecionada, a listagem sai completa. */
    static boolean continuarListagem(int mostrados, int total) throws IOException {
        if (mostrados == 0 || mostrados % REGISTOS_POR_PAGINA != 0 || System.console() == null) {
            return true;
        }
        System.out.printf("Página %d de %d. Enter para continuar, sair para terminar a listagem> ",
                mostrados / REGISTOS_POR_PAGINA, (total + REGISTOS_POR_PAGINA - 1) / REGISTOS_POR_PAGINA);
        System.out.flush();
        String resposta = ENTRADA.readLine();
        return resposta == null || !"sair".equalsIgnoreCase(resposta.strip());
    }

    private static void listar(Docente[] docentes) throws IOException {
        for (int i = 0; i < docentes.length && continuarListagem(i, docentes.length); i++) {
            Docente docente = docentes[i];
            System.out.printf("%s | %s | %s | %d%n",
                    docente.numeroMecanografico(), docente.nome(), docente.email(),
                    docente.ativo() ? 1 : 0);
        }
        System.out.printf("Docentes carregados: %d%n", docentes.length);
    }
}
