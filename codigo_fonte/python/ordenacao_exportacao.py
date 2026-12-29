def insertion_sort(registos, chave):
    """Ordena a lista em memória e devolve o número de comparações de chaves."""
    comparacoes = 0
    for indice in range(1, len(registos)):
        atual = registos[indice]
        chave_atual = chave(atual)
        anterior = indice - 1
        while anterior >= 0:
            comparacoes += 1
            if chave(registos[anterior]) <= chave_atual:
                break
            registos[anterior + 1] = registos[anterior]
            anterior -= 1
        registos[anterior + 1] = atual
    return comparacoes


def _descer_no_heap(registos, chave, raiz, limite):
    comparacoes = 0
    while 2 * raiz + 1 < limite:
        filho = 2 * raiz + 1
        direito = filho + 1
        if direito < limite:
            comparacoes += 1
            if chave(registos[direito]) > chave(registos[filho]):
                filho = direito
        comparacoes += 1
        if chave(registos[raiz]) >= chave(registos[filho]):
            break
        registos[raiz], registos[filho] = registos[filho], registos[raiz]
        raiz = filho
    return comparacoes


def heap_sort(registos, chave):
    """Ordena com um max-heap e devolve o número de comparações de chaves."""
    comparacoes = 0
    for raiz in range(len(registos) // 2 - 1, -1, -1):
        comparacoes += _descer_no_heap(registos, chave, raiz, len(registos))
    for fim in range(len(registos) - 1, 0, -1):
        registos[0], registos[fim] = registos[fim], registos[0]
        comparacoes += _descer_no_heap(registos, chave, 0, fim)
    return comparacoes


ALGORITMOS = {
    "heap": ("HeapSort", heap_sort),
    "insercao": ("Insertion Sort", insertion_sort),
}
