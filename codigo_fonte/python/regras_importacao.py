import re
from datetime import date, time


CABECALHOS = {
    "docentes": ("numero_mecanografico", "nome", "email", "ativo"),
    "disciplinas": ("codigo_disciplina", "nome", "ano", "semestre"),
    "turmas": ("codigo_turma", "curso", "ano"),
    "salas": ("codigo_sala", "edificio", "capacidade"),
    "atribuicoes": ("numero_mecanografico", "codigo_disciplina", "codigo_turma"),
    "horarios": (
        "codigo_horario", "numero_mecanografico", "codigo_disciplina",
        "codigo_turma", "codigo_sala", "dia_semana", "hora_inicio",
        "hora_fim", "data_inicio", "data_fim",
    ),
    "aulas": ("codigo_aula", "codigo_horario", "data_aula", "estado"),
}

DEPENDENCIAS = {
    "atribuicoes": ("docentes", "disciplinas", "turmas"),
    "horarios": ("docentes", "disciplinas", "turmas", "salas", "atribuicoes"),
    "aulas": ("horarios",),
}

CODIGO = re.compile(r"[A-Za-z0-9_-]{1,20}")
NUMERO = re.compile(r"[0-9]{6}")
DATA = re.compile(r"[0-9]{4}-[0-9]{2}-[0-9]{2}")
HORA = re.compile(r"[0-9]{2}:[0-9]{2}")


def consulta_tabela(tabela):
    colunas = ", ".join(CABECALHOS[tabela])
    return f"SELECT {colunas} FROM dbo.{tabela}"


def normalizar(tabela, campos):
    dados = dict(zip(CABECALHOS[tabela], (str(valor).strip() for valor in campos)))
    for coluna, valor in dados.items():
        if coluna.startswith("codigo_") and valor.isascii():
            dados[coluna] = valor.upper()
    if "email" in dados:
        dados["email"] = dados["email"].lower()
    return dados


def chaves(tabela, dados):
    if tabela == "docentes":
        return (("numero", dados["numero_mecanografico"]), ("email", dados["email"]))
    if tabela == "atribuicoes":
        return ((dados["codigo_disciplina"], dados["codigo_turma"]),)
    if tabela == "aulas":
        return (
            (dados["codigo_aula"],),
            (dados["codigo_horario"], dados["data_aula"]),
        )
    return ((dados[CABECALHOS[tabela][0]],),)


def identificador(tabela, dados):
    if tabela == "atribuicoes":
        return f'{dados["codigo_disciplina"]}/{dados["codigo_turma"]}'
    return dados[CABECALHOS[tabela][0]]


def validar_docente(dados, _):
    numero, nome, email, ativo = dados.values()
    if not NUMERO.fullmatch(numero):
        return "NUMERO_INVALIDO"
    if not 2 <= len(nome) <= 120:
        return "NOME_INVALIDO"
    local, _, dominio = email.partition("@")
    if (
        len(email) > 254 or email.count("@") != 1 or not local
        or dominio != "ispgaya.pt" or any(caractere.isspace() for caractere in email)
    ):
        return "EMAIL_INVALIDO"
    if ativo not in ("0", "1"):
        return "ATIVO_INVALIDO"


def validar_catalogo(dados, _):
    coluna_codigo, coluna_texto = tuple(dados)[:2]
    if not CODIGO.fullmatch(dados[coluna_codigo]):
        return "CODIGO_INVALIDO"
    if not 2 <= len(dados[coluna_texto]) <= 120:
        return f"{coluna_texto.upper()}_INVALIDO"
    if "ano" in dados and dados["ano"] not in ("1", "2", "3"):
        return "ANO_INVALIDO"
    if "semestre" in dados and dados["semestre"] not in ("1", "2"):
        return "SEMESTRE_INVALIDO"
    if "capacidade" not in dados:
        return None

    capacidade = dados["capacidade"]
    # O tipo INT do SQL Server admite no máximo 2147483647.
    digitos = capacidade.lstrip("0")
    if (
        not capacidade.isascii() or not capacidade.isdigit()
        or not digitos or len(digitos) > 10 or int(digitos) > 2147483647
    ):
        return "CAPACIDADE_INVALIDA"


def validar_atribuicao(dados, referencias):
    numero = dados["numero_mecanografico"]
    if not NUMERO.fullmatch(numero):
        return "NUMERO_INVALIDO"
    if numero not in referencias["docentes"]:
        return "DOCENTE_INEXISTENTE"
    for entidade, coluna, tipo in (
        ("disciplinas", "codigo_disciplina", "DISCIPLINA"),
        ("turmas", "codigo_turma", "TURMA"),
    ):
        codigo = dados[coluna]
        if not CODIGO.fullmatch(codigo):
            return f"CODIGO_{tipo}_INVALIDO"
        if codigo not in referencias[entidade]:
            return f"{tipo}_INEXISTENTE"


def formato_iso_valido(texto, formato, tipo):
    if not formato.fullmatch(texto):
        return False
    try:
        tipo.fromisoformat(texto)
        return True
    except ValueError:
        return False


