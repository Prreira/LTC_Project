import javax.swing.*;
import javax.swing.table.DefaultTableModel;
import java.awt.*;
import java.awt.event.MouseAdapter;
import java.awt.event.MouseEvent;
import java.sql.SQLException;
import java.util.Arrays;
import java.util.List;

public class PostoDocente {
    private final JFrame janela = new JFrame("Posto de presenças");
    private final CardLayout vistas = new CardLayout();
    private final JPanel painel = new JPanel(vistas);

    private final JTextField numero = new JTextField();
    private final JPasswordField palavraPasse = new JPasswordField();
    private final JButton entrar = new JButton("Entrar");
    private final JButton confirmar = new JButton("Confirmar presença");
    private final JLabel mensagem = new JLabel(" ");
    private final JLabel sessao = new JLabel();
    private final DefaultTableModel modelo = new DefaultTableModel(
            new String[]{"Aula", "Disciplina", "Turma", "Sala", "Data", "Início", "Fim", "Presença"}, 0);
    private final JTable tabela = new JTable(modelo);
    private String docenteAutenticado;
    private long versaoSessao;
    private JDialog dialogoConfirmacao;

    private final Timer inatividade = new Timer(
            30_000, evento -> voltarAoLogin("Sessão terminada por inatividade."));

    private record ResultadoLogin(String erro, List<AulasElegiveis.Aula> aulas) {}

    private void abrir() {
        var formulario = new JPanel(new GridLayout(0, 1, 0, 6));
        formulario.add(new JLabel("Número mecanográfico"));
        formulario.add(numero);
        formulario.add(new JLabel("Palavra-passe"));
        formulario.add(palavraPasse);
        formulario.add(entrar);
        formulario.add(mensagem);

        var painelSessao = new JPanel(new BorderLayout(0, 8));
        var sair = new JButton("Terminar sessão");
        var deslocamento = new JScrollPane(tabela);
        tabela.setDefaultEditor(Object.class, null);
        tabela.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        tabela.getSelectionModel().addListSelectionListener(evento -> {
            if (!evento.getValueIsAdjusting()) {
                renovarSessao();
                atualizarBotaoConfirmar();
            }
        });
        tabela.addMouseListener(new MouseAdapter() {
            @Override
            public void mousePressed(MouseEvent evento) {
                renovarSessao();
            }
        });
        deslocamento.addMouseWheelListener(evento -> renovarSessao());
        painelSessao.add(sessao, BorderLayout.NORTH);
        painelSessao.add(deslocamento, BorderLayout.CENTER);
        var acoes = new JPanel(new FlowLayout(FlowLayout.RIGHT));
        confirmar.setEnabled(false);
        confirmar.addActionListener(evento -> confirmarPresenca());
        acoes.add(confirmar);
        acoes.add(sair);
        painelSessao.add(acoes, BorderLayout.SOUTH);

        entrar.addActionListener(evento -> autenticar());
        sair.addActionListener(evento -> voltarAoLogin("Sessão terminada."));
        inatividade.setRepeats(false);

        painel.setBorder(BorderFactory.createEmptyBorder(16, 16, 16, 16));
        painel.add(formulario, "login");
        painel.add(painelSessao, "sessao");

        janela.setContentPane(painel);
        janela.getRootPane().setDefaultButton(entrar);
        janela.setDefaultCloseOperation(JFrame.EXIT_ON_CLOSE);
        janela.setSize(820, 340);
        janela.setLocationRelativeTo(null);
        janela.setVisible(true);
    }

