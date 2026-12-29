<?php

require_once __DIR__ . '/gestao_horarios.php';

function validarAtribuicao(PDO $bd, string $docente, string $disciplina, string $turma): void
{
    if (!preg_match(PADRAO_NUMERO, $docente)) {
        throw new DomainException('Seleciona um docente válido.');
    }
    if (!existe($bd, 'SELECT 1 FROM dbo.docentes WITH (HOLDLOCK) WHERE numero_mecanografico = ?', [$docente])) {
        throw new DomainException('Seleciona um docente existente.');
    }

    $consulta = $bd->prepare(
        'SELECT d.ano AS ano_disciplina, t.ano AS ano_turma
         FROM dbo.disciplinas AS d WITH (HOLDLOCK)
         CROSS JOIN dbo.turmas AS t WITH (HOLDLOCK)
         WHERE d.codigo_disciplina = ? AND t.codigo_turma = ?'
    );
    $consulta->execute([$disciplina, $turma]);
    $anos = $consulta->fetch(PDO::FETCH_ASSOC);
    $consulta->closeCursor();
    if (!$anos) {
        throw new DomainException('Seleciona uma disciplina e uma turma existentes.');
    }
    if ((int) $anos['ano_disciplina'] !== (int) $anos['ano_turma']) {
        throw new DomainException('A disciplina e a turma têm de pertencer ao mesmo ano.');
    }
}

function obterDocenteAtribuido(PDO $bd, string $disciplina, string $turma): string|false
{
    $consulta = $bd->prepare(
        'SELECT numero_mecanografico FROM dbo.atribuicoes WITH (UPDLOCK, HOLDLOCK)
         WHERE codigo_disciplina = ? AND codigo_turma = ?'
    );
    $consulta->execute([$disciplina, $turma]);
    $docente = $consulta->fetchColumn();
    $consulta->closeCursor();
    return $docente;
}

function obterHorariosSemAulas(PDO $bd, string $disciplina, string $turma): array
{
    if (obterDocenteAtribuido($bd, $disciplina, $turma) === false) {
        throw new DomainException('Atribuição não encontrada.');
    }
    $consulta = $bd->prepare(
        'SELECT codigo_horario, codigo_sala, dia_semana, hora_inicio, hora_fim, data_inicio, data_fim
         FROM dbo.horarios WITH (UPDLOCK, HOLDLOCK) WHERE codigo_disciplina = ? AND codigo_turma = ?'
    );
    $consulta->execute([$disciplina, $turma]);
    $horarios = $consulta->fetchAll(PDO::FETCH_ASSOC);
    if (existe($bd,
        'SELECT TOP (1) 1 FROM dbo.horarios AS h
         JOIN dbo.aulas AS a WITH (HOLDLOCK) ON a.codigo_horario = h.codigo_horario
         WHERE h.codigo_disciplina = ? AND h.codigo_turma = ?',
        [$disciplina, $turma])) {
        throw new DomainException('Esta atribuição já tem aulas associadas.');
    }
    return $horarios;
}

function criarAtribuicao(PDO $bd, string $docente, string $disciplina, string $turma): void
{
    validarAtribuicao($bd, $docente, $disciplina, $turma);
    if (obterDocenteAtribuido($bd, $disciplina, $turma) !== false) {
        throw new DomainException('Já existe um docente atribuído a esta disciplina e turma.');
    }
    $consulta = $bd->prepare(
        'INSERT INTO dbo.atribuicoes (numero_mecanografico, codigo_disciplina, codigo_turma) VALUES (?, ?, ?)'
    );
    $consulta->execute([$docente, $disciplina, $turma]);
}

function atualizarDocenteAtribuido(PDO $bd, string $disciplina, string $turma, string $docente): void
{
    $horarios = obterHorariosSemAulas($bd, $disciplina, $turma);
    validarAtribuicao($bd, $docente, $disciplina, $turma);
    if (obterDocenteAtribuido($bd, $disciplina, $turma) === $docente) {
        return;
    }

    // A chave estrangeira inclui o docente. Os horários sem aulas são
    // reaplicados com os mesmos códigos e datas na mesma transação.
    $consulta = $bd->prepare('DELETE FROM dbo.horarios WHERE codigo_disciplina = ? AND codigo_turma = ?');
    $consulta->execute([$disciplina, $turma]);
    $consulta = $bd->prepare(
        'UPDATE dbo.atribuicoes SET numero_mecanografico = ? WHERE codigo_disciplina = ? AND codigo_turma = ?'
    );
    $consulta->execute([$docente, $disciplina, $turma]);
    $inserir = $bd->prepare(
        'INSERT INTO dbo.horarios
             (codigo_horario, numero_mecanografico, codigo_disciplina, codigo_turma,
              codigo_sala, dia_semana, hora_inicio, hora_fim, data_inicio, data_fim)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($horarios as $horario) {
        verificarConflitosHorario($bd, $docente, $turma, $horario['codigo_sala'], $horario);
        $inserir->execute([
            $horario['codigo_horario'], $docente, $disciplina, $turma, $horario['codigo_sala'],
            $horario['dia_semana'], $horario['hora_inicio'], $horario['hora_fim'],
            $horario['data_inicio'], $horario['data_fim'],
        ]);
    }
}

function eliminarAtribuicao(PDO $bd, string $disciplina, string $turma): void
{
    obterHorariosSemAulas($bd, $disciplina, $turma);
    $consulta = $bd->prepare('DELETE FROM dbo.horarios WHERE codigo_disciplina = ? AND codigo_turma = ?');
    $consulta->execute([$disciplina, $turma]);
    $consulta = $bd->prepare('DELETE FROM dbo.atribuicoes WHERE codigo_disciplina = ? AND codigo_turma = ?');
    $consulta->execute([$disciplina, $turma]);
}
