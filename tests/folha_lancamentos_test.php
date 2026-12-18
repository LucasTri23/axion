<?php
require_once __DIR__ . '/../admin/_financeiro_email.php';

function expect(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function auditLog(string $acao, string $tabela, int $id, array $detalhes = []): void {}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->sqliteCreateFunction('DATE_FORMAT', static fn($d, $f) => $d === null ? null : substr($d, 0, 7), 2);
$db->exec("CREATE TABLE centro_funcionarios (id INTEGER PRIMARY KEY, nome TEXT, pix_chave TEXT DEFAULT '', ativo INTEGER DEFAULT 1);
CREATE TABLE centro_folha_periodos (id INTEGER PRIMARY KEY, data_periodo TEXT, competencia TEXT, tipo TEXT);
CREATE TABLE centro_folha_pagamentos (id INTEGER PRIMARY KEY, periodo_id INT, funcionario_id INT, valor DECIMAL, vale_transporte DECIMAL DEFAULT 0,
  observacao TEXT DEFAULT '', situacao_pagamento TEXT DEFAULT 'a_confirmar', valor_pago DECIMAL NULL, data_pagamento TEXT NULL);
CREATE TABLE centro_lancamentos (id INTEGER PRIMARY KEY, tipo TEXT, descricao TEXT, cliente_fornecedor TEXT, os TEXT, nfe TEXT, parcela TEXT,
  centro TEXT, data_lancamento TEXT, vencimento TEXT, valor_entrada DECIMAL, valor_saida DECIMAL, situacao TEXT, observacao TEXT);
CREATE TABLE centro_folha_lancamentos (pagamento_id INTEGER PRIMARY KEY, lancamento_id INT UNIQUE);
INSERT INTO centro_funcionarios (id, nome, ativo) VALUES (1, 'Lucas Melo', 1), (2, 'Fulano', 1), (3, 'Inativo', 0);");

// Sem valor preenchido não lança nada.
try { folhaLancamentoItens(['1' => '', '2' => ''], []); throw new LogicException('Formulário vazio aceito.'); }
catch (InvalidArgumentException $expected) {}

$itens = folhaLancamentoItens(['1' => '1800.50', '2' => ''], ['1' => 'Descontei R$ 200 do empréstimo']);
expect(array_keys($itens) === [1] && $itens[1]['centavos'] === 180050, 'Só quem tem valor entra no lançamento.');

$criados = folhaLancarMes($db, '2026-12', '2027-01-07', $itens, '2026-12-18');
$conta = $db->query("SELECT * FROM centro_lancamentos WHERE id={$criados[0]}")->fetch();
expect($conta['tipo'] === 'SAIDA' && (float)$conta['valor_saida'] === 1800.5 && $conta['situacao'] === '', 'A conta a pagar deve cair em aberto no fluxo.');
expect($conta['cliente_fornecedor'] === 'Lucas Melo' && $conta['descricao'] === 'Salário 12/2026' && $conta['vencimento'] === '2027-01-07', 'Descrição, nome e vencimento.');
expect($conta['observacao'] === 'Descontei R$ 200 do empréstimo', 'A observação vai para o fluxo.');
$pg = $db->query('SELECT * FROM centro_folha_pagamentos')->fetch();
expect($pg['situacao_pagamento'] === 'pendente' && $pg['observacao'] === 'Descontei R$ 200 do empréstimo', 'O pagamento fica no histórico da folha.');

// Fluxo → folha: marcar a conta como paga quita a folha; reabrir volta para pendente.
financeiroAgendarBaixa($db, $conta, array_replace($conta, ['situacao' => 'OK']));
$pg = $db->query('SELECT * FROM centro_folha_pagamentos')->fetch();
expect($pg['situacao_pagamento'] === 'pago' && (float)$pg['valor_pago'] === 1800.5 && $pg['data_pagamento'] !== null, 'Pagar no fluxo quita a folha.');
financeiroAgendarBaixa($db, array_replace($conta, ['situacao' => 'OK']), $conta);
$pg = $db->query('SELECT * FROM centro_folha_pagamentos')->fetch();
expect($pg['situacao_pagamento'] === 'pendente' && $pg['data_pagamento'] === null, 'Reabrir no fluxo reabre a folha.');

// Folha → fluxo.
folhaSincronizarParaFluxo($db, (int)$pg['id'], true);
expect($db->query("SELECT situacao FROM centro_lancamentos WHERE id={$criados[0]}")->fetchColumn() === 'OK', 'Pagar na folha quita a conta.');

// Funcionário inativo não pode ser lançado.
try { folhaLancarMes($db, '2026-12', '2027-01-07', [3 => ['centavos' => 100, 'observacao' => '']], '2026-12-18'); throw new LogicException('Inativo aceito.'); }
catch (InvalidArgumentException $expected) {}
expect((int)$db->query('SELECT COUNT(*) FROM centro_lancamentos')->fetchColumn() === 1, 'Erro não deixa lançamento pela metade.');

// Contas sem vínculo com a folha não são afetadas.
financeiroAgendarBaixa($db, ['id' => 999, 'tipo' => 'SAIDA', 'situacao' => ''], ['tipo' => 'SAIDA', 'situacao' => 'OK']);
echo "PASS: lançamento mensal no fluxo, observação, histórico e sincronização nos dois sentidos.\n";
