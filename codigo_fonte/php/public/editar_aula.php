<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_aulas.php';

exigirAdministrador();

$codigoPedido = $_GET['codigo'] ?? '';
if (!is_string($codigoPedido) || ($codigoPedido !== '' && !preg_match(PADRAO_CODIGO, $codigoPedido))) {
    http_response_code(400);
    exit('Código de aula inválido.');
}

$csrf = tokenFormulario('csrf_aulas');
$reagendar = $codigoPedido !== '';
$bd = ligar_bd();
$erro = '';
$codigo = $codigoPedido;
$horarioPedido = $_GET['horario'] ?? '';
$horario = is_string($horarioPedido) ? $horarioPedido : '';
$data = '';
$motivo = '';
$horarios = [];
$aula = null;
if ($reagendar) {
    $aula = obterFicha($bd,
        'SELECT codigo_aula, codigo_horario, data_aula FROM dbo.aulas WHERE codigo_aula = ?',
        [$codigo], 'Aula não encontrada.');
    $data = $aula['data_aula'];
} else {
    $horarios = $bd->query(
        'SELECT h.codigo_horario, h.codigo_disciplina, h.codigo_turma, h.dia_semana,
                h.hora_inicio, h.data_inicio, h.data_fim
         FROM dbo.horarios AS h'
    )->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);

    $data = campoFormulario('data_aula');
    $motivo = campoFormulario('motivo');
    if (!$reagendar) {
        $codigo = strtoupper(campoFormulario('codigo_aula'));
        $horario = campoFormulario('codigo_horario');
    }
    $erro = executarAlteracao($bd, function (PDO $bd) use ($reagendar, $codigo, $horario, $data, $motivo) {
        if ($reagendar) {
            reagendarAula($bd, $codigo, $data, $motivo, (int) $_SESSION['admin_id']);
        } else {
            criarAula($bd, $codigo, $horario, $data);
        }
        return ['aulas.php?codigo=' . rawurlencode($codigo), ['mensagem_aula' => $reagendar ? 'Data da aula atualizada.' : 'Aula criada no estado PREVISTA.']];
    }, 'a aula');
}

$titulo = $reagendar ? 'Alterar data da aula' : 'Criar aula';
$voltar = $reagendar ? 'aulas.php?codigo=' . rawurlencode($codigo) : 'aulas.php';

cabecalhoPagina($titulo);
?>
    <p><a href="<?= htmlspecialchars($voltar) ?>">Voltar às aulas</a></p>
    <?php mensagensPagina($erro); ?>

    <?php if (!$reagendar && !$horarios): ?>
        <p>Cria ou importa um horário para poderes adicionar uma aula.</p>
    <?php else: ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <?php if ($reagendar): ?>
                <p>Aula <?= htmlspecialchars($aula['codigo_aula']) ?> · Horário <?= htmlspecialchars($aula['codigo_horario']) ?></p>
            <?php else: ?>
                <p><label>Código da aula
                    <input name="codigo_aula" maxlength="20" required value="<?= htmlspecialchars($codigo) ?>">
                </label></p>
                <p><label>Horário
                    <select name="codigo_horario" required>
                        <option value="">Seleciona um horário</option>
                        <?php foreach ($horarios as $opcao): ?>
                            <?php
                            $valor = $opcao['codigo_horario'];
                            $rotulo = implode(' · ', [
                                $valor, $opcao['codigo_disciplina'], $opcao['codigo_turma'],
                                DIAS_HORARIO[(int) $opcao['dia_semana']], substr($opcao['hora_inicio'], 0, 5),
                                $opcao['data_inicio'] . ' a ' . $opcao['data_fim'],
                            ]);
                            ?>
                            <option value="<?= htmlspecialchars($valor) ?>" <?= $valor === $horario ? 'selected' : '' ?>>
                                <?= htmlspecialchars($rotulo) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label></p>
            <?php endif; ?>
            <p><label>Data da aula
                <input type="date" name="data_aula" required value="<?= htmlspecialchars($data) ?>">
            </label></p>
            <?php if ($reagendar): ?>
                <p><label>Motivo da alteração
                    <textarea name="motivo" maxlength="255" required><?= htmlspecialchars($motivo) ?></textarea>
                </label></p>
            <?php endif; ?>
            <button type="submit">Guardar aula</button>
        </form>
    <?php endif; ?>
</body>
</html>
