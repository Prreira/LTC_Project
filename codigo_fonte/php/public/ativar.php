<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';

header('Cache-Control: no-store');

$erro = '';
$sucesso = false;
$codigo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigoRecebido = $_POST['codigo'] ?? null;
    $palavraPasse = $_POST['palavra_passe'] ?? null;
    $confirmacao = $_POST['confirmacao'] ?? null;

    if (!is_string($codigoRecebido)
        || preg_match('/\A[0-9a-f]{64}\z/', $codigoRecebido) !== 1) {
        $erro = 'Ligação de ativação inválida.';
    } else {
        $codigo = $codigoRecebido;

        if (!is_string($palavraPasse) || $palavraPasse !== $confirmacao) {
            $erro = 'As palavras-passe têm de coincidir.';
        } elseif (strlen($palavraPasse) > 72
            || preg_match('/\A.{8,}\z/us', $palavraPasse) !== 1) {
            $erro = 'A palavra-passe deve ter pelo menos 8 caracteres e até 72 bytes.';
        } else {
            $ligacao = null;

            try {
                $ligacao = ligar_bd();
                $ligacao->beginTransaction();

                $usarCodigo = $ligacao->prepare(
                    "UPDATE a
                     SET utilizada_utc = SYSUTCDATETIME()
                     OUTPUT INSERTED.id_conta
                     FROM dbo.ativacoes_conta AS a
                     INNER JOIN dbo.contas AS c ON c.id_conta = a.id_conta
                     INNER JOIN dbo.docentes AS d
                         ON d.numero_mecanografico = c.numero_mecanografico
                     WHERE a.codigo_hash = ?
                       AND a.utilizada_utc IS NULL
                       AND a.invalidada_utc IS NULL
                       AND a.expira_utc > SYSUTCDATETIME()
                       AND c.perfil = 'DOCENTE'
                       AND d.ativo = 1"
                );
                $usarCodigo->execute([hash('sha256', $codigo)]);
                $idConta = $usarCodigo->fetchColumn();
                $usarCodigo->closeCursor();

                if ($idConta === false) {
                    $ligacao->rollBack();
                    $erro = 'A ligação é inválida, expirou ou já foi utilizada.';
                } else {
                    $hash = password_hash($palavraPasse, PASSWORD_BCRYPT, ['cost' => 12]);
                    $atualizar = $ligacao->prepare(
                        'UPDATE dbo.contas SET palavra_passe_hash = ? WHERE id_conta = ?'
                    );
                    $atualizar->execute([$hash, $idConta]);
                    $ligacao->commit();
                    $sucesso = true;
                }
            } catch (PDOException $excecao) {
                error_log($excecao->getMessage());
                if ($ligacao !== null && $ligacao->inTransaction()) {
                    $ligacao->rollBack();
                }
                $erro = 'Não foi possível definir a palavra-passe. Tenta novamente.';
            }
        }
    }
}

cabecalhoPagina('Ativar conta', 'Definir palavra-passe');
?>

    <?php if ($sucesso): ?>
        <p>Palavra-passe definida. Já podes usar a conta no posto Java.</p>
    <?php else: ?>
        <?php mensagensPagina($erro); ?>

        <form method="post" action="ativar.php">
            <input type="hidden" name="codigo" id="codigo"
                   value="<?= htmlspecialchars($codigo) ?>">

            <p>
                <label>Nova palavra-passe
                    <input type="password" name="palavra_passe"
                           autocomplete="new-password" minlength="8" required>
                </label>
            </p>
            <p>
                <label>Confirmar palavra-passe
                    <input type="password" name="confirmacao"
                           autocomplete="new-password" minlength="8" required>
                </label>
            </p>
            <button type="submit">Guardar palavra-passe</button>
        </form>

        <script>
            const codigo = window.location.hash.slice(1);
            if (/^[0-9a-f]{64}$/.test(codigo)) {
                document.getElementById('codigo').value = codigo;
            }
        </script>
    <?php endif; ?>
</body>
</html>