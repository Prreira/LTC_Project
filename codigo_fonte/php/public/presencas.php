<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../validacao_administracao.php';

exigirAdministrador();

$campos = [
    'docente' => ['Docente', 'd.numero_mecanografico = ?', PADRAO_NUMERO],
    'disciplina' => ['Disciplina', 'h.codigo_disciplina = ?', PADRAO_CODIGO],
    'turma' => ['Turma', 'h.codigo_turma = ?', PADRAO_CODIGO],
    'data_de' => ['Data inicial', 'a.data_aula >= ?', null],
    'data_ate' => ['Data final', 'a.data_aula <= ?', null],
];
$filtros = [];
$condicoes = [];
$parametros = [];
$erros = [];

foreach ($campos as $campo => [$rotulo, $condicao, $padrao]) {
    $valor = $_GET[$campo] ?? '';
    $filtros[$campo] = is_string($valor) ? trim($valor) : '';
    if ($valor === '' || (is_string($valor) && $filtros[$campo] === '')) {
        continue;
    }

    $texto = $filtros[$campo];
    if (!is_string($valor) || !($padrao === null ? dataCivilValida($texto) : preg_match($padrao, $texto))) {
        $erros[] = "Valor inválido no filtro «{$rotulo}».";
        continue;
    }
    $condicoes[] = $condicao;
    $parametros[] = $texto;
}

if (!$erros && $filtros['data_de'] !== '' && $filtros['data_ate'] !== ''
    && $filtros['data_de'] > $filtros['data_ate']) {
    $erros[] = 'A data inicial tem de ser anterior ou igual à data final.';
}

$ligacao = ligar_bd();
$listas = [
    'docente' => $ligacao->query(
        'SELECT numero_mecanografico AS codigo, nome AS descricao FROM dbo.docentes'
    )->fetchAll(PDO::FETCH_ASSOC),
    'disciplina' => $ligacao->query(
        'SELECT codigo_disciplina AS codigo, nome AS descricao FROM dbo.disciplinas'
    )->fetchAll(PDO::FETCH_ASSOC),
    'turma' => $ligacao->query(
        'SELECT codigo_turma AS codigo, curso AS descricao FROM dbo.turmas'
    )->fetchAll(PDO::FETCH_ASSOC),
];

$presencas = [];
if (!$erros) {
    $sql = 'SELECT p.id_presenca, p.numero_mecanografico, d.nome, p.codigo_aula,
                   h.codigo_disciplina, h.codigo_turma, a.data_aula,
                   p.instante_presenca_utc, p.estado, p.origem
            FROM dbo.presencas AS p
            JOIN dbo.docentes AS d ON d.numero_mecanografico = p.numero_mecanografico
            JOIN dbo.aulas AS a ON a.codigo_aula = p.codigo_aula
            JOIN dbo.horarios AS h ON h.codigo_horario = a.codigo_horario';
    if ($condicoes) {
        $sql .= ' WHERE ' . implode(' AND ', $condicoes);
    }
    $consulta = $ligacao->prepare($sql);
    $consulta->execute($parametros);
    $presencas = $consulta->fetchAll(PDO::FETCH_ASSOC);
}

$lisboa = new DateTimeZone('Europe/Lisbon');

cabecalhoPagina('Presenças registadas');
?>
    <p><a href="index.php">Voltar ao portal</a></p>
    <p><a href="indicadores.php">Indicadores de presenças</a></p>
    <p><a href="corrigir_presenca.php">Registar presença manual</a></p>

    <form method="get" action="presencas.php">
        <fieldset>
            <legend>Filtros de presenças</legend>
            <?php foreach ($listas as $campo => $opcoes): ?>
                <p>
                    <label><?= htmlspecialchars($campos[$campo][0]) ?>
                        <select name="<?= htmlspecialchars($campo) ?>">
                            <option value="">Todos</option>
                            <?php foreach ($opcoes as $opcao): ?>
                                <?php $codigo = trim($opcao['codigo']); ?>
                                <option value="<?= htmlspecialchars($codigo) ?>"
                                    <?= $filtros[$campo] === $codigo ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($codigo . ' — ' . $opcao['descricao']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </p>
            <?php endforeach; ?>
            <p>
                <label>Data inicial da aula
                    <input type="date" name="data_de" value="<?= htmlspecialchars($filtros['data_de']) ?>">
                </label>
                <label>Data final da aula
                    <input type="date" name="data_ate" value="<?= htmlspecialchars($filtros['data_ate']) ?>">
                </label>
            </p>
            <button type="submit">Filtrar</button>
            <a href="presencas.php">Limpar filtros</a>
        </fieldset>
    </form>

    <?php if ($erros): ?>
        <ul role="alert">
            <?php foreach ($erros as $erro): ?>
                <li><?= htmlspecialchars($erro) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php elseif (!$presencas): ?>
        <p><?= $condicoes ? 'Nenhuma presença corresponde aos filtros.' : 'Ainda não existem presenças registadas.' ?></p>
    <?php else: ?>
        <p>Presenças encontradas: <?= count($presencas) ?></p>
        <table>
            <thead>
                <tr>
                    <th>Docente</th>
                    <th>Aula</th>
                    <th>Disciplina</th>
                    <th>Turma</th>
                    <th>Data da aula</th>
                    <th>Presença (Lisboa)</th>
                    <th>Estado</th>
                    <th>Origem</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($presencas as $presenca): ?>
                    <?php
                    $dataAula = new DateTimeImmutable($presenca['data_aula'], $lisboa);
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($presenca['numero_mecanografico'] . ' — ' . $presenca['nome']) ?></td>
                        <td><?= htmlspecialchars($presenca['codigo_aula']) ?></td>
                        <td><?= htmlspecialchars($presenca['codigo_disciplina']) ?></td>
                        <td><?= htmlspecialchars($presenca['codigo_turma']) ?></td>
                        <td><?= $dataAula->format('d/m/Y') ?></td>
                        <td><?= mostrarHoraLisboa($presenca['instante_presenca_utc']) ?></td>
                        <td><?= htmlspecialchars($presenca['estado']) ?></td>
                        <td><?= htmlspecialchars($presenca['origem']) ?></td>
                        <td><a href="corrigir_presenca.php?id=<?= (int) $presenca['id_presenca'] ?>">Corrigir ou consultar histórico</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
