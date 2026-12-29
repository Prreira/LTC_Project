import csv
import os
import re

_CAMPO_CSV = r'(?:"(?:[^"\r\n]|"")*"|[^";\r\n]*)'
_LINHA_CSV = re.compile(rf'{_CAMPO_CSV}(?:;{_CAMPO_CSV})*')


def _ler_linha_csv(texto, numero):
    linha = texto.removesuffix("\n").removesuffix("\r")
    if not _LINHA_CSV.fullmatch(linha):
        raise ValueError(f"sintaxe CSV inválida ou quebra de linha num campo na linha {numero}.")
    return next(csv.reader([linha], delimiter=";", strict=True))


def ligar_bd():
    import pyodbc

    servidor = os.getenv("LTC_DB_HOST") or "localhost"
    porta = os.getenv("LTC_DB_PORT") or "1433"
    base = os.getenv("LTC_DB_NAME") or "LTC_Presencas"
    if (
        not re.fullmatch(r"[A-Za-z0-9._-]+", servidor)
        or not re.fullmatch(r"[0-9]{1,5}", porta) or not 1 <= int(porta) <= 65535
        or not re.fullmatch(r"[A-Za-z0-9_]{1,128}", base)
    ):
        raise SystemExit("Configuração SQL inválida. Verifica LTC_DB_HOST, LTC_DB_PORT e LTC_DB_NAME.")
    return pyodbc.connect(
        "DRIVER={ODBC Driver 18 for SQL Server};"
        f"SERVER=tcp:{servidor},{porta};"
        f"DATABASE={base};"
        "Trusted_Connection=yes;"
        "Encrypt=yes;"
        "TrustServerCertificate=yes;",
        timeout=5,
    )


def ler_csv(caminho, cabecalho_esperado):
    """Os ficheiros de importação exigem um registo por linha física."""
    with open(caminho, encoding="utf-8-sig", newline="") as ficheiro:
        linhas = (_ler_linha_csv(texto, n) for n, texto in enumerate(ficheiro, 1))
        if tuple(next(linhas, ())) != tuple(cabecalho_esperado):
            raise ValueError("cabeçalho incorreto ou ficheiro vazio.")
        for numero, campos in enumerate(linhas, 2):
            if not campos:
                continue
            if len(campos) != len(cabecalho_esperado):
                raise ValueError(f"número de campos incorreto na linha {numero}.")
            yield numero, campos


def guardar_csv(caminho, cabecalho, linhas):
    with open(caminho, "x", encoding="utf-8-sig", newline="") as ficheiro:
        escritor = csv.writer(ficheiro, delimiter=";")
        escritor.writerow(cabecalho)
        escritor.writerows(linhas)


def validar_destino_ocorrencias(caminho):
    if os.path.exists(caminho):
        raise SystemExit("O ficheiro de ocorrências já existe. Escolhe outro nome. Nada foi gravado.")
    if not os.path.isdir(os.path.dirname(caminho) or "."):
        raise SystemExit("A pasta do ficheiro de ocorrências não existe. Nada foi gravado.")


def guardar_ocorrencias(caminho, ocorrencias):
    try:
        guardar_csv(caminho, ["linha_origem", "identificador", "estado", "codigo"], ocorrencias)
    except OSError as erro:
        raise SystemExit(f"Operação concluída, mas não foi possível guardar as ocorrências: {erro}") from None
