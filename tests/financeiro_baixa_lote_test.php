<?php
require_once __DIR__ . '/../admin/_financeiro_selecao.php';

class BaixaLoteFixture extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

function expect(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}

function auditLog(string $action, string $table, int $id, array $detail = []): void {
    global $db, $falharAuditoria;
    if ($id === $falharAuditoria) throw new RuntimeException('Falha de auditoria simulada.');
    $db->prepare('INSERT INTO auditoria VALUES (?)')->execute([$id]);
}

$db = new BaixaLoteFixture('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE centro_lancamentos (
    id INTEGER PRIMARY KEY, tipo TEXT, descricao TEXT, cliente_fornecedor TEXT, nfe TEXT, parcela TEXT,
    vencimento TEXT, valor_entrada DECIMAL, valor_saida DECIMAL, situacao TEXT
);
CREATE TABLE auditoria (id INTEGER);
INSERT INTO centro_lancamentos VALUES
(1,'SAIDA','Insumos','Fornecedor','001','1/2','2027-01-04',0,10.30,''),
(2,'SAIDA','Insumos','Fornecedor','001','2/2','2027-02-04',0,20.40,''),
(3,'ENTRADA','Serviço','Cliente','002','1/1','2027-02-04',30,0,'');");
$_SESSION = ['financeiro_selecao' => [1, 2, 3]];
$falharAuditoria = 0;
$conferencia = static fn(): string => financeiroConferenciaBaixa(financeiroSaidasSelecionadas(financeiroSelecionados($db)));
$pendentes = static fn(): int => (int)$db->query("SELECT COUNT(*) FROM centro_lancamentos WHERE situacao=''")->fetchColumn();

$anterior = $conferencia();
$db->exec('UPDATE centro_lancamentos SET valor_saida=21.40 WHERE id=2');
try {
    financeiroQuitarSelecionadas($db, $anterior);
    throw new LogicException('A alteração de valor deveria exigir nova confirmação.');
} catch (InvalidArgumentException $expected) {
    expect($pendentes() === 3, 'O lote desatualizado não pode baixar parcelas.');
}

$falharAuditoria = 2;
try {
    financeiroQuitarSelecionadas($db, $conferencia());
    throw new LogicException('A falha de auditoria deveria reverter o lote.');
} catch (RuntimeException $expected) {
    expect($pendentes() === 3, 'O lote deve ser revertido por inteiro.');
    expect((int)$db->query('SELECT COUNT(*) FROM auditoria')->fetchColumn() === 0, 'A auditoria também deve ser revertida.');
}

$falharAuditoria = 0;
expect(financeiroQuitarSelecionadas($db, $conferencia()) === 2, 'Apenas as duas contas a pagar devem ser quitadas.');
expect($pendentes() === 1 && $_SESSION['financeiro_selecao'] === [3], 'A conta a receber deve permanecer em aberto e selecionada.');
expect((int)$db->query('SELECT COUNT(*) FROM auditoria')->fetchColumn() === 2, 'Cada baixa deve ser auditada.');
echo "PASS: baixa em lote, confirmação atualizada, rollback e preservação das entradas.\n";
