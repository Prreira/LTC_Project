public class PilhaRemocoes {
    private record No(ListaDocentes.Remocao remocao, No seguinte) {}

    private No topo;

    public void empilhar(ListaDocentes.Remocao remocao) {
        topo = new No(remocao, topo);
    }

    public ListaDocentes.Remocao desempilhar() {
        if (topo == null) {
            return null;
        }

        ListaDocentes.Remocao remocao = topo.remocao();
        topo = topo.seguinte();
        return remocao;
    }
}
