<?php

require_once __DIR__ . '/validacao_administracao.php';

function guardarDocente(PDO $bd, string $numero, string $nome, string $email, string $ativo, bool $editar): void
{
    if (!preg_match(PADRAO_NUMERO, $numero)) {
        throw new DomainException('Indica um número mecanográfico de seis algarismos.');
    }
    if (!textoFichaValido($nome)) {
        throw new DomainException('O nome deve ter entre 2 e 120 caracteres.');
    }
    $email = strtolower($email);
    if (!cabeEmNvarchar($email, 254)
        || !preg_match('/\A[^@\s\p{Z}\p{C}]+@ispgaya\.pt\z/u', $email)) {
        throw new DomainException('Indica um email válido com o domínio ispgaya.pt.');
    }
    if (!in_array($ativo, ['0', '1'], true)) {
        throw new DomainException('Seleciona o estado do docente.');
    }

    $existente = bloquearDocente($bd, $numero);
    if ($editar && !$existente) {
        throw new DomainException('Docente não encontrado.');
    }
    if (!$editar && $existente) {
        throw new DomainException('Já existe um docente com este número mecanográfico.');
    }
    if (existe($bd,
        'SELECT 1 FROM dbo.docentes WITH (UPDLOCK, HOLDLOCK) WHERE email = ? AND numero_mecanografico <> ?',
        [$email, $numero])) {
        throw new DomainException('Este email já está associado a outro docente.');
    }

    if ($editar) {
        $consulta = $bd->prepare('UPDATE dbo.docentes SET nome = ?, email = ?, ativo = ? WHERE numero_mecanografico = ?');
        $consulta->execute([$nome, $email, (int) $ativo, $numero]);
        if ($email !== $existente['email'] || ($ativo === '0' && (bool) $existente['ativo'])) {
            $consulta = $bd->prepare(
                'UPDATE a SET invalidada_utc = SYSUTCDATETIME()
                 FROM dbo.ativacoes_conta AS a
                 JOIN dbo.contas AS c ON c.id_conta = a.id_conta
                 WHERE c.numero_mecanografico = ? AND a.utilizada_utc IS NULL AND a.invalidada_utc IS NULL'
            );
            $consulta->execute([$numero]);
        }
    } else {
        $consulta = $bd->prepare('INSERT INTO dbo.docentes (numero_mecanografico, nome, email, ativo) VALUES (?, ?, ?, ?)');
        $consulta->execute([$numero, $nome, $email, (int) $ativo]);
    }
}

function eliminarDocente(PDO $bd, string $numero): void
{
    if (!bloquearDocente($bd, $numero)) {
        throw new DomainException('Docente não encontrado.');
    }
    if (existe($bd,
        'SELECT 1 WHERE EXISTS (SELECT 1 FROM dbo.atribuicoes WITH (HOLDLOCK) WHERE numero_mecanografico = ?)
            OR EXISTS (SELECT 1 FROM dbo.contas WITH (HOLDLOCK) WHERE numero_mecanografico = ?)
            OR EXISTS (SELECT 1 FROM dbo.presencas WITH (HOLDLOCK) WHERE numero_mecanografico = ?)',
        [$numero, $numero, $numero])) {
        throw new DomainException('O docente tem atribuições, conta ou presenças associadas. Podes inativar a ficha.');
    }
    $bd->prepare('DELETE FROM dbo.docentes WHERE numero_mecanografico = ?')->execute([$numero]);
}

function bloquearDocente(PDO $bd, string $numero): array|false
{
    $consulta = $bd->prepare('SELECT email, ativo FROM dbo.docentes WITH (UPDLOCK, HOLDLOCK) WHERE numero_mecanografico = ?');
    $consulta->execute([$numero]);
    $docente = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    return $docente;
}
