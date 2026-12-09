<?php
require_once __DIR__ . '/_financeiro_email.php';

/** Seleção de contas da sessão e baixa confirmada das contas selecionadas (a pagar e a receber). */
function financeiroCentavos(string $decimal): int {
    [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
    return (int)$whole * 100 + (int)str_pad(substr($fraction, 0, 2), 2, '0');
}

function financeiroSelecionados(PDO $db): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_SESSION['financeiro_selecao'] ?? [])), fn($id) => $id > 0)));
    $ids = array_slice($ids, 0, 1000);
    $items = []; $pagar = 0; $receber = 0;
    if ($ids) {
        $stmt = $db->prepare('SELECT id, tipo, descricao, cliente_fornecedor, nfe, parcela, vencimento, valor_entrada, valor_saida FROM centro_lancamentos WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ") AND UPPER(TRIM(COALESCE(situacao,''))) <> 'OK' ORDER BY (vencimento IS NULL), vencimento, id");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $item = financeiroItemSelecionado($row);
            $cents = $item['centavos'];
            if ($row['tipo'] === 'ENTRADA') $receber += $cents; else $pagar += $cents;
            $items[] = $item;
        }
    }
    $_SESSION['financeiro_selecao'] = array_column($items, 'id');
    return ['items' => $items, 'pagar' => $pagar, 'receber' => $receber, 'quantidade' => count($items)];
}

function financeiroItemSelecionado(array $row): array {
    return [
        'id' => (int)$row['id'], 'tipo' => $row['tipo'], 'descricao' => $row['descricao'],
        'cliente' => $row['cliente_fornecedor'], 'vencimento' => $row['vencimento'],
        'nfe' => $row['nfe'], 'parcela' => $row['parcela'],
        'centavos' => financeiroCentavos((string)($row['tipo'] === 'ENTRADA' ? $row['valor_entrada'] : $row['valor_saida'])),
    ];
}

function financeiroLoteSelecionado(array $selecao): array {
    return array_values(array_filter($selecao['items'], static fn(array $item): bool => in_array($item['tipo'], ['SAIDA', 'ENTRADA'], true)));
}

function financeiroConferenciaBaixa(array $items): string {
    usort($items, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
    return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

function financeiroQuitarSelecionadas(PDO $db, string $conferencia): int {
    $items = financeiroLoteSelecionado(financeiroSelecionados($db));
    if (!$items || !hash_equals(financeiroConferenciaBaixa($items), $conferencia)) {
        throw new InvalidArgumentException('A seleção mudou. Confira novamente as contas.');
    }
    $ids = array_column($items, 'id');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT * FROM centro_lancamentos WHERE id IN ($marks) AND tipo IN ('SAIDA','ENTRADA')
            AND UPPER(TRIM(COALESCE(situacao,''))) <> 'OK' ORDER BY id FOR UPDATE");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
        if (!hash_equals(financeiroConferenciaBaixa(array_map('financeiroItemSelecionado', $rows)), $conferencia)) {
            throw new InvalidArgumentException('Uma conta foi alterada. Confira novamente o lote.');
        }
        $save = $db->prepare("UPDATE centro_lancamentos SET situacao='OK' WHERE id=?");
        foreach ($rows as $row) {
            $save->execute([$row['id']]);
            auditLog('update', 'centro_lancamentos', (int)$row['id'], [
                'situacao_anterior' => $row['situacao'], 'situacao' => 'OK', 'baixa_em_lote' => true,
            ]);
            financeiroAgendarBaixa($db, $row, array_replace($row, ['situacao' => 'OK']));
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    $_SESSION['financeiro_selecao'] = array_values(array_diff($_SESSION['financeiro_selecao'], $ids));
    return count($ids);
}
