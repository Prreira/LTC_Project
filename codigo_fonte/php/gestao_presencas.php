<?php

require_once __DIR__ . '/validacao_administracao.php';

function registarPresencaManual(PDO $bd, string $codigo, string $declarado, string $motivo, int $admin): int
{
    validarMotivoAdministrativo($motivo);
    if (!preg_match(PADRAO_CODIGO, $codigo)) {
        throw new DomainException('Indica um código de aula válido.');
    }
    if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $declarado)) {
        throw new DomainException('Indica uma data e hora de presença válidas.');
    }

    $lisboa = new DateTimeZone('Europe/Lisbon');
    $utc = new DateTimeZone('UTC');
    $presenca = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $declarado, $lisboa);
    if ($presenca === false || $presenca->format('Y-m-d\TH:i') !== $declarado
        || substr($declarado, 0, 4) === '0000') {
        throw new DomainException('Indica uma data e hora de presença válidas.');
    }

    $consulta = $bd->prepare(
        'SELECT a.estado, a.data_aula, h.hora_inicio, h.hora_fim, h.numero_mecanografico,
                SYSUTCDATETIME() AS agora_utc
         FROM dbo.aulas AS a WITH (HOLDLOCK)
         JOIN dbo.horarios AS h WITH (HOLDLOCK) ON h.codigo_horario = a.codigo_horario
         WHERE a.codigo_aula = ?'
    );
    $consulta->execute([$codigo]);
    $aula = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$aula || $aula['estado'] === 'CANCELADA') {
        throw new DomainException('A aula não existe ou está cancelada.');
    }

    $inicio = new DateTimeImmutable($aula['data_aula'] . ' ' . $aula['hora_inicio'], $lisboa);
    $agora = new DateTimeImmutable($aula['agora_utc'], $utc);
    if ($inicio > $agora) {
        throw new DomainException('Só podes registar uma presença depois de a aula começar.');
    }
    if ($presenca > $agora) {
        throw new DomainException('O instante declarado não pode ser futuro.');
    }
    // A mesma janela do posto Java: [início - 15 minutos, fim).
    $fim = new DateTimeImmutable($aula['data_aula'] . ' ' . $aula['hora_fim'], $lisboa);
    if ($presenca < $inicio->modify('-15 minutes') || $presenca >= $fim) {
        throw new DomainException('O instante declarado tem de estar entre 15 minutos antes do início e o fim da aula.');
    }

    $numero = $aula['numero_mecanografico'];
    if (existe($bd,
        'SELECT 1 FROM dbo.presencas WITH (UPDLOCK, HOLDLOCK)
         WHERE numero_mecanografico = ? AND codigo_aula = ?',
        [$numero, $codigo])) {
        throw new DomainException('Já existe uma presença para esta aula. Consulta o registo existente.');
    }

    $consulta = $bd->prepare(
        "INSERT INTO dbo.presencas
             (numero_mecanografico, codigo_aula, instante_presenca_utc, estado, origem, motivo, id_administrador)
         OUTPUT INSERTED.id_presenca
         VALUES (?, ?, ?, 'REGISTADA', 'ADMINISTRACAO', ?, ?)"
    );
    $consulta->execute([$numero, $codigo, $presenca->setTimezone($utc)->format('Y-m-d H:i:s'), $motivo, $admin]);
    $id = (int) $consulta->fetchColumn();
    $consulta->closeCursor();
    guardarHistoricoPresenca($bd, $id, null, 'REGISTADA', $motivo, $admin);
    return $id;
}

function alterarEstadoPresenca(PDO $bd, int $id, string $acao, string $motivo, int $admin): void
{
    validarMotivoAdministrativo($motivo);
    [$anterior, $novo] = match ($acao) {
        'anular' => ['REGISTADA', 'ANULADA'],
        'repor' => ['ANULADA', 'REGISTADA'],
        default => throw new DomainException('Ação de presença inválida.'),
    };

    $consulta = $bd->prepare('UPDATE dbo.presencas SET estado = ?, motivo = ? WHERE id_presenca = ? AND estado = ?');
    $consulta->execute([$novo, $motivo, $id, $anterior]);
    if ($consulta->rowCount() !== 1) {
        throw new DomainException('A presença não existe ou o seu estado já mudou. Atualiza a página.');
    }
    guardarHistoricoPresenca($bd, $id, $anterior, $novo, $motivo, $admin);
}

function guardarHistoricoPresenca(
    PDO $bd, int $id, ?string $anterior, string $novo, string $motivo, int $admin
): void {
    $consulta = $bd->prepare(
        'INSERT INTO dbo.historico_presencas
             (id_presenca, estado_anterior, estado_novo, motivo, id_administrador)
         VALUES (?, ?, ?, ?, ?)'
    );
    $consulta->execute([$id, $anterior, $novo, $motivo, $admin]);
}

function obterIndicadoresDocentes(PDO $bd): array
{
    $consulta = $bd->query(
        'SELECT d.numero_mecanografico, d.nome,
                a.estado AS estado_aula, p.estado AS estado_presenca
         FROM dbo.docentes AS d
         LEFT JOIN dbo.horarios AS h ON h.numero_mecanografico = d.numero_mecanografico
         LEFT JOIN dbo.aulas AS a ON a.codigo_horario = h.codigo_horario
         LEFT JOIN dbo.presencas AS p ON p.codigo_aula = a.codigo_aula
             AND p.numero_mecanografico = d.numero_mecanografico'
    );
    return calcularIndicadores($consulta->fetchAll(PDO::FETCH_ASSOC));
}

function calcularIndicadores(array $linhas): array
{
    $indicadores = [];
    foreach ($linhas as $linha) {
        $numero = $linha['numero_mecanografico'];
        $indicadores[$numero] ??= [
            'numero_mecanografico' => $numero,
            'nome' => $linha['nome'],
            'realizadas' => 0,
            'presencas' => 0,
        ];
        if ($linha['estado_aula'] === 'REALIZADA') {
            $indicadores[$numero]['realizadas']++;
            if ($linha['estado_presenca'] === 'REGISTADA') {
                $indicadores[$numero]['presencas']++;
            }
        }
    }

    foreach ($indicadores as $numero => $docente) {
        $indicadores[$numero]['faltas'] = $docente['realizadas'] - $docente['presencas'];
        $indicadores[$numero]['percentagem'] = $docente['realizadas'] === 0
            ? null
            : 100 * $docente['presencas'] / $docente['realizadas'];
    }

    return $indicadores;
}
