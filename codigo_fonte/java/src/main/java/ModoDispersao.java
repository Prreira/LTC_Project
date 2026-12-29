import java.io.IOException;
import java.util.Locale;

public class ModoDispersao {
    private static final int CAPACIDADE_DEMONSTRACAO = 13;

    public static void executar(Docente[] docentes) throws IOException {
        executar(docentes, new TabelaDispersaoEncadeada(CAPACIDADE_DEMONSTRACAO), "encadeamento");
    }

    public static void executar(Docente[] docentes, TabelaDispersao tabela, String tecnica) throws IOException {
        int repetidos = 0;
        int semEspaco = 0;
        for (Docente docente : docentes) {
            if (!tabela.inserir(docente)) {
                if (tabela.localizar(docente.numeroMecanografico()) >= 0) {
                    repetidos++;
                } else {
                    semEspaco++;
                }
            }
        }

        System.out.println("Tabela de dispersão com " + tecnica);
        System.out.println("Função: número mecanográfico % " + tabela.capacidade());
        System.out.println("Chaves repetidas ignoradas na carga: " + repetidos);
        if (semEspaco > 0) {
            System.out.println("Tabela cheia. Docentes sem espaço na carga: " + semEspaco);
        }
        mostrarEstado(tabela);
        System.out.println("Comandos: procurar <número>, remover <número>, inserir <número>, estado, sair");

        while (true) {
            var comando = ModoTecnico.lerComando("Dispersão");
            String argumento = comando.argumento();
            switch (comando.nome()) {
                case "sair" -> {
                    return;
                }
                case "estado" -> mostrarEstado(tabela);
                case "procurar", "remover", "inserir" -> {
                    if (!comando.numeroValido()) {
                        System.out.println("Indica um número mecanográfico de seis algarismos.");
                        continue;
                    }
                    operar(tabela, docentes, comando.nome(), argumento);
                }
                default -> System.out.println("Comando desconhecido.");
            }
        }
    }

    private static void operar(TabelaDispersao tabela, Docente[] docentes,
                               String comando, String numero) {
        int inicial = tabela.posicao(numero);
        int ocupada = tabela.localizar(numero);
        String mensagem;

        if ("inserir".equals(comando)) {
            Docente original = PesquisaVetores.sequencial(docentes, numero).registo();
            if (original == null) {
                mensagem = "Docente não encontrado no CSV: " + numero;
            } else if (tabela.inserir(original)) {
                mensagem = "Docente inserido: " + numero;
                ocupada = tabela.localizar(numero);
            } else if (ocupada >= 0) {
                mensagem = "Chave repetida: " + numero;
            } else {
                mensagem = "Tabela cheia. Docente não inserido: " + numero;
            }
        } else {
            boolean remover = "remover".equals(comando);
            Docente docente = remover ? tabela.remover(numero) : tabela.procurar(numero);
            mensagem = docente == null
                    ? "Docente não encontrado: " + numero
                    : (remover ? "Docente removido: " : "Docente encontrado: ")
                            + docente.numeroMecanografico() + " | " + docente.nome();
        }

        String posicao = ocupada >= 0 && ocupada != inicial
                ? "Posição " + ocupada + " (inicial " + inicial + ")"
                : "Posição " + inicial;
        System.out.println(posicao + " | " + mensagem);
    }

    private static void mostrarEstado(TabelaDispersao tabela) {
        System.out.printf(Locale.ROOT,
                "Docentes na tabela: %d | Capacidade: %d | Fator de carga: %.2f%n",
                tabela.tamanho(), tabela.capacidade(), tabela.fatorCarga());
        System.out.println("Colisões acumuladas nas inserções: " + tabela.colisoes());
    }
}
