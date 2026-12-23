<?php
/**
 * Rastreabilidade de material: lançar, editar, excluir, exportar e importar.
 * Uso: php tests/rastreabilidade_test.php [caminho/da/planilha-antiga.xlsx]
 */
require_once __DIR__ . '/../admin/_rastreabilidade.php';

function expect(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }

function rastBancoTeste(): PDO {
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec("CREATE TABLE rastreabilidade_notas (id INTEGER PRIMARY KEY AUTOINCREMENT, data_entrada TEXT NULL, fornecedor TEXT NOT NULL DEFAULT '', cnpj TEXT NOT NULL DEFAULT '', nota_fiscal TEXT NOT NULL DEFAULT '', os TEXT NOT NULL DEFAULT '', romaneio TEXT NOT NULL DEFAULT '', responsavel TEXT NOT NULL DEFAULT '', aplicacao TEXT NOT NULL DEFAULT '', obs_nota TEXT NOT NULL DEFAULT '', created_by INTEGER NULL, created_at TEXT, updated_at TEXT)");
    $db->exec("CREATE TABLE rastreabilidade_itens (id INTEGER PRIMARY KEY AUTOINCREMENT, nota_id INTEGER NOT NULL REFERENCES rastreabilidade_notas(id) ON DELETE CASCADE, ordem INTEGER NOT NULL DEFAULT 0, codigo TEXT NOT NULL DEFAULT '', descricao TEXT NOT NULL, qtd_recebida TEXT NOT NULL DEFAULT '', quantidade NUMERIC NULL, unidade TEXT NOT NULL DEFAULT '', os TEXT NOT NULL DEFAULT '', romaneio TEXT NOT NULL DEFAULT '', certificado TEXT NOT NULL DEFAULT '', lote TEXT NOT NULL DEFAULT '', corrida TEXT NOT NULL DEFAULT '', observacoes TEXT NOT NULL DEFAULT '')");
    rastSchema($db);
    return $db;
}

// Números no formato brasileiro
expect(rastNumero('1.234,5') === '1234.500' && rastNumero('645.92') === '645.920' && rastNumero('-') === null && rastNumero('') === null, 'Conversão de números.');
expect(rastNumeroTela('645.920') === '645,92' && rastNumeroTela('10.000') === '10' && rastNumeroTela('2304.000') === '2.304', 'Número na tela.');
try { rastNumero('abc'); expect(false, 'Texto não pode virar quantidade.'); } catch (InvalidArgumentException $e) {}

$db = rastBancoTeste();
$post = [
    'data_entrada' => '2026-12-14', 'fornecedor' => 'tcm ', 'cnpj' => '47.065.540/0001-17', 'nota_fiscal' => '50109',
    'os' => 'OS 2601', 'romaneio' => 'ROM. 589/26', 'responsavel' => 'ROBERT', 'aplicacao' => 'INDUSTRIALIZAÇÃO',
    'item_id' => ['0', '0', '0', '0'],
    'item_descricao' => ["CHAPA 3/4'' X 2500 X 6000", 'VIGA U6', '', 'TINTA'],
    'item_qtd_recebida' => ['1', '8', '', '20L'],
    'item_quantidade' => ['2.304,5', '645,92', '', ''],
    'item_unidade' => ['kg', 'KG', 'KG', 'gl'],
    'item_os' => ['OS 2601', 'OS 2609', '', ''],
    'item_romaneio' => ['', '', '', ''],
    'item_certificado' => ['N/A', '123', '', ''], 'item_lote' => ['', '', '', ''], 'item_corrida' => ['', '', '', ''], 'item_observacoes' => ['', '', '', 'cor cinza'],
];
$post['obs_nota'] = 'CONFERIR PESO';
[$nota, $itens] = rastNotaDoFormulario($post);
expect($nota['fornecedor'] === 'TCM' && count($itens) === 3, 'Linha vazia (só com unidade padrão) é ignorada e fornecedor vai em maiúsculas.');
expect($itens[0]['os'] === '' && $itens[1]['os'] === 'OS 2609', 'OS igual à da nota fica herdada; diferente fica no item.');
$id = rastSalvarNota($db, 0, $nota, $itens, 1);
expect($db->query('SELECT obs_nota FROM rastreabilidade_notas')->fetchColumn() === 'CONFERIR PESO', 'Salva a observação da nota.');
$codigos = $db->query('SELECT codigo FROM rastreabilidade_itens ORDER BY ordem')->fetchAll(PDO::FETCH_COLUMN);
expect($codigos === ['AX - 0001', 'AX - 0002', 'AX - 0003'], 'Códigos AX em sequência: ' . implode(',', $codigos));