    private void autenticar() {
        String docente = numero.getText().trim();
        if (!docente.matches("[0-9]{6}")) {
            mensagem.setText("O número mecanográfico deve ter seis algarismos.");
            return;
        }

        String senhaBd = System.getenv("LTC_DB_PASSWORD");
        if (senhaBd == null || senhaBd.isEmpty()) {
            mensagem.setText("Falta a palavra-passe de ligação ao SQL Server.");
            return;
        }

        char[] senhaDocente = palavraPasse.getPassword();
        palavraPasse.setText("");
        entrar.setEnabled(false);
        mensagem.setText("A verificar a conta…");

        new SwingWorker<ResultadoLogin, Void>() {
            @Override
            protected ResultadoLogin doInBackground() {
                try (var ligacao = LigacaoSqlServer.ligar(senhaBd)) {
                    String erro = AutenticacaoDocente.verificar(ligacao, docente, senhaDocente);
                    List<AulasElegiveis.Aula> aulas = erro == null
                            ? AulasElegiveis.listar(ligacao, docente)
                            : List.of();
                    return new ResultadoLogin(erro, aulas);
                } catch (SQLException erro) {
                    System.err.println(erro.getMessage());
                    return new ResultadoLogin("Não foi possível consultar o SQL Server.", List.of());
                } finally {
                    Arrays.fill(senhaDocente, '\0');
                }
            }

            @Override
            protected void done() {
                entrar.setEnabled(true);
                try {
                    ResultadoLogin resultado = get();
                    if (resultado.erro() != null) {
                        mensagem.setText(resultado.erro());
                        palavraPasse.requestFocusInWindow();
                        return;
                    }

                    modelo.setRowCount(0);
                    for (AulasElegiveis.Aula aula : resultado.aulas()) {
                        modelo.addRow(new Object[]{
                                aula.codigo(), aula.disciplina(), aula.turma(), aula.sala(),
                                aula.data(), aula.inicio(), aula.fim(),
                                aula.presenca() == null ? "Sem presença" : aula.presenca()
                        });
                    }

                    sessao.setText(resultado.aulas().isEmpty()
                            ? "Sem aulas elegíveis de momento."
                            : "Aulas elegíveis do docente " + docente);
                    docenteAutenticado = docente;
                    versaoSessao++;
                    tabela.setEnabled(true);
                    atualizarBotaoConfirmar();
                    janela.getRootPane().setDefaultButton(null);
                    vistas.show(painel, "sessao");
                    inatividade.restart();
                } catch (Exception erro) {
                    mensagem.setText("Não foi possível concluir o login.");
                }
            }
        }.execute();
    }

    private void atualizarBotaoConfirmar() {
        confirmar.setEnabled(docenteAutenticado != null
                && tabela.isEnabled() && tabela.getSelectedRow() >= 0);
    }

    private void confirmarPresenca() {
        int linha = tabela.getSelectedRow();
        String docente = docenteAutenticado;
        if (linha < 0 || docente == null || !tabela.isEnabled()) {
            return;
        }

        long sessaoAtual = versaoSessao;
        String codigoAula = (String) modelo.getValueAt(tabela.convertRowIndexToModel(linha), 0);
        renovarSessao();

        var pergunta = new JOptionPane("Confirmar presença na aula " + codigoAula + "?",
                JOptionPane.QUESTION_MESSAGE, JOptionPane.YES_NO_OPTION);
        JDialog dialogo = pergunta.createDialog(janela, "Confirmar presença");
        dialogoConfirmacao = dialogo;
        try {
            dialogo.setVisible(true);
        } finally {
            dialogo.dispose();
            if (dialogoConfirmacao == dialogo) {
                dialogoConfirmacao = null;
            }
        }

        if (sessaoAtual != versaoSessao) {
            return;
        }
        renovarSessao();
        if (!Integer.valueOf(JOptionPane.YES_OPTION).equals(pergunta.getValue())) {
            return;
        }

        // Durante a gravação, o limite é o da ligação e não o de inatividade.
        inatividade.stop();
        tabela.setEnabled(false);
        atualizarBotaoConfirmar();
        sessao.setText("A verificar a presença da aula " + codigoAula + "…");

        new SwingWorker<String, Void>() {
            @Override
            protected String doInBackground() {
                try (var ligacao = LigacaoSqlServer.ligar(System.getenv("LTC_DB_PASSWORD"))) {
                    return RegistarPresenca.registar(ligacao, docente, codigoAula);
                } catch (SQLException erro) {
                    System.err.println(erro.getMessage());
                    return "Não foi possível registar a presença.";
                }
            }

            @Override
            protected void done() {
                if (sessaoAtual != versaoSessao) {
                    return;
                }

                try {
                    voltarAoLogin(get());
                } catch (Exception erro) {
                    voltarAoLogin("Não foi possível concluir o registo.");
                }
            }
        }.execute();
    }

    private void renovarSessao() {
        if (inatividade.isRunning()) {
            inatividade.restart();
        }
    }

    private void voltarAoLogin(String texto) {
        inatividade.stop();
        docenteAutenticado = null;
        versaoSessao++;
        if (dialogoConfirmacao != null) {
            dialogoConfirmacao.dispose();
            dialogoConfirmacao = null;
        }
        tabela.clearSelection();
        atualizarBotaoConfirmar();
        modelo.setRowCount(0);
        sessao.setText("");
        numero.setText("");
        palavraPasse.setText("");
        mensagem.setText(texto);
        vistas.show(painel, "login");
        janela.getRootPane().setDefaultButton(entrar);
        numero.requestFocusInWindow();
    }

    public static void main(String[] args) {
        SwingUtilities.invokeLater(() -> new PostoDocente().abrir());
    }
}
