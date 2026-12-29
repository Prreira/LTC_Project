import java.util.Objects;

public class FilaDocentes {
    private static class No {
        private final Docente docente;
        private No seguinte;

        private No(Docente docente) {
            this.docente = docente;
        }
    }

    private No primeiro;
    private No ultimo;

    public void inserir(Docente docente) {
        No novo = new No(Objects.requireNonNull(docente));
        if (estaVazia()) {
            primeiro = novo;
        } else {
            ultimo.seguinte = novo;
        }
        ultimo = novo;
    }

    public Docente consultarPrimeiro() {
        return estaVazia() ? null : primeiro.docente;
    }

    public Docente retirarPrimeiro() {
        Docente docente = consultarPrimeiro();
        if (docente == null) {
            return null;
        }

        primeiro = primeiro.seguinte;
        if (estaVazia()) {
            ultimo = null;
        }
        return docente;
    }

    public boolean estaVazia() {
        return primeiro == null;
    }
}
