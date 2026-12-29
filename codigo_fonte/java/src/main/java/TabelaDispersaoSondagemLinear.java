public class TabelaDispersaoSondagemLinear implements TabelaDispersao {
    private final Docente[] posicoes;
    private final boolean[] eliminadas;
    private int tamanho;
    private long colisoes;

    public TabelaDispersaoSondagemLinear(int capacidade) {
        if (capacidade < 1) {
            throw new IllegalArgumentException("A capacidade da tabela deve ser positiva.");
        }
        posicoes = new Docente[capacidade];
        eliminadas = new boolean[capacidade];
    }

    public int posicao(String numero) {
        return Integer.parseInt(numero) % capacidade();
    }

    public boolean inserir(Docente docente) {
        String numero = docente.numeroMecanografico();
        int inicial = posicao(numero);
        int primeiraEliminada = -1;
        int indice = inicial;

        for (int visitadas = 0; visitadas < capacidade(); visitadas++) {
            Docente atual = posicoes[indice];
            if (atual != null) {
                if (atual.numeroMecanografico().equals(numero)) {
                    return false;
                }
            } else if (eliminadas[indice]) {
                // Guardar a posição livre e continuar a verificar chaves repetidas.
                if (primeiraEliminada == -1) {
                    primeiraEliminada = indice;
                }
            } else {
                int destino = primeiraEliminada == -1 ? indice : primeiraEliminada;
                guardar(docente, destino, inicial);
                return true;
            }
            indice = (indice + 1) % capacidade();
        }

        if (primeiraEliminada == -1) {
            return false;
        }
        guardar(docente, primeiraEliminada, inicial);
        return true;
    }

    private void guardar(Docente docente, int destino, int inicial) {
        // Tal como no encadeamento, conta uma colisão se a posição inicial estiver ocupada.
        if (posicoes[inicial] != null) {
            colisoes++;
        }
        posicoes[destino] = docente;
        eliminadas[destino] = false;
        tamanho++;
    }

    public int localizar(String numero) {
        int indice = posicao(numero);
        for (int visitadas = 0; visitadas < capacidade(); visitadas++) {
            Docente atual = posicoes[indice];
            if (atual == null && !eliminadas[indice]) {
                return -1;
            }
            if (atual != null && atual.numeroMecanografico().equals(numero)) {
                return indice;
            }
            indice = (indice + 1) % capacidade();
        }
        return -1;
    }

    public Docente procurar(String numero) {
        int indice = localizar(numero);
        return indice == -1 ? null : posicoes[indice];
    }

    public Docente remover(String numero) {
        int indice = localizar(numero);
        if (indice == -1) {
            return null;
        }
        Docente removido = posicoes[indice];
        posicoes[indice] = null;
        eliminadas[indice] = true;
        tamanho--;
        return removido;
    }

    public int tamanho() {
        return tamanho;
    }

    public int capacidade() {
        return posicoes.length;
    }

    public long colisoes() {
        return colisoes;
    }
}
