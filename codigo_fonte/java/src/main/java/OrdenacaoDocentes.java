import java.text.Normalizer;
import java.util.Comparator;
import java.util.Locale;
import java.util.List;
import java.util.function.ToLongFunction;
import java.util.regex.Pattern;

public class OrdenacaoDocentes {
    private static final Comparator<Docente> POR_NUMERO = Comparator.comparing(Docente::numeroMecanografico);
    private static final Pattern ACENTOS = Pattern.compile("\\p{M}");

    record Algoritmo(String opcao, String nome, ToLongFunction<Docente[]> ordenar) {}

    static final List<Algoritmo> ALGORITMOS = List.of(
            new Algoritmo("--ordenar", "Insertion Sort", OrdenacaoDocentes::insercaoNoVetor),
            new Algoritmo("--bubble", "Bubble Sort", OrdenacaoDocentes::bubbleNoVetor),
            new Algoritmo("--selection", "Selection Sort", OrdenacaoDocentes::selecaoNoVetor),
            new Algoritmo("--heap", "HeapSort", OrdenacaoDocentes::heapNoVetor)
    );

    public static boolean estaOrdenadoPorNumero(Docente[] docentes) {
        return OrdenacaoVetores.estaOrdenado(docentes, POR_NUMERO);
    }

    /** A chave de cada nome é calculada uma só vez. Ordenam-se as posições e copia-se o resultado. */
    static long insercaoPorNome(Docente[] vetor) {
        Docente[] original = vetor.clone();
        String[] chaves = new String[vetor.length];
        Integer[] posicoes = new Integer[vetor.length];
        for (int i = 0; i < vetor.length; i++) {
            chaves[i] = chaveNome(original[i].nome());
            posicoes[i] = i;
        }
        Comparator<Integer> porNome = Comparator.comparing(posicao -> chaves[posicao]);
        long comparacoes = OrdenacaoVetores.insercao(posicoes,
                porNome.thenComparing(posicao -> original[posicao], POR_NUMERO));
        for (int i = 0; i < vetor.length; i++) {
            vetor[i] = original[posicoes[i]];
        }
        return comparacoes;
    }

    /** Ignora acentos e maiúsculas, tal como a exportação em Python. */
    private static String chaveNome(String nome) {
        return ACENTOS.matcher(Normalizer.normalize(nome, Normalizer.Form.NFD)).replaceAll("").toLowerCase(Locale.ROOT);
    }

    static long insercaoNoVetor(Docente[] ordenados) {
        return OrdenacaoVetores.insercao(ordenados, POR_NUMERO);
    }

    static long bubbleNoVetor(Docente[] ordenados) {
        long comparacoes = 0;

        for (int fim = ordenados.length - 1; fim > 0; fim--) {
            boolean houveTroca = false;

            for (int i = 0; i < fim; i++) {
                comparacoes++;
                if (ordenados[i].numeroMecanografico()
                        .compareTo(ordenados[i + 1].numeroMecanografico()) > 0) {
                    trocar(ordenados, i, i + 1);
                    houveTroca = true;
                }
            }

            if (!houveTroca) {
                break;
            }
        }

        return comparacoes;
    }

    static long selecaoNoVetor(Docente[] ordenados) {
        long comparacoes = 0;

        for (int i = 0; i < ordenados.length - 1; i++) {
            int menor = i;
            for (int j = i + 1; j < ordenados.length; j++) {
                comparacoes++;
                if (ordenados[j].numeroMecanografico()
                        .compareTo(ordenados[menor].numeroMecanografico()) < 0) {
                    menor = j;
                }
            }

            if (menor != i) {
                trocar(ordenados, i, menor);
            }
        }

        return comparacoes;
    }

    static Docente[] copiaOrdenadaPorNumero(Docente[] original) {
        Docente[] ordenados = original.clone();
        heapNoVetor(ordenados);
        return ordenados;
    }

    static long heapNoVetor(Docente[] ordenados) {
        long comparacoes = 0;

        for (int raiz = ordenados.length / 2 - 1; raiz >= 0; raiz--) {
            comparacoes += descerNoHeap(ordenados, raiz, ordenados.length);
        }

        for (int fim = ordenados.length - 1; fim > 0; fim--) {
            trocar(ordenados, 0, fim);
            comparacoes += descerNoHeap(ordenados, 0, fim);
        }

        return comparacoes;
    }

    static void trocar(Docente[] vetor, int i, int j) {
        Docente temporario = vetor[i];
        vetor[i] = vetor[j];
        vetor[j] = temporario;
    }

    private static long descerNoHeap(Docente[] vetor, int raiz, int tamanho) {
        long comparacoes = 0;

        while (raiz < tamanho / 2) {
            int maiorFilho = 2 * raiz + 1;
            int filhoDireito = maiorFilho + 1;

            if (filhoDireito < tamanho) {
                comparacoes++;
                if (vetor[filhoDireito].numeroMecanografico()
                        .compareTo(vetor[maiorFilho].numeroMecanografico()) > 0) {
                    maiorFilho = filhoDireito;
                }
            }

            comparacoes++;
            if (vetor[raiz].numeroMecanografico()
                    .compareTo(vetor[maiorFilho].numeroMecanografico()) >= 0) {
                break;
            }

            trocar(vetor, raiz, maiorFilho);
            raiz = maiorFilho;
        }

        return comparacoes;
    }
}
