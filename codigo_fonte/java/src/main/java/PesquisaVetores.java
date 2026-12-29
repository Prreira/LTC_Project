import java.util.function.Function;

final class PesquisaVetores {
    record Resultado<T>(T registo, int comparacoes) {}

    static <T> Resultado<T> sequencial(T[] registos, String valor, Function<T, String> chave) {
        int comparacoes = 0;

        for (T registo : registos) {
            comparacoes++;
            if (chave.apply(registo).equals(valor)) {
                return new Resultado<>(registo, comparacoes);
            }
        }

        return new Resultado<>(null, comparacoes);
    }

    /** O vetor deve estar ordenado pela chave crescente. */
    static <T> Resultado<T> binaria(T[] ordenados, String valor, Function<T, String> chave) {
        int inicio = 0;
        int fim = ordenados.length - 1;
        int comparacoes = 0;

        while (inicio <= fim) {
            int meio = inicio + (fim - inicio) / 2;
            int ordem = chave.apply(ordenados[meio]).compareTo(valor);
            comparacoes++;

            if (ordem == 0) {
                return new Resultado<>(ordenados[meio], comparacoes);
            }
            if (ordem < 0) {
                inicio = meio + 1;
            } else {
                fim = meio - 1;
            }
        }

        return new Resultado<>(null, comparacoes);
    }

    static Resultado<Docente> sequencial(Docente[] docentes, String numero) {
        return sequencial(docentes, numero, Docente::numeroMecanografico);
    }

    static Resultado<Docente> binaria(Docente[] ordenados, String numero) {
        return binaria(ordenados, numero, Docente::numeroMecanografico);
    }
}
