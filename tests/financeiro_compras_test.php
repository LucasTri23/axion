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
    data_lancamento TEXT, parcela TEXT, vencimento TEXT, valor_saida DECIMAL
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
