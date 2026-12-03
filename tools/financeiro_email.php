<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../admin/_config.php';
require_once __DIR__ . '/../admin/_financeiro_email.php';
require_once __DIR__ . '/../admin/_financeiro_filtros.php';

$db = db();
if (in_array('--instalar', $argv, true)) {
    foreach (require __DIR__ . '/../admin/_financeiro_email_schema.php' as $sql) {
        $db->exec($sql);
    }
    exit("Tabela de e-mails instalada.\n");
}
if (!financeiroEmailConfigurado()) {
    fwrite(STDERR, "Configure o SMTP e os destinatários internos.\n");
    exit(1);
}
if ((int)$db->query("SELECT GET_LOCK('axion-financeiro-emails', 0)")->fetchColumn() !== 1) {
    exit;
}
try {
    $amanha = (new DateTimeImmutable(financeiroHoje()))->modify('+1 day')->format('Y-m-d');
    $vencem = $db->prepare("SELECT * FROM centro_lancamentos WHERE tipo='SAIDA'
        AND UPPER(TRIM(COALESCE(situacao,'')))<>'OK' AND valor_saida>0 AND vencimento=? ORDER BY id");
    $vencem->execute([$amanha]);
    $insert = $db->prepare("INSERT INTO centro_financeiro_emails (lancamento_id, tipo, lembrete_para, dados)
        VALUES (?, 'vencimento', ?, ?) ON DUPLICATE KEY UPDATE dados=VALUES(dados)");
    foreach ($vencem->fetchAll() as $conta) {
        $insert->execute([$conta['id'], $amanha, financeiroEmailDados($conta)]);
    }
    $rows = $db->prepare("SELECT e.* FROM centro_financeiro_emails e
        LEFT JOIN centro_lancamentos l ON l.id=e.lancamento_id
        WHERE e.enviado_em IS NULL AND e.cancelado_em IS NULL AND l.tipo='SAIDA' AND (
            (e.tipo='pagamento' AND UPPER(TRIM(COALESCE(l.situacao,'')))='OK')
            OR (e.tipo='vencimento' AND l.vencimento=e.lembrete_para AND e.lembrete_para=?
                AND UPPER(TRIM(COALESCE(l.situacao,'')))<>'OK'))
        ORDER BY e.id");
    $rows->execute([$amanha]);
    $groups = ['vencimento' => [], 'pagamento' => []];
    $ids = [];
    foreach ($rows->fetchAll() as $event) {
        $data = json_decode($event['dados'], true, 512, JSON_THROW_ON_ERROR);
        $groups[$event['tipo']][] = $data;
        $ids[] = $event['id'];
    }
    if ($ids) {
        $sections = [];
        foreach (['vencimento' => 'Parcelas que vencem amanhã', 'pagamento' => 'Pagamentos confirmados'] as $tipo => $title) {
            if (!$groups[$tipo]) continue;
            $total = array_sum(array_column($groups[$tipo], 'valor_saida'));
            $lines = [$title . ' · ' . count($groups[$tipo]) . ' · ' . brl($total)];
            foreach ($groups[$tipo] as $conta) {
                $date = $conta['vencimento'] ? date('d/m/Y', strtotime($conta['vencimento'])) : 'sem data';
                $lines[] = sprintf('- %s | NF %s | parcela %s | %s | vencimento %s',
                    $conta['cliente_fornecedor'] ?: $conta['descricao'], $conta['nfe'] ?: '—',
                    $conta['parcela'] ?: '—', brl($conta['valor_saida']), $date);
            }
            $sections[] = implode("\n", $lines);
        }
        financeiroEnviarResumo('Axion Financeiro · ' . date('d/m/Y', strtotime(financeiroHoje())), implode("\n\n", $sections));
        $mark = $db->prepare('UPDATE centro_financeiro_emails SET enviado_em=CURRENT_TIMESTAMP WHERE id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')');
        $mark->execute($ids);
        echo "Resumo aceito pelo SMTP.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} finally {
    $db->query("SELECT RELEASE_LOCK('axion-financeiro-emails')");
}
