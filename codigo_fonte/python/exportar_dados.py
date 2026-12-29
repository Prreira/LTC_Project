import argparse
from contextlib import closing
from dataclasses import dataclass
from datetime import datetime, time, timezone
from operator import itemgetter
from pathlib import Path
from typing import Callable
from unicodedata import combining, normalize

import pyodbc

from apoio_importar import guardar_csv, ligar_bd
from ordenacao_exportacao import ALGORITMOS
from regras_importacao import CABECALHOS, consulta_tabela


def chave_nome(nome):
    """Ignora acentos e maiúsculas, tal como a ordenação por nome em Java."""
    return "".join(letra for letra in normalize("NFD", nome) if not combining(letra)).lower()


@dataclass(frozen=True)
class Exportacao:
    cabecalho: tuple[str, ...]
    consulta: str
    chaves: dict[str, Callable]


EXPORTACOES = {
    "docentes": Exportacao(
        CABECALHOS["docentes"],
        consulta_tabela("docentes"),
        {
            "numero": lambda linha: linha[0],
            "nome": lambda linha: (chave_nome(linha[1]), linha[0]),
        },
    ),
    "horarios": Exportacao(
        CABECALHOS["horarios"],
        consulta_tabela("horarios"),
        {"dia": lambda linha: (linha[5], linha[6], linha[0])},
    ),
    "aulas": Exportacao(
        (
            "codigo_aula", "codigo_horario", "numero_mecanografico", "codigo_disciplina",
            "codigo_turma", "codigo_sala", "data_aula", "hora_inicio", "hora_fim", "estado",
        ),
        """SELECT a.codigo_aula, a.codigo_horario, h.numero_mecanografico, h.codigo_disciplina,
                  h.codigo_turma, h.codigo_sala, a.data_aula, h.hora_inicio, h.hora_fim, a.estado
           FROM dbo.aulas AS a
           INNER JOIN dbo.horarios AS h ON h.codigo_horario = a.codigo_horario""",
        {"data": lambda linha: (linha[6], linha[7], linha[0])},
    ),
    "presencas": Exportacao(
        ("numero_mecanografico", "codigo_aula", "instante_presenca_utc", "estado", "origem", "motivo"),
        """SELECT numero_mecanografico, codigo_aula, instante_presenca_utc, estado, origem, motivo
           FROM dbo.presencas""",
        {"instante": lambda linha: (linha[2], linha[0], linha[1])},
    ),
}

def formatar_valor(valor):
    if isinstance(valor, bool):
        return int(valor)
    if isinstance(valor, datetime):
        # A coluna DATETIME2 de presenças guarda um instante UTC sem indicação de fuso.
        utc = valor.replace(tzinfo=timezone.utc) if valor.tzinfo is None else valor.astimezone(timezone.utc)
        return utc.isoformat().replace("+00:00", "Z")
    if isinstance(valor, time):
        return valor.isoformat(timespec="minutes")
    return valor


def exportar(configuracao, destino, chave, ordenar):
    if destino.exists():
        raise FileExistsError(destino)

    with closing(ligar_bd()) as ligacao, closing(ligacao.cursor()) as cursor:
        cursor.execute(configuracao.consulta)
        # A chave é calculada uma vez por registo e não em cada comparação.
        registos = [(chave(linha), linha) for linha in cursor]

    ordenar(registos, itemgetter(0))
    linhas = (tuple(map(formatar_valor, linha)) for _, linha in registos)
    guardar_csv(destino, configuracao.cabecalho, linhas)
    return len(registos)


def main():
    parser = argparse.ArgumentParser(description="Exportar dados da base LTC_Presencas para CSV")
    parser.add_argument("tipo", choices=EXPORTACOES)
    parser.add_argument("destino", type=Path)
    parser.add_argument(
        "--chave", required=True,
        help="docentes: numero ou nome; horarios: dia; aulas: data; presencas: instante",
    )
    parser.add_argument("--algoritmo", required=True, choices=ALGORITMOS)
    args = parser.parse_args()

    configuracao = EXPORTACOES[args.tipo]
    if args.chave not in configuracao.chaves:
        parser.error(f"chave inválida para {args.tipo}. Usa: {', '.join(configuracao.chaves)}.")

    nome, ordenar = ALGORITMOS[args.algoritmo]
    try:
        quantidade = exportar(configuracao, args.destino, configuracao.chaves[args.chave], ordenar)
    except FileExistsError:
        parser.exit(1, "O CSV de destino já existe. Escolhe outro caminho.\n")
    except (OSError, pyodbc.Error) as erro:
        parser.exit(1, f"Não foi possível exportar: {erro}\n")

    print(f"Tipo: {args.tipo} | Algoritmo: {nome} | Chave: {args.chave} | Linhas: {quantidade}")
    print(f"CSV guardado em: {args.destino}")


if __name__ == "__main__":
    main()
