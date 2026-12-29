import argparse
import csv
from collections import defaultdict
from pathlib import Path
from statistics import median, quantiles

from apoio_importar import guardar_csv


CABECALHO_MEDICOES = [
    "ficheiro", "cenario", "algoritmo", "docentes", "repeticao",
    "operacoes", "tempo_ns", "comparacoes",
]

CABECALHO_RESUMO = [
    "ficheiro", "cenario", "algoritmo", "docentes", "repeticoes",
    "operacoes_por_repeticao", "mediana_ns", "q1_ns", "q3_ns", "iqr_ns",
    "comparacoes",
]


def ler_medicoes(caminhos):
    grupos = defaultdict(dict)

    for caminho in caminhos:
        with caminho.open(encoding="utf-8-sig", newline="") as ficheiro:
            leitor = csv.reader(ficheiro, delimiter=";", strict=True)
            if next(leitor, None) != CABECALHO_MEDICOES:
                raise ValueError(f"{caminho}: cabeçalho de medições inválido.")

            for campos in leitor:
                if not campos:
                    continue
                local = f"{caminho}:{leitor.line_num}"
                if len(campos) != len(CABECALHO_MEDICOES):
                    raise ValueError(f"{local}: número de campos inválido.")

                origem, cenario, algoritmo, *numeros = campos
                try:
                    docentes, repeticao, operacoes, tempo, comparacoes = map(int, numeros)
                except ValueError:
                    raise ValueError(f"{local}: os campos numéricos devem ser inteiros.") from None

                if (
                    not all(campo.strip() for campo in (origem, cenario, algoritmo))
                    or min(docentes, tempo, comparacoes) < 0
                    or min(repeticao, operacoes) < 1
                ):
                    raise ValueError(f"{local}: valores de medição inválidos.")

                grupo = grupos[(origem, cenario, algoritmo, docentes)]
                if repeticao in grupo:
                    raise ValueError(f"{local}: repetição {repeticao} duplicada no mesmo grupo.")
                grupo[repeticao] = (tempo, operacoes, comparacoes)

    if not grupos:
        raise ValueError("Não foram encontradas medições.")
    return grupos


def resumir(grupos):
    linhas = []
    for chave, observacoes in grupos.items():
        quantidade = len(observacoes)
        descricao = " / ".join(map(str, chave))
        if quantidade < 10 or observacoes.keys() != set(range(1, quantidade + 1)):
            raise ValueError(f"{descricao}: são esperadas pelo menos 10 repetições consecutivas.")

        tempos, operacoes, comparacoes = zip(*observacoes.values())
        if len(set(operacoes)) != 1 or len(set(comparacoes)) != 1:
            raise ValueError(f"{descricao}: operações ou comparações inconsistentes.")

        q1, _, q3 = quantiles(tempos, n=4, method="inclusive")
        linhas.append((
            *chave, quantidade, operacoes[0],
            f"{median(tempos):.2f}", f"{q1:.2f}", f"{q3:.2f}", f"{q3 - q1:.2f}",
            comparacoes[0],
        ))

    return linhas


def main():
    parser = argparse.ArgumentParser(description="Resumir os tempos das medições de algoritmos")
    parser.add_argument("ficheiros", nargs="+", type=Path, help="CSV de medições brutas")
    parser.add_argument("--saida", required=True, type=Path, help="Caminho para o CSV de resumo")
    args = parser.parse_args()

    try:
        grupos = ler_medicoes(args.ficheiros)
        linhas = resumir(grupos)
        guardar_csv(args.saida, CABECALHO_RESUMO, linhas)
    except FileExistsError:
        parser.exit(1, "O CSV de resumo já existe. Escolhe outro caminho para --saida.\n")
    except (OSError, ValueError, csv.Error) as erro:
        parser.exit(1, f"Não foi possível gerar o resumo: {erro}\n")

    total = sum(len(observacoes) for observacoes in grupos.values())
    print(f"Medições lidas: {total}")
    print(f"Grupos no resumo: {len(linhas)}")
    print(f"Resumo guardado em: {args.saida}")


if __name__ == "__main__":
    main()
