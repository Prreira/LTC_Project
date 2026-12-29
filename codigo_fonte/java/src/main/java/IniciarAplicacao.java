import java.util.Arrays;

public final class IniciarAplicacao {
    public static void main(String[] args) {
        if (args.length == 0 || (args.length == 1 && "--posto".equals(args[0]))) {
            PostoDocente.main(new String[0]);
        } else if ("--tecnico".equals(args[0])) {
            ModoTecnico.main(Arrays.copyOfRange(args, 1, args.length));
        } else if (args.length == 1 && "--ajuda".equals(args[0])) {
            mostrarUtilizacao();
        } else {
            System.err.println("Modo de arranque inválido.");
            mostrarUtilizacao();
            System.exit(1);
        }
    }

    private static void mostrarUtilizacao() {
        System.out.println("Posto: java -jar PresencasDocentes.jar [--posto]");
        System.out.println("Modo técnico: java -jar PresencasDocentes.jar --tecnico <CSV> [opções]");
    }
}
