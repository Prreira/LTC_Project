<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../gestao_presencas.php';

exigirAdministrador();

$indicadores = obterIndicadoresDocentes(ligar_bd());

cabecalhoPagina('Indicadores de presenças');
?>
    <p><a href="index.php">Voltar ao portal</a> · <a href="presencas.php">Consultar presenças</a></p>

    <?php if (!$indicadores): ?>
        <p>Ainda não existem docentes registados.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th scope="col">Número mecanográfico</th>
                    <th scope="col">Docente</th>
                    <th scope="col">Aulas realizadas</th>
                    <th scope="col">Presenças válidas</th>
                    <th scope="col">Faltas</th>
                    <th scope="col">Percentagem de presença</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($indicadores as $docente): ?>
                    <tr>
                        <td><?= htmlspecialchars($docente['numero_mecanografico']) ?></td>
                        <td><?= htmlspecialchars($docente['nome']) ?></td>
                        <td><?= $docente['realizadas'] ?></td>
                        <td><?= $docente['presencas'] ?></td>
                        <td><?= $docente['faltas'] ?></td>
                        <td><?= $docente['percentagem'] === null
                            ? 'Sem dados'
                            : number_format($docente['percentagem'], 2, ',', '') . '%' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
