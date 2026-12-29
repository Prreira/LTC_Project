import java.util.Comparator;

final class OrdenacaoVetores {
    static <T> long insercao(T[] vetor, Comparator<T> comparador) {
        long comparacoes = 0;
        for (int i = 1; i < vetor.length; i++) {
            T atual = vetor[i];
            int j = i - 1;
            while (j >= 0) {
                comparacoes++;
                if (comparador.compare(vetor[j], atual) <= 0) {
                    break;
                }
                vetor[j + 1] = vetor[j];
                j--;
            }
            vetor[j + 1] = atual;
        }
        return comparacoes;
    }

    static <T> boolean estaOrdenado(T[] vetor, Comparator<T> comparador) {
        for (int i = 1; i < vetor.length; i++) {
            if (comparador.compare(vetor[i - 1], vetor[i]) > 0) {
                return false;
            }
        }
        return true;
    }
}
