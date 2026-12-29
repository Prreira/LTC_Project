<?php

// Um erro não tratado fica no registo do servidor e não mostra dados internos na página.
set_exception_handler(function (Throwable $erro): void {
    error_log($erro->getMessage());
    http_response_code(503);
    echo "Serviço indisponível. Tenta novamente mais tarde.\n";
    exit(1);
});

function ligar_bd(): PDO
{
    $servidor = (string) getenv('LTC_DB_HOST');
    $porta = (string) getenv('LTC_DB_PORT');
    $base = (string) getenv('LTC_DB_NAME');
    $servidor = $servidor === '' ? 'localhost' : $servidor;
    $porta = $porta === '' ? '1433' : $porta;
    $base = $base === '' ? 'LTC_Presencas' : $base;
    if (!preg_match('/\A[A-Za-z0-9._-]+\z/', $servidor)
        || !preg_match('/\A[0-9]{1,5}\z/', $porta) || (int) $porta < 1 || (int) $porta > 65535
        || !preg_match('/\A[A-Za-z0-9_]{1,128}\z/', $base)) {
        throw new RuntimeException('Configuração SQL inválida. Verifica LTC_DB_HOST, LTC_DB_PORT e LTC_DB_NAME.');
    }

    return new PDO(
        "sqlsrv:Driver=ODBC Driver 18 for SQL Server;Server=tcp:{$servidor},{$porta};Database={$base};Encrypt=yes;TrustServerCertificate=yes",
        null,
        null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}
