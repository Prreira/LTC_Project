<?php

require_once __DIR__ . '/validacao_administracao.php';

function inicioAula(string $data, string $hora): DateTimeImmutable
{
    return new DateTimeImmutable($data . ' ' . $hora, new DateTimeZone('Europe/Lisbon'));
}

function validarDataNoHorario(array $horario, string $data): void
{
    if (!dataCivilValida($data)) {
        throw new DomainException('Indica uma data de aula válida.');
    }
    if ($data < $horario['data_inicio'] || $data > $horario['data_fim']) {
        throw new DomainException('A data tem de estar dentro do período de vigência do horário.');
    }
    if ((int) inicioAula($data, '00:00')->format('N') !== (int) $horario['dia_semana']) {
        throw new DomainException('A data tem de corresponder ao dia da semana do horário.');
    }
}

function verificarDataLivre(PDO $bd, string $horario, string $data): void
{
    if (existe($bd,
        'SELECT 1 FROM dbo.aulas WITH (UPDLOCK, HOLDLOCK) WHERE codigo_horario = ? AND data_aula = ?',
        [$horario, $data])) {
        throw new DomainException('Já existe uma aula deste horário nessa data.');
    }
}

function criarAula(PDO $bd, string $codigo, string $horario, string $data): void
{
    if (!preg_match(PADRAO_CODIGO, $codigo)) {
        throw new DomainException('Indica um código de aula válido.');
    }
    $consulta = $bd->prepare(
        'SELECT dia_semana, data_inicio, data_fim FROM dbo.horarios WITH (HOLDLOCK) WHERE codigo_horario = ?'
    );
    $consulta->execute([$horario]);
    $dados = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$dados) {
        throw new DomainException('Seleciona um horário existente.');
    }
    validarDataNoHorario($dados, $data);

    if (existe($bd, 'SELECT 1 FROM dbo.aulas WITH (UPDLOCK, HOLDLOCK) WHERE codigo_aula = ?', [$codigo])) {
        throw new DomainException('O código de aula já existe.');
    }
    verificarDataLivre($bd, $horario, $data);

    $consulta = $bd->prepare(
        "INSERT INTO dbo.aulas (codigo_aula, codigo_horario, data_aula, estado) VALUES (?, ?, ?, 'PREVISTA')"
    );
    $consulta->execute([$codigo, $horario, $data]);
}

function reagendarAula(PDO $bd, string $codigo, string $data, string $motivo, int $admin): void
{
    validarMotivoAdministrativo($motivo);
    $consulta = $bd->prepare(
        'SELECT a.estado, a.data_aula, h.codigo_horario, h.hora_inicio, h.dia_semana,
                h.data_inicio, h.data_fim, SYSUTCDATETIME() AS agora_utc
         FROM dbo.aulas AS a WITH (UPDLOCK, HOLDLOCK)
         JOIN dbo.horarios AS h WITH (HOLDLOCK) ON h.codigo_horario = a.codigo_horario
         WHERE a.codigo_aula = ?'
    );
    $consulta->execute([$codigo]);
    $aula = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$aula || $aula['estado'] !== 'PREVISTA') {
        throw new DomainException('Só podes alterar a data de uma aula prevista.');
    }
    $agora = new DateTimeImmutable($aula['agora_utc'], new DateTimeZone('UTC'));
    if (inicioAula($aula['data_aula'], $aula['hora_inicio']) <= $agora) {
        throw new DomainException('A data de uma aula já iniciada não pode ser alterada.');
    }
    if (existe($bd, 'SELECT TOP (1) 1 FROM dbo.presencas WITH (HOLDLOCK) WHERE codigo_aula = ?', [$codigo])) {
        throw new DomainException('A aula já tem uma presença associada.');
    }

    validarDataNoHorario($aula, $data);
    if ($data === $aula['data_aula']) {
        throw new DomainException('Escolhe uma data diferente da atual.');
    }
    if (inicioAula($data, $aula['hora_inicio']) <= $agora) {
        throw new DomainException('A nova data tem de corresponder a uma aula futura.');
    }
    verificarDataLivre($bd, $aula['codigo_horario'], $data);

    $consulta = $bd->prepare('UPDATE dbo.aulas SET data_aula = ? WHERE codigo_aula = ?');
    $consulta->execute([$data, $codigo]);
    $consulta = $bd->prepare(
        "INSERT INTO dbo.historico_aulas
             (codigo_aula, estado_anterior, estado_novo, data_anterior, data_nova, motivo, id_administrador)
         VALUES (?, 'PREVISTA', 'PREVISTA', ?, ?, ?, ?)"
    );
    $consulta->execute([$codigo, $aula['data_aula'], $data, $motivo, $admin]);
}

function aulaTerminou(array $aula): bool
{
    $fim = new DateTimeImmutable($aula['data_aula'] . ' ' . $aula['hora_fim'], new DateTimeZone('Europe/Lisbon'));
    $agora = new DateTimeImmutable($aula['agora_utc'], new DateTimeZone('UTC'));
    return $agora >= $fim;
}

function alterarEstadoAula(PDO $bd, string $codigo, string $acao, string $motivo, int $admin): void
{
    $novoEstado = match ($acao) {
        'realizar' => 'REALIZADA',
        'cancelar' => 'CANCELADA',
        default => throw new DomainException('Ação de aula inválida.'),
    };
    if ($novoEstado === 'CANCELADA') {
        validarMotivoAdministrativo($motivo);
    }

    $consulta = $bd->prepare(
        'SELECT a.estado, a.data_aula, h.hora_fim, SYSUTCDATETIME() AS agora_utc
         FROM dbo.aulas AS a WITH (UPDLOCK, HOLDLOCK)
         JOIN dbo.horarios AS h WITH (HOLDLOCK) ON h.codigo_horario = a.codigo_horario
         WHERE a.codigo_aula = ?'
    );
    $consulta->execute([$codigo]);
    $aula = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$aula || $aula['estado'] !== 'PREVISTA') {
        throw new DomainException('Apenas uma aula prevista pode mudar de estado.');
    }
    if ($novoEstado === 'REALIZADA' && !aulaTerminou($aula)) {
        throw new DomainException('A aula só pode ser marcada como realizada depois da hora de fim.');
    }

    $consulta = $bd->prepare("UPDATE dbo.aulas SET estado = ? WHERE codigo_aula = ? AND estado = 'PREVISTA'");
    $consulta->execute([$novoEstado, $codigo]);
    if ($consulta->rowCount() !== 1) {
        throw new DomainException('O estado da aula mudou. Atualiza a página.');
    }

    $consulta = $bd->prepare(
        "INSERT INTO dbo.historico_aulas (codigo_aula, estado_anterior, estado_novo, motivo, id_administrador)
         VALUES (?, 'PREVISTA', ?, ?, ?)"
    );
    $consulta->execute([$codigo, $novoEstado, $novoEstado === 'CANCELADA' ? $motivo : null, $admin]);
}
