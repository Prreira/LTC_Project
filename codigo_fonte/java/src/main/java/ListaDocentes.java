public class ListaDocentes {
    public record Remocao(Docente docente, int posicao) {}

    private static class No {
        private final Docente docente;
        private No proximo;

        private No(Docente docente) {
            this.docente = docente;
        }
    }

    private No primeiro;
    private No ultimo;
    private int tamanho;

    public static ListaDocentes deVetor(Docente[] docentes) {
        var lista = new ListaDocentes();
        for (Docente docente : docentes) {
            lista.adicionar(docente);
        }
        return lista;
    }

    public void adicionar(Docente docente) {
        No novo = new No(docente);
        if (ultimo == null) {
            primeiro = novo;
        } else {
            ultimo.proximo = novo;
        }
        ultimo = novo;
        tamanho++;
    }

    public void inserir(int posicao, Docente docente) {
        if (posicao < 0 || posicao > tamanho) {
            throw new IndexOutOfBoundsException(posicao);
        }
        if (posicao == tamanho) {
            adicionar(docente);
            return;
        }

        No novo = new No(docente);
        if (posicao == 0) {
            novo.proximo = primeiro;
            primeiro = novo;
        } else {
            No anterior = primeiro;
            for (int i = 1; i < posicao; i++) {
                anterior = anterior.proximo;
            }
            novo.proximo = anterior.proximo;
            anterior.proximo = novo;
        }
        tamanho++;
    }

    public Docente procurar(String numero) {
        for (No atual = primeiro; atual != null; atual = atual.proximo) {
            if (atual.docente.numeroMecanografico().equals(numero)) {
                return atual.docente;
            }
        }
        return null;
    }

    public Docente remover(String numero) {
        Remocao remocao = removerComPosicao(numero);
        return remocao == null ? null : remocao.docente();
    }

    public Remocao removerComPosicao(String numero) {
        No anterior = null;
        int posicao = 0;
        for (No atual = primeiro; atual != null; atual = atual.proximo) {
            if (atual.docente.numeroMecanografico().equals(numero)) {
                if (anterior == null) {
                    primeiro = atual.proximo;
                } else {
                    anterior.proximo = atual.proximo;
                }
                if (atual == ultimo) {
                    ultimo = anterior;
                }
                tamanho--;
                return new Remocao(atual.docente, posicao);
            }
            anterior = atual;
            posicao++;
        }
        return null;
    }

    public Docente[] paraVetor() {
        Docente[] docentes = new Docente[tamanho];
        int indice = 0;
        for (No atual = primeiro; atual != null; atual = atual.proximo) {
            docentes[indice++] = atual.docente;
        }
        return docentes;
    }

    public int tamanho() {
        return tamanho;
    }
}
