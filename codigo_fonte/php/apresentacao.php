<?php

function cabecalhoPagina(string $titulo, ?string $cabecalho = null): void
{
    ?>
<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($titulo) ?></title>
</head>
<body>
    <h1><?= htmlspecialchars($cabecalho ?? $titulo) ?></h1>
    <?php
}

function mensagensPagina(string $erro, string $mensagem = ''): void
{
    if ($erro !== '') {
        echo '<p role="alert">', htmlspecialchars($erro), '</p>';
    }
    if ($mensagem !== '') {
        echo '<p role="status">', htmlspecialchars($mensagem), '</p>';
    }
}

function campoCsrf(string $csrf): void
{
    echo '<input type="hidden" name="csrf" value="', htmlspecialchars($csrf), '">';
}

function mostrarHoraLisboa(string $instante): string
{
    $data = new DateTimeImmutable($instante, new DateTimeZone('UTC'));
    return $data->setTimezone(new DateTimeZone('Europe/Lisbon'))->format('d/m/Y H:i:s');
}
