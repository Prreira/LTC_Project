<?php

require_once __DIR__ . '/../validacao_administracao.php';

exigirAdministrador();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Usa o botão Terminar sessão no portal.');
}
validarTokenFormulario(tokenFormulario('csrf_sessao'));

$_SESSION = [];
session_destroy();
header('Location: index.php', true, 303);
