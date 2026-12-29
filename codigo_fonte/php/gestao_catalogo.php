<?php

require_once __DIR__ . '/validacao_administracao.php';

// Os identificadores de SQL vêm exclusivamente desta lista.
const FICHAS_CATALOGO = [
    'turmas' => [
        'titulo' => 'Gerir turmas', 'ficha' => 'turma', 'codigo' => 'codigo_turma',
        'campos' => ['curso' => 'Curso', 'ano' => 'Ano'],
        'referencia' => 'atribuicoes', 'bloqueio' => 'A turma tem atribuições associadas e não pode ser eliminada.',
    ],
    'disciplinas' => [
        'titulo' => 'Gerir disciplinas', 'ficha' => 'disciplina', 'codigo' => 'codigo_disciplina',
        'campos' => ['nome' => 'Nome', 'ano' => 'Ano', 'semestre' => 'Semestre'],
        'referencia' => 'atribuicoes', 'bloqueio' => 'A disciplina tem atribuições associadas.',
    ],
    'salas' => [
        'titulo' => 'Gerir salas', 'ficha' => 'sala', 'codigo' => 'codigo_sala',
        'campos' => ['edificio' => 'Edifício', 'capacidade' => 'Capacidade'],
        'referencia' => 'horarios', 'bloqueio' => 'A sala tem horários associados.',
    ],
];

function validarFichaCatalogo(string $tipo, string $codigo, array $dados): void
{
    if (!preg_match(PADRAO_CODIGO, $codigo)) {
        throw new DomainException('Indica um código válido, com até 20 caracteres.');
    }

    $campos = FICHAS_CATALOGO[$tipo]['campos'];
    $campoTexto = array_key_first($campos);
    $texto = $dados[$campoTexto];
    $rotulo = lcfirst($campos[$campoTexto]);
    if (!textoFichaValido($texto)) {
        throw new DomainException("O campo {$rotulo} deve ter entre 2 e 120 caracteres.");
    }

    if ($tipo === 'turmas') {
        if (!in_array($dados['ano'], ['1', '2', '3'], true)) {
            throw new DomainException('Seleciona o 1.º, 2.º ou 3.º ano.');
        }
    } elseif ($tipo === 'disciplinas') {
        if (!in_array($dados['ano'], ['1', '2', '3'], true) || !in_array($dados['semestre'], ['1', '2'], true)) {
            throw new DomainException('Seleciona um ano de 1 a 3 e um semestre de 1 a 2.');
        }
    } else {
        $capacidade = ltrim($dados['capacidade'], '0');
        if (!ctype_digit($dados['capacidade']) || $capacidade === '' || strlen($capacidade) > 10
            || (strlen($capacidade) === 10 && strcmp($capacidade, '2147483647') > 0)) {
            throw new DomainException('A capacidade deve ser um número inteiro entre 1 e 2147483647.');
        }
    }
}

function guardarFichaCatalogo(PDO $bd, string $tipo, string $codigo, array $dados, bool $editar): void
{
    $ficha = FICHAS_CATALOGO[$tipo];
    validarFichaCatalogo($tipo, $codigo, $dados);
    $existe = bloquearFichaCatalogo($bd, $tipo, $codigo);
    if ($editar && !$existe) {
        throw new DomainException('Ficha não encontrada.');
    }
    if (!$editar && $existe) {
        throw new DomainException('Já existe uma ficha com este código.');
    }
    if ($editar && isset($ficha['campos']['ano'])) {
        $outraTabela = $tipo === 'turmas' ? 'disciplinas' : 'turmas';
        $outraChave = FICHAS_CATALOGO[$outraTabela]['codigo'];
        $chave = $ficha['codigo'];
        $consulta = $bd->prepare(
            "SELECT f.ano FROM dbo.atribuicoes AS a WITH (HOLDLOCK)
             JOIN dbo.$outraTabela AS f WITH (HOLDLOCK) ON f.$outraChave = a.$outraChave
             WHERE a.$chave = ?"
        );
        $consulta->execute([$codigo]);
        foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) as $ano) {
            if ((int) $ano !== (int) $dados['ano']) {
                throw new DomainException("O novo ano tem de coincidir com o ano das $outraTabela já atribuídas.");
            }
        }
    }

    $colunas = array_keys($ficha['campos']);
    if ($tipo === 'salas') {
        $dados['capacidade'] = ltrim($dados['capacidade'], '0');
    }
    $valores = array_map(fn (string $campo) => $dados[$campo], $colunas);
    $chave = $ficha['codigo'];
    if ($editar) {
        $campos = implode(', ', array_map(fn (string $campo) => "$campo = ?", $colunas));
        $sql = "UPDATE dbo.$tipo SET $campos WHERE $chave = ?";
    } else {
        $campos = implode(', ', $colunas);
        $parametros = implode(', ', array_fill(0, count($colunas) + 1, '?'));
        $sql = "INSERT INTO dbo.$tipo ($campos, $chave) VALUES ($parametros)";
    }
    $valores[] = $codigo;
    $bd->prepare($sql)->execute($valores);
}

function eliminarFichaCatalogo(PDO $bd, string $tipo, string $codigo): void
{
    $ficha = FICHAS_CATALOGO[$tipo];
    if (!bloquearFichaCatalogo($bd, $tipo, $codigo)) {
        throw new DomainException('Ficha não encontrada.');
    }
    $chave = $ficha['codigo'];
    $referencia = $ficha['referencia'];
    if (existe($bd, "SELECT TOP (1) 1 FROM dbo.$referencia WITH (HOLDLOCK) WHERE $chave = ?", [$codigo])) {
        throw new DomainException($ficha['bloqueio']);
    }
    $bd->prepare("DELETE FROM dbo.$tipo WHERE $chave = ?")->execute([$codigo]);
}

function bloquearFichaCatalogo(PDO $bd, string $tipo, string $codigo): bool
{
    $chave = FICHAS_CATALOGO[$tipo]['codigo'];
    return existe($bd, "SELECT 1 FROM dbo.$tipo WITH (UPDLOCK, HOLDLOCK) WHERE $chave = ?", [$codigo]);
}
