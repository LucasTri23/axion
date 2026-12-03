<?php
require_once __DIR__ . '/_folha_pagamentos.php';

function financeiroValorPositivo(string $value): string {
    $value = str_replace(',', '.', trim($value));
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) || folhaCentavos($value) <= 0) {
        throw new InvalidArgumentException('Informe um valor positivo com até duas casas decimais.');
    }
    return folhaDecimal(folhaCentavos($value));
}

function financeiroCompra(array $post): array {
    $fields = ['nfe' => 50, 'cliente_fornecedor' => 255, 'descricao' => 255, 'os' => 20, 'centro' => 100];
    $nota = [];
    foreach ($fields as $key => $limit) {
        $value = trim(is_string($post[$key] ?? null) ? $post[$key] : '');
        if (mb_strlen($value) > $limit || ($value === '' && in_array($key, ['nfe', 'cliente_fornecedor', 'descricao'], true))) {
            throw new InvalidArgumentException('Confira o número da nota, o fornecedor e a descrição.');
        }
        $nota[$key] = $value;
    }
    $nota['centro'] = $nota['centro'] ?: 'GERAL';
    $nota['data_lancamento'] = folhaData(is_string($post['emissao'] ?? null) ? $post['emissao'] : '');
    $dates = $post['vencimentos'] ?? [];
    $values = $post['valores'] ?? [];
    if (!is_array($dates) || !is_array($values) || !array_is_list($dates) || !array_is_list($values)
        || count($dates) !== count($values) || count($dates) < 1 || count($dates) > 60) {
        throw new InvalidArgumentException('Informe de 1 a 60 parcelas com valor e vencimento.');
    }
    $parcelas = [];
    foreach ($dates as $index => $date) {
        if (!is_string($date) || !is_string($values[$index])) {
            throw new InvalidArgumentException('Confira o valor e o vencimento das parcelas.');
        }
        $date = folhaData($date);
        if ($date < $nota['data_lancamento'] || ($parcelas && $date < $parcelas[$index - 1]['vencimento'])) {
            throw new InvalidArgumentException('Informe os vencimentos em ordem, a partir da emissão.');
        }
        $parcelas[] = ['vencimento' => $date, 'valor' => financeiroValorPositivo($values[$index])];
    }
    return [$nota, $parcelas];
}

function financeiroGravarCompra(PDO $db, array $nota, array $parcelas): void {
    // O mesmo bloqueio protege dois cadastros simultâneos e a conferência de duplicidade.
    $lock = 'axion-financeiro-notas';
    $lockStmt = $db->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lock]);
    if ((int)$lockStmt->fetchColumn() !== 1) {
        throw new RuntimeException('O financeiro está ocupado. Tente novamente.');
    }
    try {
        $db->beginTransaction();
        $exists = $db->prepare("SELECT id FROM centro_lancamentos WHERE tipo='SAIDA'
            AND cliente_fornecedor=? AND nfe=? AND data_lancamento=? LIMIT 1");
        $exists->execute([$nota['cliente_fornecedor'], $nota['nfe'], $nota['data_lancamento']]);
        if ($exists->fetchColumn()) {
            throw new InvalidArgumentException('Esta nota já tem lançamentos para o fornecedor informado.');
        }
        $insert = $db->prepare("INSERT INTO centro_lancamentos
            (tipo, nfe, cliente_fornecedor, descricao, os, centro, data_lancamento, parcela, vencimento, valor_saida)
            VALUES ('SAIDA', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($parcelas as $index => $parcela) {
            $numero = ($index + 1) . '/' . count($parcelas);
            $insert->execute([...array_values($nota), $numero, $parcela['vencimento'], $parcela['valor']]);
            auditLog('create', 'centro_lancamentos', (int)$db->lastInsertId(), $nota + $parcela + ['parcela' => $numero]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    } finally {
        $release = $db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }
}
