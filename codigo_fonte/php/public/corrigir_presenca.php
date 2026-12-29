<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_presencas.php';

exigirAdministrador();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (isset($_GET['id']) && $id === false) {
    http_response_code(400);
    exit('Identificador de presença inválido.');
}

$csrf = tokenFormulario('csrf_presencas');
$erro = '';
$codigo = '';
$declarado = '';
$motivo = '';
$bd = ligar_bd();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarTokenFormulario($csrf);

    $acao = $_POST['acao'] ?? '';
    $motivo = campoFormulario('motivo');
    $codigo = strtoupper(campoFormulario('codigo_aula'));
    $declarado = campoFormulario('instante');

    $erro = executarAlteracao($bd, function (PDO $bd) use ($id, $acao, $codigo, $declarado, $motivo) {
        $admin = (int) $_SESSION['admin_id'];
        $idResultado = $id;
        if ($id === false && $acao === 'registar') {
            $idResultado = registarPresencaManual($bd, $codigo, $declarado, $motivo, $admin);
        } elseif ($id !== false && is_string($acao)) {
            alterarEstadoPresenca($bd, $id, $acao, $motivo, $admin);
        } else {
            throw new DomainException('Ação de presença inválida.');
        }
        return ['corrigir_presenca.php?id=' . $idResultado, ['mensagem_presenca' => 'Alteração registada no histórico.']];
    });
}

$presenca = null;
$historico = [];
if ($id !== false) {
    $consulta = $bd->prepare(
        'SELECT p.numero_mecanografico, p.codigo_aula, d.nome, p.estado, p.origem,
                p.instante_presenca_utc, p.instante_registo_utc, c.utilizador AS autor_registo
         FROM dbo.presencas AS p
         JOIN dbo.docentes AS d ON d.numero_mecanografico = p.numero_mecanografico
         LEFT JOIN dbo.contas AS c ON c.id_conta = p.id_administrador
         WHERE p.id_presenca = ?'
    );
    $consulta->execute([$id]);
    $presenca = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$presenca) {
        http_response_code(404);
        exit('Presença não encontrada.');
    }
    $consulta->closeCursor();
    $consulta = $bd->prepare(
        'SELECT h.estado_anterior, h.estado_novo, h.motivo, h.instante_alteracao_utc, c.utilizador
         FROM dbo.historico_presencas AS h
         JOIN dbo.contas AS c ON c.id_conta = h.id_administrador
         WHERE h.id_presenca = ?'
    );
    $consulta->execute([$id]);
    $historico = $consulta->fetchAll(PDO::FETCH_ASSOC);
}

$mensagem = lerMensagem('mensagem_presenca');
$titulo = $presenca ? 'Corrigir presença' : 'Registar presença manual';

cabecalhoPagina($titulo);
?>
    <p><a href="presencas.php">Voltar às presenças</a></p>

    <?php mensagensPagina($erro, $mensagem); ?>

    <?php if ($presenca): ?>
        <dl>
            <dt>Docente</dt>
            <dd><?= htmlspecialchars($presenca['numero_mecanografico'] . ' — ' . $presenca['nome']) ?></dd>
            <dt>Aula</dt><dd><?= htmlspecialchars($presenca['codigo_aula']) ?></dd>
            <dt>Estado</dt><dd><?= htmlspecialchars($presenca['estado']) ?></dd>
            <dt>Origem</dt><dd><?= htmlspecialchars($presenca['origem']) ?></dd>
            <dt>Presença (Lisboa)</dt><dd><?= mostrarHoraLisboa($presenca['instante_presenca_utc']) ?></dd>
            <dt>Gravação (Lisboa)</dt><dd><?= mostrarHoraLisboa($presenca['instante_registo_utc']) ?></dd>
            <?php if ($presenca['autor_registo'] !== null): ?>
                <dt>Autor do registo</dt><dd><?= htmlspecialchars($presenca['autor_registo']) ?></dd>
            <?php endif; ?>
        </dl>
    <?php endif; ?>

    <form method="post">
        <?php campoCsrf($csrf); ?>
        <?php if (!$presenca): ?>
            <p><label>Código da aula
                <input name="codigo_aula" maxlength="20" required value="<?= htmlspecialchars($codigo) ?>">
            </label></p>
            <p>O programa usa o docente responsável pelo horário da aula.</p>
            <p><label>Data e hora da presença (Lisboa)
                <input type="datetime-local" name="instante" required value="<?= htmlspecialchars($declarado) ?>">
            </label></p>
        <?php endif; ?>
        <p><label>Motivo
            <textarea name="motivo" maxlength="255" required><?= htmlspecialchars($motivo) ?></textarea>
        </label></p>
        <?php if (!$presenca): ?>
            <button type="submit" name="acao" value="registar">Registar presença</button>
        <?php elseif ($presenca['estado'] === 'REGISTADA'): ?>
            <button type="submit" name="acao" value="anular">Anular presença</button>
        <?php else: ?>
            <button type="submit" name="acao" value="repor">Repor presença</button>
        <?php endif; ?>
    </form>

    <?php if ($presenca): ?>
        <h2>Histórico administrativo</h2>
        <?php if (!$historico): ?>
            <p>Sem alterações administrativas registadas.</p>
        <?php else: ?>
            <table>
                <thead><tr>
                    <th>Instante (Lisboa)</th><th>Anterior</th><th>Novo</th><th>Motivo</th><th>Autor</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($historico as $linha): ?>
                        <tr>
                            <td><?= mostrarHoraLisboa($linha['instante_alteracao_utc']) ?></td>
                            <td><?= htmlspecialchars($linha['estado_anterior'] ?? 'Sem presença') ?></td>
                            <td><?= htmlspecialchars($linha['estado_novo']) ?></td>
                            <td><?= htmlspecialchars($linha['motivo']) ?></td>
                            <td><?= htmlspecialchars($linha['utilizador']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
