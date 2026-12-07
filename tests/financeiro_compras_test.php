<?php
require_once __DIR__ . '/../admin/_financeiro_compras.php';
require_once __DIR__ . '/../admin/_financeiro_carga.php';
require_once __DIR__ . '/../admin/_financeiro_email.php';

function expect(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
@$db->sqliteCreateFunction('GET_LOCK', static fn() => 1, 2);
@$db->sqliteCreateFunction('RELEASE_LOCK', static fn() => 1, 1);
$db->exec('CREATE TABLE centro_lancamentos (
    id INTEGER PRIMARY KEY, tipo TEXT, nfe TEXT, cliente_fornecedor TEXT, descricao TEXT, os TEXT, centro TEXT,
    data_lancamento TEXT, parcela TEXT, vencimento TEXT, valor_saida DECIMAL,
    valor_entrada DECIMAL DEFAULT 0, situacao TEXT, observacao TEXT
)');
$failAudit = false;
function auditLog(string $action, string $table, int $id, array $details = []): void {
    global $failAudit;
    if ($failAudit) throw new RuntimeException('Falha de auditoria simulada.');
}

$input = ['nfe' => '123', 'cliente_fornecedor' => 'Fornecedor de exemplo', 'descricao' => 'Insumos',
    'emissao' => '2026-05-15', 'vencimentos' => ['2026-05-30', '2026-06-30'], 'valores' => ['100,30', '200.20']];
[$nota, $parcelas] = financeiroCompra($input);
financeiroGravarCompra($db, $nota, $parcelas);
$rows = $db->query('SELECT parcela, vencimento, valor_saida FROM centro_lancamentos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
expect(count($rows) === 2 && $rows[1]['parcela'] === '2/2' && $rows[1]['vencimento'] === '2026-06-30'
    && (float)$rows[1]['valor_saida'] === 200.20, 'Nota precisa preservar datas, ordem e valores.');
try {
    financeiroGravarCompra($db, $nota, $parcelas);
    throw new LogicException('Aceitou a mesma nota duas vezes.');
} catch (InvalidArgumentException $expected) {
    expect((int)$db->query('SELECT COUNT(*) FROM centro_lancamentos')->fetchColumn() === 2, 'Duplicidade criou parcelas.');
}
// Formulário único: conta a receber à vista já recebida e conta a pagar parcelada sem NF.
[$b, $p, $pago] = financeiroLancamentoNovo(['tipo' => 'ENTRADA', 'forma' => 'avista', 'cliente_fornecedor' => 'Cliente X',
    'descricao' => 'Medição', 'os' => 'OS 2608', 'emissao' => '2026-05-15', 'vencimento' => '2026-06-01', 'valor' => '1.234,56', 'pago' => '1']);
expect($b['os'] === '2608' && $p[0]['valor'] === '1234.56' && $pago, 'À vista precisa ler valor brasileiro, OS e pago.');
$ids = financeiroGravarLancamentos($db, $b, $p, $pago);
$r = $db->query('SELECT * FROM centro_lancamentos WHERE id=' . (int)$ids[0])->fetch(PDO::FETCH_ASSOC);
expect($r['tipo'] === 'ENTRADA' && (float)$r['valor_entrada'] === 1234.56 && (float)$r['valor_saida'] === 0.0
    && $r['situacao'] === 'OK' && $r['parcela'] === '1/1', 'Entrada à vista gravada errada.');
[$b, $p, $pago] = financeiroLancamentoNovo(['tipo' => 'SAIDA', 'forma' => 'parcelado', 'cliente_fornecedor' => 'Empreiteiro',
    'descricao' => 'Serviço', 'emissao' => '2026-05-15', 'vencimentos' => ['2026-06-15', '2026-07-15', '2026-08-15'],
    'valores' => ['100', '100', '100,01'], 'pago' => '1']);
expect(count(financeiroGravarLancamentos($db, $b, $p, $pago)) === 3 && !$pago, 'Parcelado sem NF deve gravar 3 parcelas em aberto.');
expect(count(financeiroGravarLancamentos($db, $b, $p, false)) === 3, 'Sem NF não deve bloquear como duplicidade.');
try {
    financeiroLancamentoNovo(['tipo' => 'SAIDA', 'cliente_fornecedor' => '', 'descricao' => 'x', 'emissao' => '2026-05-15', 'valor' => '10']);
    throw new LogicException('Aceitou sem fornecedor.');
} catch (InvalidArgumentException $expected) {}
$db->exec("DELETE FROM centro_lancamentos WHERE nfe = ''");
$failAudit = true;
try {
    financeiroGravarCompra($db, array_replace($nota, ['nfe' => '456']), $parcelas);
    throw new LogicException('A falha de auditoria não foi detectada.');
} catch (RuntimeException $expected) {
    expect((int)$db->query('SELECT COUNT(*) FROM centro_lancamentos')->fetchColumn() === 2, 'Falha gravou nota parcialmente.');
}
expect(financeiroCargaValor('-150.25', true) === '150.25', 'Saída negativa da planilha precisa manter o valor.');
expect(financeiroCargaParcela('01 / 03') === '1/3', 'Formato de parcela precisa ser normalizado.');

define('FINANCEIRO_SMTP_USUARIO', 'teste@example.com');
define('FINANCEIRO_SMTP_SENHA', 'senha-ficticia');
define('FINANCEIRO_EMAIL_DESTINATARIOS', ['equipe@example.com']);
$db->exec('CREATE TABLE centro_financeiro_emails (
    lancamento_id INTEGER, tipo TEXT, dados TEXT, enviado_em TEXT, cancelado_em TEXT
)');
$pendente = ['id' => 1, 'tipo' => 'SAIDA', 'situacao' => '', 'parcela' => '1/2', 'valor_saida' => '100.30'];
$paga = array_replace($pendente, ['situacao' => 'OK']);
financeiroAgendarBaixa($db, $pendente, $paga);
financeiroAgendarBaixa($db, $paga, $paga);
expect((int)$db->query('SELECT COUNT(*) FROM centro_financeiro_emails')->fetchColumn() === 1, 'Salvar uma baixa existente não deve duplicar o aviso.');
financeiroAgendarBaixa($db, $paga, $pendente);
expect((int)$db->query('SELECT COUNT(*) FROM centro_financeiro_emails WHERE cancelado_em IS NOT NULL')->fetchColumn() === 1,
    'Reabrir a parcela deve cancelar o aviso pendente.');
echo "PASS: parcelas, duplicidade, rollback, formatos da carga e fila de baixas.\n";
