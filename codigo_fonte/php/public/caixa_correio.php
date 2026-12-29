<?php
require_once __DIR__ . '/../apresentacao.php';
require_once __DIR__ . '/../validacao_administracao.php';

exigirAdministrador();

$mensagens = array_reverse($_SESSION['correio_simulado'] ?? []);

cabecalhoPagina('Correio simulado');
?>
    <p><a href="index.php">Voltar ao portal</a></p>

    <?php foreach ($mensagens as $mensagem): ?>
        <p><strong>Para:</strong> <?= htmlspecialchars($mensagem['destinatario']) ?></p>
        <p><strong>Assunto:</strong> <?= htmlspecialchars($mensagem['assunto']) ?></p>
        <p><?= htmlspecialchars($mensagem['mensagem']) ?></p>
        <p><a href="<?= htmlspecialchars($mensagem['ligacao']) ?>">
            <?= htmlspecialchars($mensagem['ligacao']) ?>
        </a></p>
        <hr>
    <?php endforeach; ?>
</body>
</html>