def validar_horario(dados, referencias):
    if not CODIGO.fullmatch(dados["codigo_horario"]):
        return "CODIGO_INVALIDO"
    erro = validar_atribuicao(dados, referencias)
    if erro:
        return erro
    if tuple(dados[coluna] for coluna in CABECALHOS["atribuicoes"]) not in referencias["atribuicoes"]:
        return "ATRIBUICAO_INEXISTENTE"
    sala = dados["codigo_sala"]
    if not CODIGO.fullmatch(sala):
        return "CODIGO_SALA_INVALIDO"
    if sala not in referencias["salas"]:
        return "SALA_INEXISTENTE"
    if dados["dia_semana"] not in ("1", "2", "3", "4", "5", "6", "7"):
        return "DIA_INVALIDO"
    for coluna in ("hora_inicio", "hora_fim"):
        if not formato_iso_valido(dados[coluna], HORA, time):
            return f"{coluna.upper()}_INVALIDA"
    for coluna in ("data_inicio", "data_fim"):
        if not formato_iso_valido(dados[coluna], DATA, date):
            return f"{coluna.upper()}_INVALIDA"


def validar_aula(dados, referencias):
    codigo, horario, data_aula, estado = dados.values()
    if not CODIGO.fullmatch(codigo):
        return "CODIGO_INVALIDO"
    if not CODIGO.fullmatch(horario):
        return "CODIGO_HORARIO_INVALIDO"
    if horario not in referencias["horarios"]:
        return "HORARIO_INEXISTENTE"
    if not formato_iso_valido(data_aula, DATA, date):
        return "DATA_AULA_INVALIDA"
    # REALIZADA só é atribuída no portal, depois da hora de fim.
    if estado not in ("PREVISTA", "CANCELADA"):
        return "ESTADO_INVALIDO"


VALIDADORES = {
    "docentes": validar_docente,
    "disciplinas": validar_catalogo,
    "turmas": validar_catalogo,
    "salas": validar_catalogo,
    "atribuicoes": validar_atribuicao,
    "horarios": validar_horario,
    "aulas": validar_aula,
}


def dia_no_periodo(dia, inicio, fim):
    inicio = date.fromisoformat(inicio)
    fim = date.fromisoformat(fim)
    dias_ate_ocorrencia = (int(dia) - inicio.isoweekday()) % 7
    return dias_ate_ocorrencia <= (fim - inicio).days


def sobrepoe(horario, outro):
    if horario["dia_semana"] != outro["dia_semana"]:
        return False
    if (
        time.fromisoformat(horario["hora_inicio"]) >= time.fromisoformat(outro["hora_fim"])
        or time.fromisoformat(outro["hora_inicio"]) >= time.fromisoformat(horario["hora_fim"])
    ):
        return False
    inicio = max(horario["data_inicio"], outro["data_inicio"])
    fim = min(horario["data_fim"], outro["data_fim"])
    return dia_no_periodo(horario["dia_semana"], inicio, fim)


def validar_regras_negocio(tabela, dados, referencias, horarios):
    if tabela == "atribuicoes":
        turma = referencias["turmas"][dados["codigo_turma"]]
        disciplina = referencias["disciplinas"][dados["codigo_disciplina"]]
        if turma["ano"] != disciplina["ano"]:
            return "ANO_INCOMPATIVEL"
    elif tabela == "horarios":
        if dados["hora_inicio"] >= dados["hora_fim"]:
            return "INTERVALO_HORAS_INVALIDO"
        if dados["data_inicio"] > dados["data_fim"]:
            return "PERIODO_INVALIDO"
        if not dia_no_periodo(dados["dia_semana"], dados["data_inicio"], dados["data_fim"]):
            return "DIA_FORA_PERIODO"

        simultaneos = [outro for outro in horarios if sobrepoe(dados, outro)]
        for coluna, erro in (
            ("numero_mecanografico", "CONFLITO_DOCENTE"),
            ("codigo_turma", "CONFLITO_TURMA"),
            ("codigo_sala", "CONFLITO_SALA"),
        ):
            if any(dados[coluna] == outro[coluna] for outro in simultaneos):
                return erro
    elif tabela == "aulas":
        horario = referencias["horarios"][dados["codigo_horario"]]
        data_aula = dados["data_aula"]
        if not horario["data_inicio"] <= data_aula <= horario["data_fim"]:
            return "DATA_FORA_PERIODO"
        if date.fromisoformat(data_aula).isoweekday() != int(horario["dia_semana"]):
            return "DIA_INCOMPATIVEL"


def preparar_insercao(tabela, dados):
    if tabela == "salas":
        dados = {**dados, "capacidade": dados["capacidade"].lstrip("0")}
    inteiros = {"ativo", "ano", "semestre", "capacidade", "dia_semana"}
    return tuple(
        int(dados[coluna]) if coluna in inteiros else dados[coluna]
        for coluna in CABECALHOS[tabela]
    )
