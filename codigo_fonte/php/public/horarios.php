<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_horarios.php';

exigirAdministrador();

$csrf = tokenFormulario('csrf_horarios');
$dados = array_fill_keys([
    'codigo_horario', 'atribuicao', 'codigo_sala', 'dia_semana',
    'hora_inicio', 'hora_fim', 'data_inicio', 'data_fim',
], '');
$erro = '';
$bd = ligar_bd();
$edicao = $_GET['editar'] ?? '';
if (!is_string($edicao) || ($edicao !== '' && !preg_match(PADRAO_CODIGO, $edicao))) {
    http_response_code(400);
    exit('Código de horário inválido.');
}

$podeEditar = true;
if ($edicao !== '') {
    $horario = obterFicha($bd, 
        'SELECT h.codigo_horario, h.codigo_disciplina, h.codigo_turma, h.codigo_sala,
                h.dia_semana, h.hora_inicio, h.hora_fim, h.data_inicio, h.data_fim,
                CASE WHEN EXISTS (SELECT 1 FROM dbo.aulas AS a WHERE a.codigo_horario = h.codigo_horario)
                     THEN 1 ELSE 0 END AS tem_aulas
         FROM dbo.horarios AS h WHERE h.codigo_horario = ?'
    , [$edicao], 'Horário não encontrado.');

    $edicao = $horario['codigo_horario'];
    $podeEditar = !(bool) $horario['tem_aulas'];
    $dados = [
        'codigo_horario' => $edicao,
        'atribuicao' => $horario['codigo_disciplina'] . '|' . $horario['codigo_turma'],
        'codigo_sala' => $horario['codigo_sala'],
        'dia_semana' => (string) $horario['dia_semana'],
        'hora_inicio' => substr($horario['hora_inicio'], 0, 5),
        'hora_fim' => substr($horario['hora_fim'], 0, 5),
        'data_inicio' => $horario['data_inicio'],
        'data_fim' => $horario['data_fim'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);

    foreach (array_keys($dados) as $campo) {
        $dados[$campo] = campoFormulario($campo);
    }
    $dados['codigo_horario'] = $edicao !== '' ? $edicao : strtoupper($dados['codigo_horario']);
    $acao = $_POST['acao'] ?? 'guardar';
    $erro = executarAlteracao($bd, function (PDO $bd) use ($acao, $edicao, $dados) {
        if ($acao === 'eliminar' && $edicao !== '') {
            eliminarHorario($bd, $edicao);
            $mensagem = "Horário {$edicao} eliminado.";
        } elseif ($acao === 'guardar') {
            guardarHorario($bd, $dados, $edicao !== '');
            $mensagem = $edicao === '' ? "Horário {$dados['codigo_horario']} criado." : "Horário {$edicao} atualizado.";
        } else {
            throw new DomainException('Ação de horário inválida.');
        }
        $avisos = ['mensagem_horario' => $mensagem];
        if ($edicao === '') {
            $avisos['horario_criado'] = $dados['codigo_horario'];
        }
        return ['horarios.php', $avisos];
    }, 'o horário');
}

$atribuicoes = $bd->query(
    'SELECT a.codigo_disciplina, a.codigo_turma, d.nome
     FROM dbo.atribuicoes AS a
     JOIN dbo.docentes AS d ON d.numero_mecanografico = a.numero_mecanografico'
)->fetchAll(PDO::FETCH_ASSOC);
$salas = $bd->query('SELECT codigo_sala, edificio FROM dbo.salas')->fetchAll(PDO::FETCH_ASSOC);
$horarios = $bd->query(
    'SELECT h.codigo_horario, h.codigo_disciplina, h.codigo_turma, h.codigo_sala,
            h.dia_semana, h.hora_inicio, h.hora_fim, h.data_inicio, h.data_fim, d.nome,
            CASE WHEN EXISTS (SELECT 1 FROM dbo.aulas AS a WHERE a.codigo_horario = h.codigo_horario)
                 THEN 1 ELSE 0 END AS tem_aulas
     FROM dbo.horarios AS h
     JOIN dbo.docentes AS d ON d.numero_mecanografico = h.numero_mecanografico'
)->fetchAll(PDO::FETCH_ASSOC);
$criado = $_SESSION['horario_criado'] ?? '';
$mensagem = lerMensagem('mensagem_horario');
unset($_SESSION['horario_criado']);

cabecalhoPagina('Gerir horários');
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="aulas.php">Gerir aulas</a> · <a href="atribuicoes.php">Gerir atribuições</a></p>

    <?php mensagensPagina($erro, $mensagem); ?>
    <?php if ($criado !== ''): ?>
        <p><a href="editar_aula.php?horario=<?= rawurlencode($criado) ?>">Criar aula para este horário</a></p>
    <?php endif; ?>

    <h2><?= $edicao === '' ? 'Criar horário' : 'Editar horário ' . htmlspecialchars($edicao) ?></h2>
    <?php if ($edicao !== ''): ?>
        <p><a href="horarios.php">Criar outro horário</a></p>
    <?php endif; ?>
    <?php if (!$podeEditar): ?>
        <p>Este horário já tem aulas associadas. Para alterar o planeamento, cria outro horário.</p>
    <?php elseif (!$atribuicoes || !$salas): ?>
        <p>É necessária pelo menos uma atribuição e uma sala para criar um horário.</p>
    <?php else: ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <?php if ($edicao === ''): ?>
                <p><label>Código do horário
                    <input name="codigo_horario" maxlength="20" required value="<?= htmlspecialchars($dados['codigo_horario']) ?>">
                </label></p>
            <?php endif; ?>
            <p><label>Atribuição
                <select name="atribuicao" required>
                    <option value="">Seleciona uma atribuição</option>
                    <?php foreach ($atribuicoes as $atribuicao): ?>
                        <?php $valor = $atribuicao['codigo_disciplina'] . '|' . $atribuicao['codigo_turma']; ?>
                        <option value="<?= htmlspecialchars($valor) ?>" <?= $dados['atribuicao'] === $valor ? 'selected' : '' ?>>
                            <?= htmlspecialchars($atribuicao['codigo_disciplina'] . ' · ' . $atribuicao['codigo_turma'] . ' · ' . $atribuicao['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label></p>
            <p><label>Sala
                <select name="codigo_sala" required>
                    <option value="">Seleciona uma sala</option>
                    <?php foreach ($salas as $sala): ?>
                        <?php $valor = $sala['codigo_sala']; ?>
                        <option value="<?= htmlspecialchars($valor) ?>" <?= $dados['codigo_sala'] === $valor ? 'selected' : '' ?>>
                            <?= htmlspecialchars($valor . ' · ' . $sala['edificio']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label></p>
            <p><label>Dia da semana
                <select name="dia_semana" required>
                    <option value="">Seleciona um dia</option>
                    <?php foreach (DIAS_HORARIO as $dia => $nome): ?>
                        <option value="<?= $dia ?>" <?= $dados['dia_semana'] === (string) $dia ? 'selected' : '' ?>><?= $nome ?></option>
                    <?php endforeach; ?>
                </select>
            </label></p>
            <?php foreach ([
                'hora_inicio' => ['Hora inicial', 'time'],
                'hora_fim' => ['Hora final', 'time'],
                'data_inicio' => ['Início da vigência', 'date'],
                'data_fim' => ['Fim da vigência', 'date'],
            ] as $campo => [$rotulo, $tipo]): ?>
                <p><label><?= $rotulo ?>
                    <input type="<?= $tipo ?>" name="<?= $campo ?>" required value="<?= htmlspecialchars($dados[$campo]) ?>">
                </label></p>
            <?php endforeach; ?>
            <button type="submit" name="acao" value="guardar">Guardar horário</button>
        </form>
    <?php endif; ?>

    <?php if ($edicao !== '' && $podeEditar): ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <button type="submit" name="acao" value="eliminar">Eliminar horário <?= htmlspecialchars($edicao) ?></button>
        </form>
    <?php endif; ?>

    <h2>Horários existentes</h2>
    <?php if (!$horarios): ?>
        <p>Ainda não existem horários registados.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Código</th><th>Docente</th><th>Disciplina</th><th>Turma</th><th>Sala</th>
                    <th>Dia</th><th>Início</th><th>Fim</th><th>Vigência</th><th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($horarios as $horario): ?>
                    <tr>
                        <td><?= htmlspecialchars($horario['codigo_horario']) ?></td>
                        <td><?= htmlspecialchars($horario['nome']) ?></td>
                        <td><?= htmlspecialchars($horario['codigo_disciplina']) ?></td>
                        <td><?= htmlspecialchars($horario['codigo_turma']) ?></td>
                        <td><?= htmlspecialchars($horario['codigo_sala']) ?></td>
                        <td><?= DIAS_HORARIO[(int) $horario['dia_semana']] ?></td>
                        <td><?= htmlspecialchars(substr($horario['hora_inicio'], 0, 5)) ?></td>
                        <td><?= htmlspecialchars(substr($horario['hora_fim'], 0, 5)) ?></td>
                        <td><?= htmlspecialchars($horario['data_inicio'] . ' a ' . $horario['data_fim']) ?></td>
                        <td>
                            <?php if ($horario['tem_aulas']): ?>
                                Tem aulas associadas
                            <?php else: ?>
                                <a href="horarios.php?editar=<?= rawurlencode($horario['codigo_horario']) ?>">Editar ou eliminar</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
