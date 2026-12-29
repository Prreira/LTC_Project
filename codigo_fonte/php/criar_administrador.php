<?php

require_once __DIR__ . '/ligacao.php';

$utilizador = trim($argv[1] ?? '');
$palavraPasse = getenv('LTC_ADMIN_PASSWORD');

if ($utilizador === '' || strlen($utilizador) > 64) {
    fwrite(STDERR, "Indica um utilizador com 1 a 64 caracteres.\n");
    exit(1);
}

if ($palavraPasse === false || strlen($palavraPasse) > 72
    || preg_match('/^.{8,}$/us', $palavraPasse) !== 1) {
    fwrite(STDERR, "A palavra-passe deve ter pelo menos 8 caracteres e até 72 bytes.\n");
    exit(1);
}

$hash = password_hash($palavraPasse, PASSWORD_BCRYPT, ['cost' => 12]);
$ligacao = ligar_bd();
$ligacao->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
$ligacao->beginTransaction();

try {
    $consulta = $ligacao->prepare('SELECT 1 FROM dbo.contas WHERE perfil = ?');
    $consulta->execute(['ADMINISTRADOR']);
    $existeAdministrador = $consulta->fetchColumn() !== false;
    $consulta->closeCursor();

    if ($existeAdministrador) {
        $ligacao->rollBack();
        fwrite(STDERR, "Já existe uma conta de administrador.\n");
        exit(1);
    }

    $inserir = $ligacao->prepare(
        'INSERT INTO dbo.contas (utilizador, perfil, palavra_passe_hash) VALUES (?, ?, ?)'
    );
    $inserir->execute([$utilizador, 'ADMINISTRADOR', $hash]);
    $ligacao->commit();

    echo "Conta de administrador criada.\n";
} catch (PDOException $erro) {
    $ligacao->rollBack();
    fwrite(STDERR, "Não foi possível criar a conta de administrador.\n");
    exit(1);
}