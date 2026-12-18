<?php
const FOLHA_VINCULOS = ['clt' => 'CLT', 'empreiteiro' => 'Empreiteiro', 'a_classificar' => 'A classificar'];

function folhaVinculoDisponivel(PDO $db): bool {
    try {
        $db->query('SELECT vinculo FROM centro_funcionarios LIMIT 0');
        return true;
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1054
            || ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && str_contains($error->getMessage(), 'no such column: vinculo'))) {
            return false;
        }
        throw $error;
    }
}

function folhaFuncaoDisponivel(PDO $db): bool {
    static $ok = null;
    if ($ok) return true;
    try { $db->query('SELECT funcao FROM centro_funcionarios LIMIT 0'); return $ok = true; }
    catch (PDOException $error) { return false; }
}

function folhaMes($value): string {
    $s=is_string($value)?$value:'';
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$s)?$s:(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m');
}
function folhaCentavos($value): int {
    $value=str_replace(',','.',trim((string)$value));
    if(!preg_match('/^\d{1,10}(\.\d{1,2})?$/',$value))throw new InvalidArgumentException('Informe um valor válido, com até duas casas decimais.');
    [$a,$b]=array_pad(explode('.',$value,2),2,'');return (int)$a*100+(int)str_pad($b,2,'0');
}
function folhaDecimal(int $cents): string {return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
function folhaSituacao(int $previsto,int $pago,int $desconhecidos,int $lancamentos): string {
    if(!$lancamentos)return 'sem_lancamentos';
    if($desconhecidos)return 'a_confirmar';
    if($previsto>0&&$pago>=$previsto)return 'pago';
    return $pago>0?'parcial':'pendente';
}
const FOLHA_SITUACOES=['sem_lancamentos'=>'Sem lançamentos','a_confirmar'=>'A confirmar','pendente'=>'Pendente','parcial'=>'Parcial','pago'=>'Pago'];
function folhaData(string $value): string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$d||$d->format('Y-m-d')!==$value)throw new InvalidArgumentException('Informe uma data de pagamento válida.');return $value;
}

function folhaDatasPrevistas(string $competencia): array {
    $primeiro = new DateTimeImmutable(folhaData($competencia . '-01'));
    $adiantamento = $primeiro->setDate((int)$primeiro->format('Y'), (int)$primeiro->format('m'), 20);
    if ($adiantamento->format('N') === '7') {
        $adiantamento = $adiantamento->modify('-2 days');
    }
    $fechamento = $primeiro->modify('first day of next month');
    $dias = 0;
    while (true) {
        if ($fechamento->format('N') !== '7' && ++$dias === 5) break;
        $fechamento = $fechamento->modify('+1 day');
    }
    return ['Adiantamento' => $adiantamento->format('Y-m-d'), 'Fechamento' => $fechamento->format('Y-m-d')];
}

function folhaPagamentosCompetencia(PDO $db, string $mes, ?int $id = null, bool $lock = false): array {
    $sql = "SELECT pg.*, p.data_periodo, p.tipo, f.nome AS funcionario_nome
        FROM centro_folha_pagamentos pg
        JOIN centro_folha_periodos p ON p.id=pg.periodo_id
        JOIN centro_funcionarios f ON f.id=pg.funcionario_id
        WHERE COALESCE(p.competencia, DATE_FORMAT(p.data_periodo, '%Y-%m'))=?";
    $params = [$mes];
    if ($id !== null) {
        $sql .= ' AND pg.id=?';
        $params[] = $id;
    }
    $sql .= ' ORDER BY p.data_periodo, p.id, f.nome, pg.id';
    if ($lock) $sql .= ' FOR UPDATE';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function folhaSaldoPagamento(array $pg): int {
    return max(0, folhaCentavos($pg['valor']) + folhaCentavos($pg['vale_transporte']) - folhaCentavos($pg['valor_pago'] ?? '0'));
}

function folhaConferenciaLote(array $rows): string {
    return hash('sha256', implode('|', array_map(static fn(array $pg): string => $pg['id'] . ':' . folhaSaldoPagamento($pg), $rows)));
}

function folhaQuitarCompetencia(PDO $db, string $mes, string $data, ?int $id, ?string $conferencia): int {
    $db->beginTransaction();
    try {
        $rows = array_filter(folhaPagamentosCompetencia($db, $mes, $id, true), static fn(array $pg): bool => folhaSaldoPagamento($pg) > 0);
        if ($id === null && !hash_equals(folhaConferenciaLote($rows), $conferencia ?? '')) {
            throw new InvalidArgumentException('A folha mudou. Confira os pagamentos antes de confirmar em lote.');
        }
        $stmt = $db->prepare("UPDATE centro_folha_pagamentos
            SET valor_pago=?, situacao_pagamento='pago', data_pagamento=? WHERE id=?");
        foreach ($rows as $pg) {
            $total = folhaDecimal(folhaCentavos($pg['valor']) + folhaCentavos($pg['vale_transporte']));
            $stmt->execute([$total, $data, $pg['id']]);
            auditLog('update', 'centro_folha_pagamentos', (int)$pg['id'], [
                'antes' => $pg, 'situacao_pagamento' => 'pago', 'valor_pago' => $total, 'data_pagamento' => $data,
            ]);
            folhaSincronizarParaFluxo($db, (int)$pg['id'], true);
        }
        $db->commit();
        return count($rows);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

require_once __DIR__ . '/_folha_lancamentos.php';
