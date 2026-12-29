<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_aulas.php';

exigirAdministrador();

$codigoPedido = $_GET['codigo'] ?? '';
$codigo = is_string($codigoPedido) ? strtoupper(trim($codigoPedido)) : '';
$erro = '';
$motivo = '';
$aulas = [];
$historico = [];
$csrf = tokenFormulario('csrf_aulas');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($post) {
    validarTokenFormulario($csrf);
}

if (!is_string($codigoPedido) || (($post || $codigo !== '') && !preg_match(PADRAO_CODIGO, $codigo))) {
    $erro = 'Indica um código de aula válido.';
} else {
    $bd = ligar_bd();
    if ($post) {
        $acao = is_string($_POST['acao'] ?? null) ? $_POST['acao'] : '';
        $motivo = campoFormulario('motivo');
        $erro = executarAlteracao($bd, function (PDO $bd) use ($codigo, $acao, $motivo) {
            alterarEstadoAula($bd, $codigo, $acao, $motivo, (int) $_SESSION['admin_id']);
            return ['aulas.php?codigo=' . rawurlencode($codigo), ['mensagem_aula' => 'Estado da aula atualizado e registado no histórico.']];
        });
    }

    $sql = 'SELECT a.codigo_aula, a.data_aula, a.estado, h.hora_inicio, h.hora_fim,
                   h.codigo_disciplina, h.codigo_turma, d.nome, SYSUTCDATETIME() AS agora_utc,
                   CASE WHEN EXISTS (SELECT 1 FROM dbo.presencas p WHERE p.codigo_aula = a.codigo_aula)
                       THEN 1 ELSE 0 END AS tem_presenca
            FROM dbo.aulas AS a
            JOIN dbo.horarios AS h ON h.codigo_horario = a.codigo_horario
            JOIN dbo.docentes AS d ON d.numero_mecanografico = h.numero_mecanografico';
    if ($codigo === '') {
        $consulta = $bd->query($sql);
    } else {
        $consulta = $bd->prepare($sql . ' WHERE a.codigo_aula = ?');
        $consulta->execute([$codigo]);
    }
    $aulas = $consulta->fetchAll(PDO::FETCH_ASSOC);
    if ($codigo !== '' && $aulas) {
        $consulta = $bd->prepare(
            'SELECT h.estado_anterior, h.estado_novo, h.data_anterior, h.data_nova,
                    h.motivo, h.instante_alteracao_utc, c.utilizador
             FROM dbo.historico_aulas AS h
             JOIN dbo.contas AS c ON c.id_conta = h.id_administrador
             WHERE h.codigo_aula = ?'
        );
        $consulta->execute([$codigo]);
        $historico = $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
}

$detalhe = $codigo !== '' ? ($aulas[0] ?? null) : null;
$mensagem = lerMensagem('mensagem_aula');
$lisboa = new DateTimeZone('Europe/Lisbon');
$utc = new DateTimeZone('UTC');

cabecalhoPagina('Gerir aulas');
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="indicadores.php">Indicadores de presenças</a></p>
    <p><a href="editar_aula.php">Criar aula</a> · <a href="horarios.php">Gerir horários</a></p>

    <form method="get" action="aulas.php">
        <label>Código da aula
            <input name="codigo" maxlength="20" value="<?= htmlspecialchars($codigo) ?>">
        </label>
        <button type="submit">Procurar</button>
        <a href="aulas.php">Ver todas</a>
    </form>

    <?php mensagensPagina($erro, $mensagem); ?>

    <?php if ($aulas): ?>
        <table>
            <thead>
                <tr>
                    <th>Código</th><th>Docente</th><th>Disciplina</th><th>Turma</th>
                    <th>Data</th><th>Início</th><th>Fim</th><th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($aulas as $aula): ?>
                    <tr>
                        <td><a href="aulas.php?codigo=<?= rawurlencode($aula['codigo_aula']) ?>"><?= htmlspecialchars($aula['codigo_aula']) ?></a></td>
                        <td><?= htmlspecialchars($aula['nome']) ?></td>
                        <td><?= htmlspecialchars($aula['codigo_disciplina']) ?></td>
                        <td><?= htmlspecialchars($aula['codigo_turma']) ?></td>
                        <td><?= (new DateTimeImmutable($aula['data_aula'], $lisboa))->format('d/m/Y') ?></td>
                        <td><?= htmlspecialchars(substr($aula['hora_inicio'], 0, 5)) ?></td>
                        <td><?= htmlspecialchars(substr($aula['hora_fim'], 0, 5)) ?></td>
                        <td><?= htmlspecialchars($aula['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($erro === ''): ?>
        <p><?= $codigo === '' ? 'Ainda não existem aulas.' : 'Aula não encontrada.' ?></p>
    <?php endif; ?>

    <?php if ($detalhe && $detalhe['estado'] === 'PREVISTA'): ?>
        <?php if (!$detalhe['tem_presenca']
            && inicioAula($detalhe['data_aula'], $detalhe['hora_inicio']) > new DateTimeImmutable($detalhe['agora_utc'], $utc)): ?>
            <p><a href="editar_aula.php?codigo=<?= rawurlencode($detalhe['codigo_aula']) ?>">Alterar data da aula</a></p>
        <?php endif; ?>
        <h2>Alterar estado</h2>
        <?php if (aulaTerminou($detalhe)): ?>
            <form method="post">
                <?php campoCsrf($csrf); ?>
                <button type="submit" name="acao" value="realizar">Marcar como realizada</button>
            </form>
        <?php else: ?>
            <p>A aula pode ser marcada como realizada depois da hora de fim.</p>
        <?php endif; ?>
        <form method="post">
            <?php campoCsrf($csrf); ?>
            <p><label>Motivo do cancelamento
                <textarea name="motivo" maxlength="255" required><?= htmlspecialchars($motivo) ?></textarea>
            </label></p>
            <button type="submit" name="acao" value="cancelar">Cancelar aula</button>
        </form>
    <?php endif; ?>

    <?php if ($detalhe): ?>
        <h2>Histórico da aula</h2>
        <?php if (!$historico): ?>
            <p>Sem alterações administrativas registadas.</p>
        <?php else: ?>
            <table>
                <thead><tr>
                    <th>Instante (Lisboa)</th><th>Anterior</th><th>Novo</th>
                    <th>Data anterior</th><th>Nova data</th><th>Motivo</th><th>Autor</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($historico as $linha): ?>
                        <tr>
                            <td><?= mostrarHoraLisboa($linha['instante_alteracao_utc']) ?></td>
                            <td><?= htmlspecialchars($linha['estado_anterior']) ?></td>
                            <td><?= htmlspecialchars($linha['estado_novo']) ?></td>
                            <td><?= htmlspecialchars($linha['data_anterior'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($linha['data_nova'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($linha['motivo'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($linha['utilizador']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
