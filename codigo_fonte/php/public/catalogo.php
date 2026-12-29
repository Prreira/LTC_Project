<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_catalogo.php';

exigirAdministrador();

$tipo = $_GET['tipo'] ?? '';
$edicao = $_GET['editar'] ?? '';
if (!is_string($tipo) || !isset(FICHAS_CATALOGO[$tipo]) || !is_string($edicao)
    || ($edicao !== '' && !preg_match(PADRAO_CODIGO, $edicao))) {
    http_response_code(400);
    exit('Pedido inválido.');
}

$configuracao = FICHAS_CATALOGO[$tipo];
$titulo = $configuracao['titulo'];
$singular = $configuracao['ficha'];
$chave = $configuracao['codigo'];
$campos = $configuracao['campos'];
$referencia = $configuracao['referencia'];
$url = 'catalogo.php?tipo=' . $tipo;
$csrf = tokenFormulario('csrf_catalogo');

$bd = ligar_bd();
$sql = "SELECT f.*,
               CASE WHEN EXISTS (SELECT 1 FROM dbo.$referencia r WHERE r.$chave = f.$chave)
                    THEN 1 ELSE 0 END AS em_uso
        FROM dbo.$tipo f";
$ficha = null;
if ($edicao !== '') {
    $ficha = obterFicha($bd, $sql . " WHERE f.$chave = ?", [$edicao], 'Ficha não encontrada.');
}

$codigo = $ficha[$chave] ?? '';
$dados = [];
foreach ($campos as $campo => $rotulo) {
    $dados[$campo] = (string) ($ficha[$campo] ?? '');
}
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);
    $acao = $_POST['acao'] ?? 'guardar';
    if (!$ficha) {
        $codigo = strtoupper(campoFormulario('codigo'));
    }
    if ($acao === 'guardar') {
        foreach ($campos as $campo => $rotulo) {
            $dados[$campo] = campoFormulario($campo);
        }
    }
    $erro = executarAlteracao($bd, function (PDO $bd) use ($ficha, $acao, $tipo, $codigo, $singular, $dados, $url) {
        if ($ficha && $acao === 'eliminar') {
            eliminarFichaCatalogo($bd, $tipo, $codigo);
            $mensagem = ucfirst($singular) . " {$codigo} eliminada.";
        } elseif ($acao === 'guardar') {
            guardarFichaCatalogo($bd, $tipo, $codigo, $dados, $ficha !== null);
            $mensagem = ucfirst($singular) . " {$codigo} " . ($ficha ? 'atualizada.' : 'criada.');
        } else {
            throw new DomainException('Ação inválida.');
        }
        return [$url, ["mensagem_catalogo_$tipo" => $mensagem]];
    });
}

$fichas = $bd->query($sql)->fetchAll(PDO::FETCH_ASSOC);
$mensagem = lerMensagem("mensagem_catalogo_$tipo");
$opcoes = ['ano' => ['1', '2', '3'], 'semestre' => ['1', '2']];

cabecalhoPagina($titulo);
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="atribuicoes.php">Gerir atribuições</a> · <a href="horarios.php">Gerir horários</a></p>

    <?php mensagensPagina($erro, $mensagem); ?>

    <h2><?= $ficha ? 'Editar ' . htmlspecialchars($codigo) : 'Criar ' . htmlspecialchars($singular) ?></h2>
    <?php if ($ficha): ?>
        <p><a href="<?= htmlspecialchars($url) ?>">Criar outra <?= htmlspecialchars($singular) ?></a></p>
    <?php endif; ?>
    <form method="post">
        <?php campoCsrf($csrf); ?>
        <?php if (!$ficha): ?>
            <p><label>Código
                <input name="codigo" maxlength="20" required value="<?= htmlspecialchars($codigo) ?>">
            </label></p>
        <?php endif; ?>
        <?php foreach ($campos as $campo => $rotulo): ?>
            <p><label><?= htmlspecialchars($rotulo) ?>
                <?php if (isset($opcoes[$campo])): ?>
                    <select name="<?= $campo ?>" required>
                        <option value="">Seleciona uma opção</option>
                        <?php foreach ($opcoes[$campo] as $opcao): ?>
                            <option value="<?= $opcao ?>" <?= $dados[$campo] === $opcao ? 'selected' : '' ?>><?= $opcao ?><?= $campo === 'ano' ? '.º ano' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php elseif ($campo === 'capacidade'): ?>
                    <input type="number" name="capacidade" min="1" max="2147483647" step="1" required
                           value="<?= htmlspecialchars($dados[$campo]) ?>">
                <?php else: ?>
                    <input name="<?= $campo ?>" minlength="2" maxlength="120" required
                           value="<?= htmlspecialchars($dados[$campo]) ?>">
                <?php endif; ?>
            </label></p>
        <?php endforeach; ?>
        <button type="submit" name="acao" value="guardar">Guardar <?= htmlspecialchars($singular) ?></button>
    </form>

    <?php if ($ficha && $ficha['em_uso']): ?>
        <p><?= htmlspecialchars($configuracao['bloqueio']) ?></p>
    <?php elseif ($ficha): ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <button type="submit" name="acao" value="eliminar">Eliminar <?= htmlspecialchars($singular . ' ' . $codigo) ?></button>
        </form>
    <?php endif; ?>

    <h2><?= ucfirst($tipo) ?> existentes</h2>
    <?php if (!$fichas): ?>
        <p>Ainda não existem fichas.</p>
    <?php else: ?>
        <table>
            <thead><tr>
                <th>Código</th>
                <?php foreach ($campos as $rotulo): ?><th><?= htmlspecialchars($rotulo) ?></th><?php endforeach; ?>
                <th>Ações</th>
            </tr></thead>
            <tbody>
                <?php foreach ($fichas as $linha): ?>
                    <tr>
                        <td><?= htmlspecialchars($linha[$chave]) ?></td>
                        <?php foreach ($campos as $campo => $rotulo): ?>
                            <td><?= htmlspecialchars((string) $linha[$campo]) ?><?= $campo === 'ano' ? '.º ano' : '' ?></td>
                        <?php endforeach; ?>
                        <td><a href="<?= htmlspecialchars($url . '&editar=' . rawurlencode($linha[$chave])) ?>">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
