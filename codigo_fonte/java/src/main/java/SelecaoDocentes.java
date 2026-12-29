public class SelecaoDocentes {
    private ListaDocentes lista;
    private final PilhaRemocoes remocoes = new PilhaRemocoes();

    enum Ordem {
        NUMERO("número"), NOME("nome, com desempate por número");

        final String descricao;

        Ordem(String descricao) {
            this.descricao = descricao;
        }
    }

    private Ordem ordemAtiva;

    public SelecaoDocentes(Docente[] docentes) {
        lista = ListaDocentes.deVetor(docentes);
    }

    public Docente remover(String numero) {
        ListaDocentes.Remocao remocao = lista.removerComPosicao(numero);
        if (remocao == null) {
            return null;
        }

        remocoes.empilhar(remocao);
        return remocao.docente();
    }

    public Docente desfazer() {
        ListaDocentes.Remocao remocao = remocoes.desempilhar();
        if (remocao == null) {
            return null;
        }

        lista.inserir(remocao.posicao(), remocao.docente());
        if (ordemAtiva != null) {
            ordenar(ordemAtiva);
        }
        return remocao.docente();
    }

    public long ordenar(Ordem ordem) {
        var vetor = lista.paraVetor();
        long comparacoes = switch (ordem) {
            case NUMERO -> OrdenacaoDocentes.insercaoNoVetor(vetor);
            case NOME -> OrdenacaoDocentes.insercaoPorNome(vetor);
        };
        lista = ListaDocentes.deVetor(vetor);
        ordemAtiva = ordem;
        return comparacoes;
    }

    public Docente[] paraVetor() {
        return lista.paraVetor();
    }

    public int tamanho() {
        return lista.tamanho();
    }
}
