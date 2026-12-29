public interface TabelaDispersao {
    boolean inserir(Docente docente);
    Docente procurar(String numero);
    Docente remover(String numero);
    int posicao(String numero);
    int localizar(String numero);
    int tamanho();
    int capacidade();
    long colisoes();

    default double fatorCarga() {
        return (double) tamanho() / capacidade();
    }
}
