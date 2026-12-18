<?php
/**
 * Lançamento mensal de pagamentos de funcionários.
 * Cada pagamento lançado fica no histórico da folha (centro_folha_pagamentos)
 * e gera uma conta a pagar no fluxo (centro_lancamentos). A tabela
 * centro_folha_lancamentos liga os dois, para que marcar como pago de um lado
 * atualize o outro.
 */
require_once __DIR__ . '/_folha_pagamentos.php';

const FOLHA_LANCAMENTOS_SCHEMA = "CREATE TABLE IF NOT EXISTS centro_folha_lancamentos (
    pagamento_id  INT UNSIGNED NOT NULL PRIMARY KEY,
    lancamento_id INT UNSIGNED NOT NULL,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_folha_lancamento (lancamento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

/** Cria a tabela de ligação se faltar. Não chame dentro de transação (DDL faz commit implícito). */
function folhaLancamentosGarantir(PDO $db): void {
    if (!folhaLancamentosDisponivel($db)) $db->exec(FOLHA_LANCAMENTOS_SCHEMA);
}

function folhaLancamentosDisponivel(PDO $db): bool {
    try {
        $db->query('SELECT pagamento_id FROM centro_folha_lancamentos LIMIT 0');
        return true;
    } catch (PDOException $error) {
        return false;
    }
}

function folhaMesBr(string $mes): string {
    return substr($mes, 5, 2) . '/' . substr($mes, 0, 4);
}

/** Funcionários ativos com o último valor lançado e o que já foi lançado na competência. */
function folhaLancamentoPrevia(PDO $db, string $mes): array {
    $comp = "COALESCE(p.competencia, DATE_FORMAT(p.data_periodo, '%Y-%m'))";
    $pessoas = $db->query('SELECT * FROM centro_funcionarios WHERE ativo=1 ORDER BY nome')->fetchAll();
    $ultimo = $db->prepare("SELECT pg.valor, pg.vale_transporte, $comp AS competencia
        FROM centro_folha_pagamentos pg JOIN centro_folha_periodos p ON p.id=pg.periodo_id
        WHERE pg.funcionario_id=? AND $comp < ? ORDER BY competencia DESC, p.data_periodo DESC, pg.id DESC LIMIT 1");
    $doMes = $db->prepare("SELECT COALESCE(SUM(pg.valor + pg.vale_transporte), 0) AS total, COUNT(*) AS qtd
        FROM centro_folha_pagamentos pg JOIN centro_folha_periodos p ON p.id=pg.periodo_id
        WHERE pg.funcionario_id=? AND $comp = ?");
    foreach ($pessoas as &$f) {
        $ultimo->execute([$f['id'], $mes]);
        $f['ultimo'] = $ultimo->fetch() ?: null;
        $doMes->execute([$f['id'], $mes]);
        $f['no_mes'] = $doMes->fetch();
    }
    return $pessoas;
}

/**
 * Valida o formulário: só entram as linhas com valor preenchido.
 * Devolve [funcionario_id => ['centavos' => int, 'observacao' => string]].
 */
function folhaLancamentoItens(array $valores, array $observacoes): array {
    $itens = [];
    foreach ($valores as $id => $valor) {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $valor = is_string($valor) ? trim($valor) : '';
        if ($id === false || $valor === '') continue;
        $centavos = folhaCentavos($valor);
        if ($centavos <= 0) continue;
        $obs = trim(is_string($observacoes[$id] ?? null) ? $observacoes[$id] : '');
        if (mb_strlen($obs) > 255) throw new InvalidArgumentException('A observação pode ter no máximo 255 caracteres.');
        $itens[$id] = ['centavos' => $centavos, 'observacao' => $obs];
    }
    if (!$itens) throw new InvalidArgumentException('Preencha o valor de pelo menos um funcionário.');
    return $itens;
}

/** Grava os pagamentos da competência e as contas a pagar correspondentes. Retorna os ids dos lançamentos criados. */
function folhaLancarMes(PDO $db, string $mes, string $vencimento, array $itens, string $hoje): array {
    if (folhaMes($mes) !== $mes) throw new InvalidArgumentException('Competência inválida.');
    folhaData($vencimento);
    if (!folhaLancamentosDisponivel($db)) throw new InvalidArgumentException('A estrutura do banco ainda não foi atualizada.');
    $db->beginTransaction();
    try {
        $ids = array_keys($itens);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $s = $db->prepare("SELECT id, nome FROM centro_funcionarios WHERE ativo=1 AND id IN ($marks) ORDER BY id");
        $s->execute($ids);
        $nomes = array_column($s->fetchAll(), 'nome', 'id');
        if (count($nomes) !== count($ids)) throw new InvalidArgumentException('Um dos funcionários não está mais ativo. Confira a lista.');

        $s = $db->prepare("SELECT id FROM centro_folha_periodos
            WHERE COALESCE(competencia, DATE_FORMAT(data_periodo, '%Y-%m'))=? AND tipo='Fechamento' ORDER BY id LIMIT 1");
        $s->execute([$mes]);
        $periodoId = (int)$s->fetchColumn();
        if (!$periodoId) {
            $db->prepare("INSERT INTO centro_folha_periodos (data_periodo, competencia, tipo) VALUES (?, ?, 'Fechamento')")
                ->execute([$vencimento, $mes]);
            $periodoId = (int)$db->lastInsertId();
            auditLog('create', 'centro_folha_periodos', $periodoId, ['data_periodo' => $vencimento, 'competencia' => $mes, 'tipo' => 'Fechamento']);
        }

        $insPg = $db->prepare("INSERT INTO centro_folha_pagamentos
            (periodo_id, funcionario_id, valor, vale_transporte, observacao, situacao_pagamento, valor_pago, data_pagamento)
            VALUES (?, ?, ?, 0, ?, 'pendente', '0.00', NULL)");
        $insLanc = $db->prepare("INSERT INTO centro_lancamentos
            (tipo, descricao, cliente_fornecedor, os, nfe, parcela, centro, data_lancamento, vencimento, valor_entrada, valor_saida, situacao, observacao)
            VALUES ('SAIDA', ?, ?, '', '', '', 'FOLHA', ?, ?, 0, ?, '', ?)");
        $link = $db->prepare('INSERT INTO centro_folha_lancamentos (pagamento_id, lancamento_id) VALUES (?, ?)');
        $criados = [];
        foreach ($itens as $id => $item) {
            $valor = folhaDecimal($item['centavos']);
            $insPg->execute([$periodoId, $id, $valor, $item['observacao']]);
            $pagamentoId = (int)$db->lastInsertId();
            $insLanc->execute(['Salário ' . folhaMesBr($mes), $nomes[$id], $hoje, $vencimento, $valor, $item['observacao']]);
            $lancamentoId = (int)$db->lastInsertId();
            $link->execute([$pagamentoId, $lancamentoId]);
            auditLog('create', 'centro_folha_pagamentos', $pagamentoId, [
                'funcionario_id' => $id, 'competencia' => $mes, 'valor' => $valor, 'observacao' => $item['observacao'], 'lancamento_id' => $lancamentoId,
            ]);
            auditLog('create', 'centro_lancamentos', $lancamentoId, [
                'folha_pagamento_id' => $pagamentoId, 'competencia' => $mes, 'valor_saida' => $valor, 'vencimento' => $vencimento,
            ]);
            $criados[] = $lancamentoId;
        }
        $db->commit();
        return $criados;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

/**
 * Fluxo → folha: chamado quando uma conta muda de situação (ou de valor) no fluxo.
 * Roda dentro da transação de quem chama.
 */
function folhaSincronizarPeloFluxo(PDO $db, array $anterior, array $nova): void {
    if (empty($anterior['id']) || !folhaLancamentosDisponivel($db)) return;
    $s = $db->prepare('SELECT pg.* FROM centro_folha_lancamentos l
        JOIN centro_folha_pagamentos pg ON pg.id=l.pagamento_id WHERE l.lancamento_id=?');
    $s->execute([(int)$anterior['id']]);
    $pg = $s->fetch();
    if (!$pg) return;
    $valor = $pg['valor'];
    if (array_key_exists('valor_saida', $nova) && folhaCentavos($pg['vale_transporte']) === 0) {
        try { $valor = folhaDecimal(folhaCentavos((string)$nova['valor_saida'])); } catch (InvalidArgumentException $e) {}
    }
    $pago = strtoupper(trim($nova['situacao'] ?? '')) === 'OK';
    $total = folhaDecimal(folhaCentavos($valor) + folhaCentavos($pg['vale_transporte']));
    $dados = $pago
        ? ['situacao_pagamento' => 'pago', 'valor_pago' => $total,
           'data_pagamento' => $pg['situacao_pagamento'] === 'pago' && $pg['data_pagamento'] ? $pg['data_pagamento']
               : (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d')]
        : ['situacao_pagamento' => 'pendente', 'valor_pago' => '0.00', 'data_pagamento' => null];
    $dados['valor'] = $valor;
    $mudou = false;
    foreach ($dados as $k => $v) $mudou = $mudou || (string)$pg[$k] !== (string)$v;
    if (!$mudou) return;
    $db->prepare('UPDATE centro_folha_pagamentos SET situacao_pagamento=?, valor_pago=?, data_pagamento=?, valor=? WHERE id=?')
        ->execute([$dados['situacao_pagamento'], $dados['valor_pago'], $dados['data_pagamento'], $dados['valor'], $pg['id']]);
    auditLog('update', 'centro_folha_pagamentos', (int)$pg['id'], ['antes' => $pg, 'depois' => $dados, 'origem' => 'fluxo']);
}

/** Folha → fluxo: chamado quando um pagamento é confirmado/reaberto pela folha ou pela ficha. */
function folhaSincronizarParaFluxo(PDO $db, int $pagamentoId, bool $pago): void {
    if (!folhaLancamentosDisponivel($db)) return;
    $s = $db->prepare('SELECT c.* FROM centro_folha_lancamentos l JOIN centro_lancamentos c ON c.id=l.lancamento_id WHERE l.pagamento_id=?');
    $s->execute([$pagamentoId]);
    $conta = $s->fetch();
    if (!$conta) return;
    $situacao = $pago ? 'OK' : '';
    if (strtoupper(trim($conta['situacao'] ?? '')) === $situacao) return;
    $db->prepare('UPDATE centro_lancamentos SET situacao=? WHERE id=?')->execute([$situacao, $conta['id']]);
    auditLog('update', 'centro_lancamentos', (int)$conta['id'], ['situacao_anterior' => $conta['situacao'], 'situacao' => $situacao, 'origem' => 'folha']);
}

/** Histórico completo de um funcionário, do mês mais recente para o mais antigo. */
function folhaHistoricoFuncionario(PDO $db, int $funcionarioId): array {
    $link = folhaLancamentosDisponivel($db);
    $s = $db->prepare("SELECT pg.*, p.data_periodo, p.tipo,
            COALESCE(p.competencia, DATE_FORMAT(p.data_periodo, '%Y-%m')) AS competencia"
        . ($link ? ', l.lancamento_id' : ', NULL AS lancamento_id') . "
        FROM centro_folha_pagamentos pg JOIN centro_folha_periodos p ON p.id=pg.periodo_id"
        . ($link ? ' LEFT JOIN centro_folha_lancamentos l ON l.pagamento_id=pg.id' : '') . "
        WHERE pg.funcionario_id=? ORDER BY competencia DESC, p.data_periodo DESC, pg.id DESC");
    $s->execute([$funcionarioId]);
    return $s->fetchAll();
}
