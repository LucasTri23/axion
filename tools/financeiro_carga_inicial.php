<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../admin/_financeiro_carga.php';

$path = $argv[1] ?? '';
if (!is_file($path) || filesize($path) > 8 * 1024 * 1024
    || !class_exists('ZipArchive') || !class_exists('XMLReader') || !class_exists('SimpleXMLElement')) {
    fwrite(STDERR, "Uso: php tools/financeiro_carga_inicial.php caminho.xlsx [--aplicar]. Requer ZIP e XML.\n");
    exit(1);
}
try {
    $hash = hash_file('sha256', $path);
    $plan = financeiroCargaPlanejar(financeiroAbasCarga($path));
    if ($hash !== hash_file('sha256', $path)) throw new RuntimeException('O arquivo foi alterado durante a leitura.');
    if (!$plan['lancamentos'] || !$plan['pagamentos']) throw new RuntimeException('As duas abas devem conter registros válidos.');
    printf("Lançamentos: %d | Pagamentos de funcionários: %d | Pendências: %d\n",
        count($plan['lancamentos']), count($plan['pagamentos']), count($plan['pendencias']));
    foreach ($plan['pendencias'] as $row) {
        printf("%s, linha %d: %s\n", $row['aba'], $row['linha'], $row['motivo']);
    }
    if (($argv[2] ?? '') !== '--aplicar') exit("Prévia concluída. Nenhum dado gravado.\n");

    require_once __DIR__ . '/../admin/_config.php';
    $db = db();
    if ((int)$db->query("SELECT GET_LOCK('axion-financeiro-notas', 0)")->fetchColumn() !== 1) {
        throw new RuntimeException('O financeiro está ocupado. Tente novamente.');
    }
    try {
        $db->beginTransaction();
        foreach (['centro_lancamentos', 'centro_folha_periodos', 'centro_folha_pagamentos'] as $table) {
            if ($db->query("SELECT id FROM $table LIMIT 1 FOR UPDATE")->fetchColumn() !== false) {
                throw new RuntimeException('Já existem lançamentos ou folha neste banco. A carga inicial não foi aplicada.');
            }
        }
        $lancamento = $db->prepare('INSERT INTO centro_lancamentos
            (tipo, descricao, os, nfe, cliente_fornecedor, parcela, data_lancamento, vencimento,
             valor_entrada, valor_saida, situacao, centro, observacao) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($plan['lancamentos'] as $row) $lancamento->execute($row);

        $employee = $db->prepare('INSERT INTO centro_funcionarios (nome) VALUES (?)
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $period = $db->prepare('INSERT INTO centro_folha_periodos (data_periodo, competencia, tipo) VALUES (?,?,?)');
        $payment = $db->prepare("INSERT INTO centro_folha_pagamentos
            (periodo_id, funcionario_id, valor, vale_transporte, observacao, situacao_pagamento)
            VALUES (?,?,?,?,?,'a_confirmar')");
        $periods = [];
        $employees = [];
        foreach ($plan['pagamentos'] as [$periodData, $name, $value, $transport, $note]) {
            $key = implode('|', $periodData);
            if (!isset($periods[$key])) {
                $period->execute($periodData);
                $periods[$key] = (int)$db->lastInsertId();
            }
            if (!isset($employees[$name])) {
                $employee->execute([$name]);
                $employees[$name] = (int)$db->lastInsertId();
            }
            $payment->execute([$periods[$key], $employees[$name], $value, $transport, $note]);
        }
        $pending = $db->prepare('INSERT INTO centro_import_pendencias (origem, sha256, dados) VALUES (?,?,?)');
        foreach ($plan['pendencias'] as $row) {
            $pending->execute([basename($path), $hash, json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
        }
        auditLog('create', 'centro_lancamentos', 0, ['carga_inicial' => basename($path), 'sha256' => $hash,
            'lancamentos' => count($plan['lancamentos']), 'pagamentos' => count($plan['pagamentos'])]);
        $db->commit();
        echo "Carga inicial concluída.\n";
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    } finally {
        $db->query("SELECT RELEASE_LOCK('axion-financeiro-notas')");
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error instanceof PDOException ? "Falha no banco durante a carga. Nenhum registro foi gravado.\n" : $error->getMessage() . "\n");
    exit(1);
}