try { rastNotaDoFormulario(array_merge($post, ['fornecedor' => ''])); expect(false, 'Fornecedor é obrigatório.'); } catch (InvalidArgumentException $e) {}
try { rastNotaDoFormulario(array_merge($post, ['item_descricao' => ['', '', '', ''], 'item_qtd_recebida' => ['5', '', '', '']])); expect(false, 'Item sem descrição deve dar erro.'); } catch (InvalidArgumentException $e) { expect(str_contains($e->getMessage(), 'descrição'), 'Mensagem fala da descrição.'); }

// Editar: tira o 2º item, muda o 1º e acrescenta um novo → novo código continua a sequência.
$ids = $db->query('SELECT id FROM rastreabilidade_itens ORDER BY ordem')->fetchAll(PDO::FETCH_COLUMN);
$reabrir = fn() => rastNotaParaFormulario($db->query('SELECT * FROM rastreabilidade_notas WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC));
expect($reabrir()['obs_nota'] === 'CONFERIR PESO', 'Carrega a observação ao abrir a edição.');
$soObs = array_merge($post, $reabrir(), [
    'item_id' => [(string)$ids[0], (string)$ids[1], '0', (string)$ids[2]],
    'obs_nota' => 'PESO CONFERIDO',
]);
[$nota, $itens] = rastNotaDoFormulario($soObs);
rastSalvarNota($db, $id, $nota, $itens, 1);
expect($reabrir()['obs_nota'] === 'PESO CONFERIDO', 'Reabre com a observação alterada.');
$edit = array_merge($post, $reabrir(), [
    'item_id' => [(string)$ids[0], (string)$ids[2], '0'],
    'item_descricao' => ["CHAPA 3/4'' X 2500 X 6000 (corrigida)", 'TINTA', 'BARRA CHATA'],
    'item_qtd_recebida' => ['1', '20L', '2'], 'item_quantidade' => ['2304', '', '44,72'], 'item_unidade' => ['KG', 'GL', 'KG'],
    'item_os' => ['', '', ''], 'item_romaneio' => ['', '', 'ROM 1'], 'item_certificado' => ['', '', ''], 'item_lote' => ['', '', ''], 'item_corrida' => ['', '', ''], 'item_observacoes' => ['', '', ''],
]);
[$nota, $itens] = rastNotaDoFormulario($edit);
rastSalvarNota($db, $id, $nota, $itens, 1);
expect($reabrir()['obs_nota'] === 'PESO CONFERIDO', 'Editar materiais preserva a observação da nota.');
$linhas = $db->query('SELECT codigo, descricao, quantidade FROM rastreabilidade_itens ORDER BY ordem')->fetchAll();
expect(array_column($linhas, 'codigo') === ['AX - 0001', 'AX - 0003', 'AX - 0004'], 'Editar mantém códigos e o novo item pega o próximo: ' . implode(',', array_column($linhas, 'codigo')));
expect(str_contains($linhas[0]['descricao'], 'corrigida') && (float)$linhas[2]['quantidade'] === 44.72, 'Edição gravada.');

// Segunda nota e exportação → importação de volta num banco vazio.
[$n2, $i2] = rastNotaDoFormulario(array_merge($post, ['data_entrada' => '2026-12-15', 'fornecedor' => 'IMIC', 'nota_fiscal' => '777', 'item_os' => ['', '', '', '']]));
rastSalvarNota($db, 0, $n2, $i2, 1);
$notas = $db->query('SELECT * FROM rastreabilidade_notas ORDER BY data_entrada, id')->fetchAll();
$xlsx = rastExcelConteudo($notas, rastItensDasNotas($db, $notas));
$arquivo = tempnam(sys_get_temp_dir(), 'rast') . '.xlsx';
file_put_contents($arquivo, $xlsx);
$lido = rastLerPlanilha($arquivo);
expect(count($lido['grupos']) === 2 && $lido['itens'] === 6 && !$lido['avisos'], 'Excel exportado precisa ser lido de volta: ' . json_encode([count($lido['grupos']), $lido['itens'], $lido['avisos']]));
$outro = rastBancoTeste();
$r = rastImportar($outro, $lido, 1);
expect($r === ['notas' => 2, 'itens' => 6, 'pulados' => 0], 'Importação do export: ' . json_encode($r));
$ida = $db->query('SELECT n.data_entrada, n.fornecedor, n.nota_fiscal, i.codigo, i.descricao, i.qtd_recebida, i.quantidade, i.unidade FROM rastreabilidade_itens i JOIN rastreabilidade_notas n ON n.id=i.nota_id ORDER BY i.codigo')->fetchAll();
$volta = $outro->query('SELECT n.data_entrada, n.fornecedor, n.nota_fiscal, i.codigo, i.descricao, i.qtd_recebida, i.quantidade, i.unidade FROM rastreabilidade_itens i JOIN rastreabilidade_notas n ON n.id=i.nota_id ORDER BY i.codigo')->fetchAll();
$norm = fn($rows) => array_map(fn($r) => array_merge($r, ['quantidade' => $r['quantidade'] === null ? null : (float)$r['quantidade']]), $rows);
expect($norm($ida) === $norm($volta), 'Dados iguais depois de exportar e importar.');
$r = rastImportar($outro, $lido, 1);
expect($r === ['notas' => 0, 'itens' => 0, 'pulados' => 6], 'Reimportar não duplica: ' . json_encode($r));
unlink($arquivo);

// Excluir apaga a nota e os itens.
rastExcluirNota($db, $id);
expect((int)$db->query('SELECT COUNT(*) FROM rastreabilidade_itens')->fetchColumn() === 3, 'Excluir nota apaga só os itens dela.');

// Filtros
[$w, $a] = rastWhere(rastFiltros(['q' => 'VIGA', 'fornecedor' => 'IMIC']));
$s = $db->prepare("SELECT COUNT(*) FROM rastreabilidade_notas n $w"); $s->execute($a);
expect((int)$s->fetchColumn() === 1, 'Busca por material dentro da nota.');

// Planilha antiga do Robert (opcional)
if (!empty($argv[1])) {
    $lido = rastLerPlanilha($argv[1]);
    $banco = rastBancoTeste();
    $r = rastImportar($banco, $lido, 1);
    echo 'Planilha antiga: ' . count($lido['grupos']) . ' notas, ' . $lido['itens'] . " itens lidos\n";
    echo 'Importados: ' . json_encode($r) . "\n";
    echo 'Avisos (' . count($lido['avisos']) . "):\n  " . implode("\n  ", array_slice($lido['avisos'], 0, 20)) . "\n";
    echo 'Próximo código: ' . rastCodigo(rastProximoCodigo($banco)) . "\n";
    $kg = $banco->query("SELECT SUM(quantidade) FROM rastreabilidade_itens WHERE UPPER(TRIM(unidade))='KG'")->fetchColumn();
    echo 'Total KG: ' . $kg . "\n";
    foreach ($banco->query('SELECT n.data_entrada, n.fornecedor, n.nota_fiscal, n.os, n.romaneio, COUNT(i.id) itens FROM rastreabilidade_notas n JOIN rastreabilidade_itens i ON i.nota_id=n.id GROUP BY n.id ORDER BY n.id LIMIT 4') as $l) echo '  ' . json_encode($l, JSON_UNESCAPED_UNICODE) . "\n";
    $r2 = rastImportar($banco, $lido, 1);
    expect($r2['itens'] === 0, 'Reimportar a planilha antiga não duplica.');
}
echo "OK rastreabilidade\n";
