import argparse
import csv
from operator import itemgetter
from pathlib import Path
from time import perf_counter_ns

from apoio_importar import guardar_csv, ler_csv
from ordenacao_exportacao import ALGORITMOS, heap_sort
from regras_importacao import CABECALHOS
from resumir_medicoes_java import CABECALHO_MEDICOES


AQUECIMENTOS = 5
REPETICOES = 10
NUMERO = itemgetter(0)


def medir(caminho):
    linhas_csv = ler_csv(caminho, CABECALHOS["docentes"])
    original = [tuple(campos) for _, campos in linhas_csv]
    ordenado = original.copy()
    heap_sort(ordenado, NUMERO)
    chaves_esperadas = tuple(map(NUMERO, ordenado))
    if any(a > b for a, b in zip(chaves_esperadas, chaves_esperadas[1:])):
        raise ValueError(f"{caminho}: falhou a preparação do vetor ordenado.")
    cenarios = (("original", original), ("ordenado", ordenado), ("inverso", ordenado[::-1]))

    linhas = []
    for cenario, dados in cenarios:
        for algoritmo, ordenar in reversed(ALGORITMOS.values()):
            for _ in range(AQUECIMENTOS):
                ordenar(dados.copy(), NUMERO)
            for repeticao in range(1, REPETICOES + 1):
                copia = dados.copy()
                inicio = perf_counter_ns()
                comparacoes = ordenar(copia, NUMERO)
                tempo = perf_counter_ns() - inicio

                if tuple(map(NUMERO, copia)) != chaves_esperadas:
                    raise ValueError(f"{caminho}: ordenação inválida no ensaio {algoritmo} / {cenario}.")
                linhas.append((caminho.name, cenario, algoritmo, len(dados), repeticao, 1, tempo, comparacoes))
        print(f"{caminho.name} | {cenario}: {REPETICOES} medições por algoritmo.", flush=True)
    return linhas


def main():
    parser = argparse.ArgumentParser(description="Medir HeapSort e Insertion Sort em Python por número mecanográfico")
    parser.add_argument("ficheiros", nargs="+", type=Path, help="CSV de docentes para os ensaios")
    parser.add_argument("--saida", required=True, type=Path, help="Caminho para o CSV de tempos brutos")
    args = parser.parse_args()

    try:
        if args.saida.exists():
            raise FileExistsError(args.saida)
        linhas = [linha for caminho in args.ficheiros for linha in medir(caminho)]
        guardar_csv(args.saida, CABECALHO_MEDICOES, linhas)
    except FileExistsError:
        parser.exit(1, "O CSV de medições já existe. Escolhe outro caminho para --saida.\n")
    except (OSError, ValueError, csv.Error) as erro:
        parser.exit(1, f"Não foi possível medir: {erro}\n")

    print(f"Medições guardadas: {len(linhas)} | Tempos em ns | CSV: {args.saida}")


if __name__ == "__main__":
    main()
