<?php

require_once __DIR__ . '/ligacao.php';

$ligacao = ligar_bd();
$consulta = $ligacao->query('SELECT DB_NAME()');
echo 'Base de dados: ' . $consulta->fetchColumn() . PHP_EOL;
