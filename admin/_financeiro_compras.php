<?php
require_once __DIR__ . '/_folha_pagamentos.php';
require_once __DIR__ . '/_financeiro_filtros.php';

function financeiroValorPositivo(string $value): string {
    $value = trim($value);
    // Aceita "1.234,56", "1234,56" e "1234.56".
    if (str_contains($value, ',')) $value = str_replace(['.', ','], ['', '.'], $value);
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) || folhaCentavos($value) <= 0) {
        throw new InvalidArgumentException('Informe um valor positivo com até duas casas decimais.');
    }
    return folhaDecimal(folhaCentavos($value));
}

/**
 * Lê o formulário único de "Novo lançamento": conta a pagar ou a receber, à vista ou parcelada.
 * Devolve [dados comuns, parcelas [{vencimento, valor}], já pago/recebido].
 */
function financeiroLancamentoNovo(array $post): array {
    $texto = static fn(string $key): string => trim(is_string($post[$key] ?? null) ? $post[$key] : '');
    $tipo = $texto('tipo') === 'ENTRADA' ? 'ENTRADA' : 'SAIDA';
    $base = ['tipo' => $tipo];
    $limites = ['nfe' => 50, 'cliente_fornecedor' => 255, 'descricao' => 255, 'os' => 20, 'centro' => 100, 'observacao' => 255];
    foreach ($limites as $key => $limit) {
        $value = $key === 'os' ? financeiroOsNormal($texto($key)) : $texto($key);
        if (mb_strlen($value) > $limit) throw new InvalidArgumentException('Um dos campos passou do tamanho permitido.');
        $base[$key] = $value;
    }
    if ($base['cliente_fornecedor'] === '' || $base['descricao'] === '') {
        throw new InvalidArgumentException($tipo === 'ENTRADA' ? 'Informe o cliente e a descrição.' : 'Informe o fornecedor e a descrição.');
    }
    $base['centro'] = $base['centro'] ?: 'GERAL';
    $base['data_lancamento'] = folhaData($texto('emissao'));

    if ($texto('forma') !== 'parcelado') {
        $venc = $texto('vencimento');
        $parcelas = [['vencimento' => $venc === '' ? null : folhaData($venc), 'valor' => financeiroValorPositivo($texto('valor'))]];
        return [$base, $parcelas, !empty($post['pago'])];
    }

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
        if ($date < $base['data_lancamento'] || ($parcelas && $date < $parcelas[$index - 1]['vencimento'])) {
            throw new InvalidArgumentException('Informe os vencimentos em ordem, a partir da emissão.');
        }
        $parcelas[] = ['vencimento' => $date, 'valor' => financeiroValorPositivo($values[$index])];
    }
    return [$base, $parcelas, false];
}

/** Grava as parcelas de um lançamento em uma transação. Devolve os ids criados. */
function financeiroGravarLancamentos(PDO $db, array $base, array $parcelas, bool $pago = false): array {
    // O mesmo bloqueio protege dois cadastros simultâneos e a conferência de duplicidade.
    $lock = 'axion-financeiro-notas';
    $lockStmt = $db->prepare('SELECT GET_LOCK(?, 5)');
    $lockStmt->execute([$lock]);
    if ((int)$lockStmt->fetchColumn() !== 1) {
        throw new RuntimeException('O financeiro está ocupado. Tente novamente.');
    }
    $ids = [];
    try {
        $db->beginTransaction();
        if ($base['nfe'] !== '' && trim($base['nfe'], ' -') !== '') {
            $exists = $db->prepare('SELECT id FROM centro_lancamentos WHERE tipo=?
                AND cliente_fornecedor=? AND nfe=? AND data_lancamento=? LIMIT 1');
            $exists->execute([$base['tipo'], $base['cliente_fornecedor'], $base['nfe'], $base['data_lancamento']]);
            if ($exists->fetchColumn()) {
                throw new InvalidArgumentException('Esta nota já tem lançamentos para ' . ($base['tipo'] === 'ENTRADA' ? 'o cliente' : 'o fornecedor') . ' informado.');
            }
        }
        $situacao = $pago ? 'OK' : '';
        $insert = $db->prepare('INSERT INTO centro_lancamentos
            (tipo, nfe, cliente_fornecedor, descricao, os, centro, observacao, data_lancamento, parcela, vencimento,
             valor_entrada, valor_saida, situacao)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($parcelas as $index => $parcela) {
            $numero = ($index + 1) . '/' . count($parcelas);
            $entrada = $base['tipo'] === 'ENTRADA' ? $parcela['valor'] : '0.00';
            $saida = $base['tipo'] === 'SAIDA' ? $parcela['valor'] : '0.00';
            $insert->execute([$base['tipo'], $base['nfe'], $base['cliente_fornecedor'], $base['descricao'], $base['os'],
                $base['centro'], $base['observacao'] ?? '', $base['data_lancamento'], $numero, $parcela['vencimento'],
                $entrada, $saida, $situacao]);
            $id = (int)$db->lastInsertId();
            $ids[] = $id;
            $dados = $base + ['parcela' => $numero, 'vencimento' => $parcela['vencimento'],
                'valor_entrada' => $entrada, 'valor_saida' => $saida, 'situacao' => $situacao];
            auditLog('create', 'centro_lancamentos', $id, $dados);
            if ($pago && function_exists('financeiroAgendarBaixa')) {
                financeiroAgendarBaixa($db, ['id' => $id, 'tipo' => $base['tipo'], 'situacao' => ''], $dados);
            }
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
    return $ids;
}

/** Compatibilidade: nota fiscal de compra (saída) com parcelas. */
function financeiroCompra(array $post): array {
    $nfe = trim(is_string($post['nfe'] ?? null) ? $post['nfe'] : '');
    if ($nfe === '') throw new InvalidArgumentException('Confira o número da nota, o fornecedor e a descrição.');
    [$base, $parcelas] = financeiroLancamentoNovo(['tipo' => 'SAIDA', 'forma' => 'parcelado'] + $post);
    return [$base, $parcelas];
}

function financeiroGravarCompra(PDO $db, array $nota, array $parcelas): void {
    financeiroGravarLancamentos($db, $nota + ['tipo' => 'SAIDA', 'observacao' => ''], $parcelas);
}
