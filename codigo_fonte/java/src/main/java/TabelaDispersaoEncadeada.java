public class TabelaDispersaoEncadeada implements TabelaDispersao {
    private final ListaDocentes[] baldes;
    private int tamanho;
    private long colisoes;

    public TabelaDispersaoEncadeada(int capacidade) {
        if (capacidade < 1) {
            throw new IllegalArgumentException("A capacidade da tabela deve ser positiva.");
        }
        baldes = new ListaDocentes[capacidade];
    }

    public int posicao(String numero) {
        return Integer.parseInt(numero) % baldes.length;
    }

    public boolean inserir(Docente docente) {
        String numero = docente.numeroMecanografico();
        int indice = posicao(numero);
        ListaDocentes balde = baldes[indice];

        if (balde == null) {
            balde = new ListaDocentes();
            baldes[indice] = balde;
        } else if (balde.procurar(numero) != null) {
            return false;
        }

        // Conta uma colisão quando uma chave nova entra num balde ocupado.
        if (balde.tamanho() > 0) {
            colisoes++;
        }

        balde.adicionar(docente);
        tamanho++;
        return true;
    }

    public Docente procurar(String numero) {
        ListaDocentes balde = baldes[posicao(numero)];
        return balde == null ? null : balde.procurar(numero);
    }

    public int localizar(String numero) {
        return procurar(numero) == null ? -1 : posicao(numero);
    }

    public Docente remover(String numero) {
        ListaDocentes balde = baldes[posicao(numero)];
        if (balde == null) {
            return null;
        }

        Docente docente = balde.remover(numero);
        if (docente != null) {
            tamanho--;
        }
        return docente;
    }

    public int capacidade() {
        return baldes.length;
    }

    public int tamanho() {
        return tamanho;
    }

    public long colisoes() {
        return colisoes;
    }

}
