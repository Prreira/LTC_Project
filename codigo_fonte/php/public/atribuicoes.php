<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_atribuicoes.php';

exigirAdministrador();

$edicao = $_GET['editar'] ?? '';
if (!is_string($edicao) || ($edicao !== ''
    && !preg_match(PADRAO_ATRIBUICAO, $edicao, $partes))) {
    http_response_code(400);
    exit('Atribuição inválida.');
}

$csrf = tokenFormulario('csrf_atribuicoes');
$bd = ligar_bd();
$sql = 'SELECT at.numero_mecanografico, at.codigo_disciplina, at.codigo_turma, d.nome,
               CASE WHEN EXISTS (
                   SELECT 1 FROM dbo.horarios h JOIN dbo.aulas a ON a.codigo_horario = h.codigo_horario
                   WHERE h.codigo_disciplina = at.codigo_disciplina AND h.codigo_turma = at.codigo_turma
               ) THEN 1 ELSE 0 END AS tem_aulas
        FROM dbo.atribuicoes at JOIN dbo.docentes d ON d.numero_mecanografico = at.numero_mecanografico';
$item = null;
if ($edicao !== '') {
    $item = obterFicha($bd, $sql . ' WHERE at.codigo_disciplina = ? AND at.codigo_turma = ?', [$partes[1], $partes[2]], 'Atribuição não encontrada.');
}

$docente = $item['numero_mecanografico'] ?? '';
$disciplina = $item['codigo_disciplina'] ?? '';
$turma = $item['codigo_turma'] ?? '';
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);

    $acao = $_POST['acao'] ?? 'guardar';
    $docente = campoFormulario('docente');
    if (!$item) {
        $disciplina = campoFormulario('disciplina');
        $turma = campoFormulario('turma');
    }
    $erro = executarAlteracao($bd, function (PDO $bd) use ($item, $acao, $docente, $disciplina, $turma) {
        if ($item && $acao === 'eliminar') {
            eliminarAtribuicao($bd, $disciplina, $turma);
            $mensagem = 'Atribuição eliminada.';
        } elseif ($item && $acao === 'guardar') {
            atualizarDocenteAtribuido($bd, $disciplina, $turma, $docente);
            $mensagem = 'Docente da atribuição atualizado.';
        } elseif (!$item && $acao === 'guardar') {
            criarAtribuicao($bd, $docente, $disciplina, $turma);
            $mensagem = 'Atribuição criada.';
        } else {
            throw new DomainException('Ação de atribuição inválida.');
        }
        return ['atribuicoes.php', ['mensagem_atribuicao' => $mensagem]];
    });
}

$listas = [
    'docente' => ['Docente', $docente, $bd->query(
        'SELECT numero_mecanografico AS codigo, nome AS descricao FROM dbo.docentes'
    )->fetchAll(PDO::FETCH_ASSOC)],
];
if (!$item) {
    $listas['disciplina'] = ['Disciplina', $disciplina, $bd->query(
        'SELECT codigo_disciplina AS codigo, nome AS descricao, ano FROM dbo.disciplinas'
    )->fetchAll(PDO::FETCH_ASSOC)];
    $listas['turma'] = ['Turma', $turma, $bd->query(
        'SELECT codigo_turma AS codigo, curso AS descricao, ano FROM dbo.turmas'
    )->fetchAll(PDO::FETCH_ASSOC)];
}
$atribuicoes = $bd->query($sql)->fetchAll(PDO::FETCH_ASSOC);
$totalHorarios = [];
foreach ($bd->query('SELECT codigo_disciplina, codigo_turma FROM dbo.horarios') as $horario) {
    $par = $horario['codigo_disciplina'] . '|' . $horario['codigo_turma'];
    $totalHorarios[$par] = ($totalHorarios[$par] ?? 0) + 1;
}
$mensagem = lerMensagem('mensagem_atribuicao');

cabecalhoPagina('Gerir atribuições');
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="horarios.php">Gerir horários</a> · <a href="catalogo.php?tipo=turmas">Gerir turmas</a></p>
    <?php mensagensPagina($erro, $mensagem); ?>

    <h2><?= $item ? 'Editar atribuição' : 'Criar atribuição' ?></h2>
    <?php if ($item): ?>
        <p><?= htmlspecialchars($disciplina . ' · ' . $turma) ?> · <a href="atribuicoes.php">Criar outra atribuição</a></p>
    <?php endif; ?>
    <?php if ($item && $item['tem_aulas']): ?>
        <p>Esta atribuição tem aulas associadas.</p>
    <?php else: ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <?php foreach ($listas as $campo => [$rotulo, $selecionado, $opcoes]): ?>
                <p><label><?= htmlspecialchars($rotulo) ?>
                    <select name="<?= htmlspecialchars($campo) ?>" required>
                        <option value="">Seleciona uma opção</option>
                        <?php foreach ($opcoes as $opcao): ?>
                            <?php
                            $valor = $opcao['codigo'];
                            $texto = $valor . ' · ' . $opcao['descricao'];
                            if (isset($opcao['ano'])) {
                                $texto .= ' · ' . $opcao['ano'] . '.º ano';
                            }
                            ?>
                            <option value="<?= htmlspecialchars($valor) ?>" <?= $selecionado === $valor ? 'selected' : '' ?>>
                                <?= htmlspecialchars($texto) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label></p>
            <?php endforeach; ?>
            <button type="submit" name="acao" value="guardar">Guardar atribuição</button>
        </form>

        <?php if ($item): ?>
            <form method="post">
                <?php campoCsrf($csrf); ?>
                <?php if (isset($totalHorarios["$disciplina|$turma"])): ?>
                    <p>A eliminação desta atribuição também elimina os <?= $totalHorarios["$disciplina|$turma"] ?> horários associados.</p>
                <?php endif; ?>
                <button type="submit" name="acao" value="eliminar">Eliminar atribuição</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <h2>Atribuições existentes</h2>
    <?php if (!$atribuicoes): ?>
        <p>Ainda não existem atribuições.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Disciplina</th><th>Turma</th><th>Docente</th><th>Horários</th><th>Ações</th></tr></thead>
            <tbody>
                <?php foreach ($atribuicoes as $atribuicao): ?>
                    <tr>
                        <td><?= htmlspecialchars($atribuicao['codigo_disciplina']) ?></td>
                        <td><?= htmlspecialchars($atribuicao['codigo_turma']) ?></td>
                        <td><?= htmlspecialchars($atribuicao['numero_mecanografico'] . ' · ' . $atribuicao['nome']) ?></td>
                        <td><?= $totalHorarios[$atribuicao['codigo_disciplina'] . '|' . $atribuicao['codigo_turma']] ?? 0 ?></td>
                        <td>
                            <?php if ($atribuicao['tem_aulas']): ?>
                                Tem aulas associadas
                            <?php else: ?>
                                <a href="atribuicoes.php?editar=<?= rawurlencode($atribuicao['codigo_disciplina'] . '|' . $atribuicao['codigo_turma']) ?>">Editar ou eliminar</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
