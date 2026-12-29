<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_docentes.php';

exigirAdministrador();

$edicao = $_GET['editar'] ?? '';
if (!is_string($edicao) || ($edicao !== '' && !preg_match(PADRAO_NUMERO, $edicao))) {
    http_response_code(400);
    exit('Número mecanográfico inválido.');
}

$csrf = tokenFormulario('csrf_docentes');
$bd = ligar_bd();
$sql = 'SELECT d.numero_mecanografico, d.nome, d.email, d.ativo,
               CASE WHEN EXISTS (SELECT 1 FROM dbo.atribuicoes a WHERE a.numero_mecanografico = d.numero_mecanografico)
                      OR EXISTS (SELECT 1 FROM dbo.contas c WHERE c.numero_mecanografico = d.numero_mecanografico)
                      OR EXISTS (SELECT 1 FROM dbo.presencas p WHERE p.numero_mecanografico = d.numero_mecanografico)
                    THEN 1 ELSE 0 END AS em_uso
        FROM dbo.docentes AS d';
$ficha = null;
if ($edicao !== '') {
    $ficha = obterFicha($bd, $sql . ' WHERE d.numero_mecanografico = ?', [$edicao], 'Docente não encontrado.');
}

$numero = $ficha['numero_mecanografico'] ?? '';
$nome = $ficha['nome'] ?? '';
$email = $ficha['email'] ?? '';
$ativo = $ficha ? (string) (int) $ficha['ativo'] : '1';
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);
    $acao = $_POST['acao'] ?? 'guardar';
    if (!$ficha) {
        $numero = campoFormulario('numero');
    }
    if ($acao === 'guardar') {
        $nome = campoFormulario('nome');
        $email = campoFormulario('email');
        $ativo = is_string($_POST['ativo'] ?? null) ? $_POST['ativo'] : '';
    }

    $erro = executarAlteracao($bd, function (PDO $bd) use ($ficha, $acao, $numero, $nome, $email, $ativo) {
        if ($ficha && $acao === 'eliminar') {
            eliminarDocente($bd, $numero);
            $mensagem = "Ficha de docente {$numero} eliminada.";
        } elseif ($acao === 'guardar') {
            guardarDocente($bd, $numero, $nome, $email, $ativo, $ficha !== null);
            $mensagem = $ficha ? "Ficha de docente {$numero} atualizada." : "Ficha de docente {$numero} criada.";
        } else {
            throw new DomainException('Ação inválida.');
        }
        return ['docentes.php', ['mensagem_docente' => $mensagem]];
    });
}

$docentes = $bd->query($sql)->fetchAll(PDO::FETCH_ASSOC);
$mensagem = lerMensagem('mensagem_docente');

cabecalhoPagina('Gerir docentes');
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="atribuicoes.php">Gerir atribuições</a></p>

    <?php mensagensPagina($erro, $mensagem); ?>

    <h2><?= $ficha ? 'Editar docente ' . htmlspecialchars($numero) : 'Criar docente' ?></h2>
    <?php if ($ficha): ?>
        <p><a href="docentes.php">Criar outro docente</a></p>
    <?php endif; ?>
    <form method="post">
        <?php campoCsrf($csrf); ?>
        <?php if (!$ficha): ?>
            <p><label>Número mecanográfico
                <input name="numero" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required
                       value="<?= htmlspecialchars($numero) ?>">
            </label></p>
        <?php endif; ?>
        <p><label>Nome
            <input name="nome" minlength="2" maxlength="120" required value="<?= htmlspecialchars($nome) ?>">
        </label></p>
        <p><label>Email institucional
            <input name="email" type="email" maxlength="254" required value="<?= htmlspecialchars($email) ?>">
        </label></p>
        <p><label>Estado
            <select name="ativo" required>
                <option value="1" <?= $ativo === '1' ? 'selected' : '' ?>>Ativo</option>
                <option value="0" <?= $ativo === '0' ? 'selected' : '' ?>>Inativo</option>
            </select>
        </label></p>
        <button type="submit" name="acao" value="guardar">Guardar docente</button>
    </form>

    <?php if ($ficha && $ficha['ativo']): ?>
        <form method="post" action="enviar_ativacao.php">
            <input type="hidden" name="numero_mecanografico" value="<?= htmlspecialchars($numero) ?>">
            <?php campoCsrf(tokenFormulario('csrf_ativacao')); ?>
            <button type="submit">Enviar ativação</button>
        </form>
    <?php endif; ?>

    <?php if ($ficha && $ficha['em_uso']): ?>
        <p>Este docente tem atribuições, conta ou presenças associadas. Para desativar o acesso, guarda a ficha como Inativo.</p>
    <?php elseif ($ficha): ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <button type="submit" name="acao" value="eliminar">Eliminar ficha <?= htmlspecialchars($numero) ?></button>
        </form>
    <?php endif; ?>

    <h2>Docentes existentes</h2>
    <?php if (!$docentes): ?>
        <p>Ainda não existem docentes.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Número mecanográfico</th><th>Nome</th><th>Email</th><th>Estado</th><th>Ações</th></tr></thead>
            <tbody>
                <?php foreach ($docentes as $docente): ?>
                    <tr>
                        <td><?= htmlspecialchars($docente['numero_mecanografico']) ?></td>
                        <td><?= htmlspecialchars($docente['nome']) ?></td>
                        <td><?= htmlspecialchars($docente['email']) ?></td>
                        <td><?= $docente['ativo'] ? 'Ativo' : 'Inativo' ?></td>
                        <td><a href="docentes.php?editar=<?= rawurlencode($docente['numero_mecanografico']) ?>">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
