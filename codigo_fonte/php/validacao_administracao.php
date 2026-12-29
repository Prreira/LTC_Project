<?php

const DIAS_HORARIO = [
    1 => 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado', 'Domingo',
];

const PADRAO_CODIGO = '/\A[A-Za-z0-9_-]{1,20}\z/';
const PADRAO_ATRIBUICAO = '/\A([A-Za-z0-9_-]{1,20})\|([A-Za-z0-9_-]{1,20})\z/';
const PADRAO_NUMERO = '/\A[0-9]{6}\z/';

// O SQL Server mede NVARCHAR em unidades UTF-16.
function cabeEmNvarchar(string $texto, int $limite): bool
{
    $utf16 = preg_match('//u', $texto) ? iconv('UTF-8', 'UTF-16LE', $texto) : false;
    return $utf16 !== false && strlen($utf16) <= 2 * $limite;
}

function textoFichaValido(string $texto): bool
{
    return preg_match('/\A.{2,120}\z/us', $texto) && cabeEmNvarchar($texto, 120);
}

function dataCivilValida(string $valor): bool
{
    if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $partes)) {
        return false;
    }
    return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
}

function validarMotivoAdministrativo(string $motivo): void
{
    if (trim($motivo) === '' || !cabeEmNvarchar($motivo, 255)) {
        throw new DomainException('Indica um motivo entre 1 e 255 caracteres.');
    }
}

function exigirAdministrador(): void
{
    session_start();
    if (!isset($_SESSION['admin_id'])) {
        header('Location: index.php');
        exit;
    }
}

function tokenFormulario(string $chave): string
{
    $_SESSION[$chave] ??= bin2hex(random_bytes(32));
    return $_SESSION[$chave];
}

function validarTokenFormulario(string $csrf): void
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit('Pedido inválido. Volta a abrir a página.');
    }
}

// A operação devolve o destino e os avisos que só devem aparecer após o commit.
function executarAlteracao(PDO $bd, callable $operacao, string $objeto = 'a alteração'): string
{
    try {
        $bd->beginTransaction();
        [$destino, $avisos] = $operacao($bd);
        $bd->commit();
    } catch (Throwable $erro) {
        if ($bd->inTransaction()) {
            $bd->rollBack();
        }
        if ($erro instanceof DomainException) {
            return $erro->getMessage();
        }
        if (!($erro instanceof PDOException)) {
            throw $erro;
        }
        error_log($erro->getMessage());
        return "Não foi possível guardar $objeto. Atualiza a página e tenta novamente.";
    }

    foreach ($avisos as $chave => $mensagem) {
        $_SESSION[$chave] = $mensagem;
    }
    header('Location: ' . $destino, true, 303);
    exit;
}

function campoFormulario(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function lerMensagem(string $chave): string
{
    $mensagem = $_SESSION[$chave] ?? '';
    unset($_SESSION[$chave]);
    return $mensagem;
}

function existe(PDO $bd, string $sql, array $parametros): bool
{
    $consulta = $bd->prepare($sql);
    $consulta->execute($parametros);
    $existe = $consulta->fetchColumn() !== false;
    $consulta->closeCursor();
    return $existe;
}

function obterFicha(PDO $bd, string $sql, array $parametros, string $erro): array
{
    $consulta = $bd->prepare($sql);
    $consulta->execute($parametros);
    $ficha = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$ficha) {
        http_response_code(404);
        exit($erro);
    }
    return $ficha;
}
