import argparse
import csv
import json
import sys
from collections import Counter

import pyodbc

from apoio_importar import guardar_ocorrencias, ler_csv, ligar_bd, validar_destino_ocorrencias
from regras_importacao import (
    CABECALHOS,
    DEPENDENCIAS,
    VALIDADORES,
    chaves,
    consulta_tabela,
    identificador,
    normalizar,
    preparar_insercao,
    validar_regras_negocio,
)


def ler_tabela(cursor, tabela):
    cursor.execute(consulta_tabela(tabela))
    return [normalizar(tabela, campos) for campos in cursor]


def ler_referencias(cursor, tabela):
    referencias = {}
    for dependencia in DEPENDENCIAS.get(tabela, ()):
        registos = ler_tabela(cursor, dependencia)
        if dependencia == "atribuicoes":
            referencias[dependencia] = {tuple(dados.values()) for dados in registos}
        else:
            coluna = CABECALHOS[dependencia][0]
            referencias[dependencia] = {dados[coluna]: dados for dados in registos}
    return referencias


def classificar_registos(tabela, registos, existentes, referencias, estado_aceite):
    chaves_bd = {chave for dados in existentes for chave in chaves(tabela, dados)}
    vistas = set()
    resultados = []
    candidatos = []
    horarios = list(existentes) if tabela == "horarios" else []

    for linha, dados in registos:
        codigo = identificador(tabela, dados)
        erro = VALIDADORES[tabela](dados, referencias)
        if erro:
            resultados.append((linha, codigo, "INVALIDO", erro))
            continue

        # A primeira linha válida reserva as chaves mesmo que seja rejeitada depois.
        chaves_linha = chaves(tabela, dados)
        repetido = not vistas.isdisjoint(chaves_linha)
        vistas.update(chaves_linha)
        if repetido:
            resultados.append((linha, codigo, "DUPLICADO_FICHEIRO", "CHAVE_REPETIDA"))
            continue
        if not chaves_bd.isdisjoint(chaves_linha):
            resultados.append((linha, codigo, "DUPLICADO_BD", "CHAVE_EXISTENTE"))
            continue

        erro = validar_regras_negocio(tabela, dados, referencias, horarios)
        if erro:
            resultados.append((linha, codigo, "INVALIDO", erro))
            continue

        resultados.append((linha, codigo, estado_aceite, "OK"))
        candidatos.append(dados)
        if tabela == "horarios":
            horarios.append(dados)

    return resultados, candidatos


def main():
    # Num ficheiro, o Windows pode não ter todos os caracteres dos nomes.
    sys.stdout.reconfigure(errors="replace")
    parser = argparse.ArgumentParser(description="Validar e importar ficheiros CSV")
    comandos = parser.add_subparsers(dest="acao", required=True)
    visualizar = comandos.add_parser("previsualizar", help="Validar sem gravar")
    gravar = comandos.add_parser("importar", help="Validar e inserir novos registos")
    for comando in (visualizar, gravar):
        comando.add_argument("tabela", choices=CABECALHOS)
        comando.add_argument("ficheiro", help="Caminho para o CSV")
        comando.add_argument("--ocorrencias", help="Caminho para guardar o CSV de ocorrências")
    gravar.add_argument("--confirmar", action="store_true", help="Confirmar a importação")

    args = parser.parse_args()
    importar = args.acao == "importar"
    if importar and not args.confirmar:
        gravar.error("Para gravar na base, usa --confirmar.")
    if args.ocorrencias:
        validar_destino_ocorrencias(args.ocorrencias)

    tabela = args.tabela
    try:
        registos = [
            (linha, normalizar(tabela, campos))
            for linha, campos in ler_csv(args.ficheiro, CABECALHOS[tabela])
        ]
    except UnicodeDecodeError:
        raise SystemExit("Erro: o ficheiro não está em UTF-8.") from None
    except csv.Error as erro:
        raise SystemExit(f"Erro na sintaxe do CSV: {erro}") from None
    except (ValueError, OSError) as erro:
        raise SystemExit(f"Erro: {erro}") from None

    try:
        ligacao = ligar_bd()
    except pyodbc.Error as erro:
        raise SystemExit(f"Erro ao ligar ao SQL Server: {erro}") from None

    try:
        cursor = ligacao.cursor()
        if importar:
            cursor.execute("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE")
        existentes = ler_tabela(cursor, tabela)
        referencias = ler_referencias(cursor, tabela)
        estado_aceite = "INSERIDO" if importar else "CANDIDATO"
        ocorrencias, candidatos = classificar_registos(
            tabela, registos, existentes, referencias, estado_aceite
        )
        if importar:
            colunas = ", ".join(CABECALHOS[tabela])
            parametros = ", ".join("?" for _ in CABECALHOS[tabela])
            sql = f"INSERT INTO dbo.{tabela} ({colunas}) VALUES ({parametros})"
            for dados in candidatos:
                cursor.execute(sql, preparar_insercao(tabela, dados))
            ligacao.commit()
    except pyodbc.Error as erro:
        if importar:
            ligacao.rollback()
            raise SystemExit(f"Importação revertida. Erro do SQL Server: {erro}") from None
        raise SystemExit(f"Erro ao pré-visualizar o ficheiro: {erro}") from None
    finally:
        ligacao.close()

    for (_, dados), (linha, codigo, estado, motivo) in zip(registos, ocorrencias, strict=True):
        print(f"Linha {linha}: {codigo} — {estado} — {motivo}")
        if not importar:
            print(f"  Dados: {json.dumps(dados, ensure_ascii=False)}")

    contagens = Counter(estado for _, _, estado, _ in ocorrencias)
    print(f"Total de registos lidos: {len(registos)}")
    print(f"Inseridos: {contagens[estado_aceite]}" if importar
          else f"CANDIDATO: {contagens[estado_aceite]}")
    for estado in ("INVALIDO", "DUPLICADO_FICHEIRO", "DUPLICADO_BD"):
        print(f"{estado}: {contagens[estado]}")

    if args.ocorrencias:
        guardar_ocorrencias(args.ocorrencias, ocorrencias)
        print(f"Ocorrências guardadas em {args.ocorrencias}")


if __name__ == "__main__":
    main()
