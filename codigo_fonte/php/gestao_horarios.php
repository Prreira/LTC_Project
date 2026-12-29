<?php

require_once __DIR__ . '/validacao_administracao.php';

function diaNoPeriodo(int $dia, string $inicio, string $fim): bool
{
    if ($inicio > $fim) {
        return false;
    }
    $utc = new DateTimeZone('UTC');
    $primeiraData = new DateTimeImmutable($inicio, $utc);
    $ultimaData = new DateTimeImmutable($fim, $utc);
    $diasAteOcorrencia = ($dia - (int) $primeiraData->format('N') + 7) % 7;
    return $diasAteOcorrencia <= $primeiraData->diff($ultimaData)->days;
}

function validarConflitosHorario(string $numero, string $turma, string $sala, array $dados, iterable $horarios): void
{
    $inicio = strlen($dados['hora_inicio']) === 5 ? $dados['hora_inicio'] . ':00' : substr($dados['hora_inicio'], 0, 8);
    $fim = strlen($dados['hora_fim']) === 5 ? $dados['hora_fim'] . ':00' : substr($dados['hora_fim'], 0, 8);
    $conflitoTurma = false;
    $conflitoSala = false;
    foreach ($horarios as $outro) {
        if ($inicio >= substr($outro['hora_fim'], 0, 8) || $fim <= substr($outro['hora_inicio'], 0, 8)
            || !diaNoPeriodo((int) $dados['dia_semana'],
                max($dados['data_inicio'], $outro['data_inicio']),
                min($dados['data_fim'], $outro['data_fim']))) {
            continue;
        }
        if ($numero === $outro['numero_mecanografico']) {
            throw new DomainException('Conflito de docente com o horário ' . $outro['codigo_horario'] . '.');
        }
        if ($turma === $outro['codigo_turma']) {
            $conflitoTurma = $outro['codigo_horario'];
        }
        if ($sala === $outro['codigo_sala']) {
            $conflitoSala = $outro['codigo_horario'];
        }
    }
    if ($conflitoTurma !== false) {
        throw new DomainException('Conflito de turma com o horário ' . $conflitoTurma . '.');
    }
    if ($conflitoSala !== false) {
        throw new DomainException('Conflito de sala com o horário ' . $conflitoSala . '.');
    }
}

function eliminarHorario(PDO $bd, string $codigo): void
{
    garantirHorarioSemAulas($bd, $codigo);
    $consulta = $bd->prepare('DELETE FROM dbo.horarios WHERE codigo_horario = ?');
    $consulta->execute([$codigo]);
}

function garantirHorarioSemAulas(PDO $bd, string $codigo): void
{
    if (!existe($bd, 'SELECT 1 FROM dbo.horarios WITH (UPDLOCK, HOLDLOCK) WHERE codigo_horario = ?', [$codigo])) {
        throw new DomainException('Horário não encontrado.');
    }

    if (existe($bd, 'SELECT TOP (1) 1 FROM dbo.aulas WITH (HOLDLOCK) WHERE codigo_horario = ?', [$codigo])) {
        throw new DomainException('O horário já tem aulas associadas. Cria outro horário para o novo planeamento.');
    }
}

function guardarHorario(PDO $bd, array $dados, bool $editar): void
{
    $codigo = $dados['codigo_horario'];
    if ($editar) {
        garantirHorarioSemAulas($bd, $codigo);
    }
    if (!preg_match(PADRAO_CODIGO, $codigo)) {
        throw new DomainException('Indica um código de horário válido.');
    }
    if (!preg_match(PADRAO_ATRIBUICAO, $dados['atribuicao'], $partes)) {
        throw new DomainException('Seleciona uma atribuição existente.');
    }
    if (!isset(DIAS_HORARIO[$dados['dia_semana']])) {
        throw new DomainException('Seleciona um dia da semana.');
    }
    $padraoHora = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/';
    if (!preg_match($padraoHora, $dados['hora_inicio']) || !preg_match($padraoHora, $dados['hora_fim'])
        || $dados['hora_inicio'] >= $dados['hora_fim']) {
        throw new DomainException('Indica horas válidas, com o início anterior ao fim no mesmo dia.');
    }
    $inicio = $dados['data_inicio'];
    $fim = $dados['data_fim'];
    if (!dataCivilValida($inicio) || !dataCivilValida($fim) || $inicio > $fim) {
        throw new DomainException('Indica um período de vigência válido.');
    }
    if (!diaNoPeriodo((int) $dados['dia_semana'], $inicio, $fim)) {
        throw new DomainException('O período tem de incluir pelo menos uma ocorrência do dia escolhido.');
    }

    $consulta = $bd->prepare(
        'SELECT numero_mecanografico, codigo_disciplina, codigo_turma
         FROM dbo.atribuicoes WITH (HOLDLOCK) WHERE codigo_disciplina = ? AND codigo_turma = ?'
    );
    $consulta->execute([$partes[1], $partes[2]]);
    $atribuicao = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$atribuicao) {
        throw new DomainException('Seleciona uma atribuição existente.');
    }
    $consulta = $bd->prepare('SELECT codigo_sala FROM dbo.salas WITH (HOLDLOCK) WHERE codigo_sala = ?');
    $consulta->execute([$dados['codigo_sala']]);
    $sala = $consulta->fetchColumn();
    $consulta->closeCursor();
    if ($sala === false) {
        throw new DomainException('Seleciona uma sala existente.');
    }

    if (!$editar) {
        if (existe($bd, 'SELECT 1 FROM dbo.horarios WITH (UPDLOCK, HOLDLOCK) WHERE codigo_horario = ?', [$codigo])) {
            throw new DomainException('O código de horário já existe.');
        }
    }

    $numero = $atribuicao['numero_mecanografico'];
    $turma = $atribuicao['codigo_turma'];
    verificarConflitosHorario($bd, $numero, $turma, $sala, $dados);

    $sql = $editar
        ? 'UPDATE dbo.horarios SET numero_mecanografico = ?, codigo_disciplina = ?, codigo_turma = ?,
               codigo_sala = ?, dia_semana = ?, hora_inicio = ?, hora_fim = ?, data_inicio = ?, data_fim = ?
           WHERE codigo_horario = ?'
        : 'INSERT INTO dbo.horarios
               (numero_mecanografico, codigo_disciplina, codigo_turma, codigo_sala,
                dia_semana, hora_inicio, hora_fim, data_inicio, data_fim, codigo_horario)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $consulta = $bd->prepare($sql);
    $consulta->execute([
        $numero, $atribuicao['codigo_disciplina'], $turma, $sala, $dados['dia_semana'],
        $dados['hora_inicio'], $dados['hora_fim'], $inicio, $fim, $codigo,
    ]);
}

function verificarConflitosHorario(PDO $bd, string $numero, string $turma, string $sala, array $dados): void
{
    $consulta = $bd->prepare(
        'SELECT codigo_horario, numero_mecanografico, codigo_turma, codigo_sala,
                hora_inicio, hora_fim, data_inicio, data_fim
         FROM dbo.horarios WITH (UPDLOCK, HOLDLOCK) WHERE dia_semana = ? AND codigo_horario <> ?'
    );
    $consulta->execute([$dados['dia_semana'], $dados['codigo_horario']]);
    $horarios = $consulta->fetchAll(PDO::FETCH_ASSOC);
    validarConflitosHorario($numero, $turma, $sala, $dados, $horarios);
}
