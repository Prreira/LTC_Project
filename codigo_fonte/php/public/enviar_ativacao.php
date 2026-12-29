<?php

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../validacao_administracao.php';

exigirAdministrador();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Usa o botão Enviar ativação no portal.');
}

validarTokenFormulario(tokenFormulario('csrf_ativacao'));

$numero = $_POST['numero_mecanografico'] ?? null;

if (!is_string($numero) || preg_match(PADRAO_NUMERO, $numero) !== 1) {
    http_response_code(400);
    exit('Número mecanográfico inválido.');
}

$ligacao = ligar_bd();
$ligacao->beginTransaction();

try {
    $consulta = $ligacao->prepare(
        'SELECT nome, email
         FROM dbo.docentes WITH (UPDLOCK, HOLDLOCK)
         WHERE numero_mecanografico = ? AND ativo = 1'
    );
    $consulta->execute([$numero]);
    $docente = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();

    if (!$docente) {
        $ligacao->rollBack();
        http_response_code(404);
        exit('Docente inexistente ou inativo.');
    }

    $consulta = $ligacao->prepare(
        'SELECT id_conta FROM dbo.contas
         WHERE numero_mecanografico = ? AND perfil = ?'
    );
    $consulta->execute([$numero, 'DOCENTE']);
    $idConta = $consulta->fetchColumn();
    $consulta->closeCursor();

    if ($idConta === false) {
        $inserir = $ligacao->prepare(
            'INSERT INTO dbo.contas (utilizador, perfil, numero_mecanografico)
             OUTPUT INSERTED.id_conta VALUES (?, ?, ?)'
        );
        $inserir->execute([$numero, 'DOCENTE', $numero]);
        $idConta = $inserir->fetchColumn();
        $inserir->closeCursor();
    }

    $codigo = bin2hex(random_bytes(32));
    $codigoHash = hash('sha256', $codigo);

    $consulta = $ligacao->query(
        'SELECT CONVERT(varchar(19), SYSUTCDATETIME(), 126)'
    );
    $agora = new DateTimeImmutable($consulta->fetchColumn(), new DateTimeZone('UTC'));
    $consulta->closeCursor();
    $expira = $agora->modify('+30 minutes');

    $invalidar = $ligacao->prepare(
        'UPDATE dbo.ativacoes_conta
         SET invalidada_utc = ?
         WHERE id_conta = ? AND utilizada_utc IS NULL AND invalidada_utc IS NULL'
    );
    $invalidar->execute([$agora->format('Y-m-d\TH:i:s'), $idConta]);

    $inserir = $ligacao->prepare(
        'INSERT INTO dbo.ativacoes_conta
            (id_conta, codigo_hash, criada_utc, expira_utc)
         VALUES (?, ?, ?, ?)'
    );
    $inserir->execute([
        $idConta,
        $codigoHash,
        $agora->format('Y-m-d\TH:i:s'),
        $expira->format('Y-m-d\TH:i:s'),
    ]);

    $ligacao->commit();
} catch (PDOException $erro) {
    error_log($erro->getMessage());
    $ligacao->rollBack();
    http_response_code(500);
    exit('Não foi possível gerar a ativação.');
}

$_SESSION['correio_simulado'][] = [
    'destinatario' => $docente['email'],
    'assunto' => 'Ativação da conta do portal de presenças',
    'mensagem' => 'Usa a ligação abaixo para definir a tua palavra-passe. É válida durante 30 minutos.',
    'ligacao' => 'http://' . $_SERVER['HTTP_HOST'] . '/ativar.php#' . $codigo,
];

header('Location: caixa_correio.php');
exit;