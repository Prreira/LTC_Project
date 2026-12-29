public class ArvoreDocentes {
    private static class No {
        private final Docente docente;
        private No esquerda;
        private No direita;

        private No(Docente docente) {
            this.docente = docente;
        }
    }

    private No raiz;
    private int tamanho;
    private int altura;

    public boolean inserir(Docente docente) {
        No atual = raiz;
        No pai = null;
        int ordem = 0;
        int nivel = 1;
        while (atual != null) {
            ordem = docente.numeroMecanografico().compareTo(atual.docente.numeroMecanografico());
            if (ordem == 0) {
                return false;
            }
            pai = atual;
            atual = ordem < 0 ? atual.esquerda : atual.direita;
            nivel++;
        }

        No novo = new No(docente);
        if (pai == null) {
            raiz = novo;
        } else if (ordem < 0) {
            pai.esquerda = novo;
        } else {
            pai.direita = novo;
        }
        tamanho++;
        altura = Math.max(altura, nivel);
        return true;
    }

    public PesquisaVetores.Resultado<Docente> procurar(String numero) {
        No atual = raiz;
        int comparacoes = 0;
        while (atual != null) {
            int ordem = numero.compareTo(atual.docente.numeroMecanografico());
            comparacoes++;
            if (ordem == 0) {
                return new PesquisaVetores.Resultado<Docente>(atual.docente, comparacoes);
            }
            atual = ordem < 0 ? atual.esquerda : atual.direita;
        }
        return new PesquisaVetores.Resultado<Docente>(null, comparacoes);
    }

    public Docente[] listarEmOrdem() {
        Docente[] resultado = new Docente[tamanho];
        No[] pilha = new No[altura];
        int topo = 0;
        int indice = 0;
        No atual = raiz;
        while (atual != null || topo > 0) {
            while (atual != null) {
                pilha[topo++] = atual;
                atual = atual.esquerda;
            }
            atual = pilha[--topo];
            resultado[indice++] = atual.docente;
            atual = atual.direita;
        }
        return resultado;
    }

    public int tamanho() {
        return tamanho;
    }

    /** A altura é medida em níveis. A árvore vazia tem altura zero. */
    public int altura() {
        return altura;
    }
}
