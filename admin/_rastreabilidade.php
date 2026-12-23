<?php
/**
 * Rastreabilidade de material de terceiros: notas fiscais de material que os
 * clientes mandam para a Axion e os itens de cada nota (código interno AX - 0000).
 * Cada nota ganha uma cor diferente na tela e no Excel, como na planilha do Robert.
 */
require_once __DIR__ . '/_producao_xlsx.php';

const RAST_LIMITES = [
    'fornecedor' => 150, 'cnpj' => 30, 'nota_fiscal' => 50, 'os' => 50, 'romaneio' => 80,
    'obs_nota' => 255,
    'responsavel' => 80, 'aplicacao' => 80, 'descricao' => 255, 'qtd_recebida' => 30,
    'unidade' => 20, 'certificado' => 100, 'lote' => 100, 'corrida' => 100, 'observacoes' => 255,
];
const RAST_ROTULOS = [
    'fornecedor' => 'fornecedor', 'cnpj' => 'CNPJ/CPF', 'nota_fiscal' => 'nota fiscal', 'os' => 'OS',
    'obs_nota' => 'observações da nota',
    'romaneio' => 'romaneio', 'responsavel' => 'responsável', 'aplicacao' => 'aplicação',
    'descricao' => 'descrição', 'qtd_recebida' => 'quantidade recebida', 'unidade' => 'unidade',
    'certificado' => 'certificado', 'lote' => 'lote', 'corrida' => 'corrida', 'observacoes' => 'observações',
];
const RAST_CAMPOS_NOTA = ['fornecedor', 'cnpj', 'nota_fiscal', 'os', 'romaneio', 'responsavel', 'aplicacao', 'obs_nota'];
const RAST_CAMPOS_ITEM = ['descricao', 'qtd_recebida', 'unidade', 'os', 'romaneio', 'certificado', 'lote', 'corrida', 'observacoes'];
/** Tons que se alternam de uma nota para a outra (tela e Excel). */
const RAST_CORES = ['DDEBF7', 'FCE4D6', 'E2EFDA', 'FFF2CC', 'EDE1F5', 'D9F2F2', 'F8DCE4', 'E7E6E6'];
const RAST_MAX_ITENS = 300;

function rastSchema(PDO $db): void {
    static $pronto = false;
    if ($pronto) return;
    $pronto = true;
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return; // testes criam as tabelas
    $engine = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS rastreabilidade_notas (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        data_entrada DATE NULL,
        fornecedor VARCHAR(150) NOT NULL DEFAULT '',
        cnpj VARCHAR(30) NOT NULL DEFAULT '',
        nota_fiscal VARCHAR(50) NOT NULL DEFAULT '',
        os VARCHAR(50) NOT NULL DEFAULT '',
        romaneio VARCHAR(80) NOT NULL DEFAULT '',
        responsavel VARCHAR(80) NOT NULL DEFAULT '',
        aplicacao VARCHAR(80) NOT NULL DEFAULT '',
        obs_nota VARCHAR(255) NOT NULL DEFAULT '',
        created_by INT UNSIGNED NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (data_entrada), INDEX (nota_fiscal), INDEX (fornecedor)
    )$engine");
    if (!$db->query("SHOW COLUMNS FROM rastreabilidade_notas WHERE Field = 'obs_nota'")->fetch()) {
        $db->exec("ALTER TABLE rastreabilidade_notas ADD COLUMN obs_nota VARCHAR(255) NOT NULL DEFAULT ''");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS rastreabilidade_itens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nota_id INT UNSIGNED NOT NULL,
        ordem SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        codigo VARCHAR(20) NOT NULL DEFAULT '',
        descricao VARCHAR(255) NOT NULL,
        qtd_recebida VARCHAR(30) NOT NULL DEFAULT '',
        quantidade DECIMAL(14,3) NULL,
        unidade VARCHAR(20) NOT NULL DEFAULT '',
        os VARCHAR(50) NOT NULL DEFAULT '',
        romaneio VARCHAR(80) NOT NULL DEFAULT '',
        certificado VARCHAR(100) NOT NULL DEFAULT '',
        lote VARCHAR(100) NOT NULL DEFAULT '',
        corrida VARCHAR(100) NOT NULL DEFAULT '',
        observacoes VARCHAR(255) NOT NULL DEFAULT '',
        INDEX (nota_id), INDEX (codigo),
        FOREIGN KEY (nota_id) REFERENCES rastreabilidade_notas(id) ON DELETE CASCADE
    )$engine");
}

/** Texto de um campo: espaços normalizados e limite de tamanho. */
function rastTexto($valor, string $campo): string {
    $valor = is_scalar($valor) ? (string)$valor : '';
    $valor = trim((string)preg_replace('/\s+/u', ' ', $valor));
    $max = RAST_LIMITES[$campo] ?? 255;
    if (mb_strlen($valor) > $max) {
        throw new InvalidArgumentException('O campo ' . (RAST_ROTULOS[$campo] ?? $campo) . ' passa de ' . $max . ' caracteres.');
    }
    return $valor;
}

/** Quantidade/peso: aceita 1.234,5 · 1234,5 · 1234.5; vazio ou "-" vira nulo. */
function rastNumero($valor): ?string {
    $original = trim(is_scalar($valor) ? (string)$valor : '');
    if ($original === '' || $original === '-') return null;
    $v = str_replace(' ', '', $original);
    if (str_contains($v, ',')) $v = str_replace(['.', ','], ['', '.'], $v);
    if (!is_numeric($v) || abs((float)$v) >= 1e11) {
        throw new InvalidArgumentException('Quantidade inválida: "' . $original . '". Use só números, ex.: 1234,5');
    }
    return number_format((float)$v, 3, '.', '');
}

/** Mostra número sem zeros sobrando: 645.920 → 645,92 */
function rastNumeroTela($valor): string {
    if ($valor === null || $valor === '') return '';
    $texto = number_format((float)$valor, 3, ',', '.');
    return rtrim(rtrim($texto, '0'), ',');
}

function rastCodigo(int $n): string {
    return 'AX - ' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

/** Próximo número do código interno (maior AX existente + 1). */
function rastProximoCodigo(PDO $db): int {
    $maior = 0;
    foreach ($db->query("SELECT codigo FROM rastreabilidade_itens WHERE codigo <> ''") as $linha) {
        if (preg_match('/(\d+)\s*$/', (string)$linha['codigo'], $m)) $maior = max($maior, (int)$m[1]);
    }
    return $maior + 1;
}

function rastNotaParaFormulario(array $dados): array {
    $nota = [];
    foreach (['data_entrada', ...RAST_CAMPOS_NOTA] as $campo) {
        $nota[$campo] = is_string($dados[$campo] ?? null) ? $dados[$campo] : '';
    }
    return $nota;
}

/**
 * Valida o formulário "Lançar nota" e devolve [nota, itens].
 * Itens chegam como listas paralelas: item_descricao[], item_quantidade[]…
 */
function rastNotaDoFormulario(array $in): array {
    $lista = fn(string $k): array => is_array($in[$k] ?? null) ? array_values($in[$k]) : [];
    $data = trim(is_string($in['data_entrada'] ?? null) ? $in['data_entrada'] : '');
    if ($data === '') throw new InvalidArgumentException('Informe a data de entrada da nota.');
    try { $nota = ['data_entrada' => prodData($data, true)]; }
    catch (InvalidArgumentException $e) { throw new InvalidArgumentException('Data de entrada inválida.'); }
    foreach (RAST_CAMPOS_NOTA as $campo) $nota[$campo] = rastTexto($in[$campo] ?? '', $campo);
    if ($nota['fornecedor'] === '') throw new InvalidArgumentException('Informe o fornecedor (quem mandou o material).');
    $nota['fornecedor'] = mb_strtoupper($nota['fornecedor']);

    $ids = $lista('item_id');
    $colunas = ['quantidade' => $lista('item_quantidade')];
    foreach (RAST_CAMPOS_ITEM as $campo) $colunas[$campo] = $lista('item_' . $campo);
    $itens = [];
    foreach ($colunas['descricao'] as $i => $_) {
        $item = ['id' => (int)($ids[$i] ?? 0)];
        foreach (RAST_CAMPOS_ITEM as $campo) $item[$campo] = rastTexto($colunas[$campo][$i] ?? '', $campo);
        $quantidade = $colunas['quantidade'][$i] ?? '';
        $preenchido = trim(is_scalar($quantidade) ? (string)$quantidade : '') !== '';
        // A unidade já vem com "KG" nas linhas em branco: sozinha ela não conta.
        foreach (RAST_CAMPOS_ITEM as $campo) if ($campo !== 'unidade') $preenchido = $preenchido || $item[$campo] !== '';
        if (!$preenchido) continue;
        $linha = count($itens) + 1;
        if ($item['descricao'] === '') throw new InvalidArgumentException('Material ' . $linha . ': escreva a descrição.');
        try { $item['quantidade'] = rastNumero($quantidade); }
        catch (InvalidArgumentException $e) { throw new InvalidArgumentException('Material ' . $linha . ': ' . $e->getMessage()); }
        $item['unidade'] = mb_strtoupper($item['unidade']);
        // OS/romaneio iguais aos da nota ficam em branco: o item herda da nota.
        foreach (['os', 'romaneio'] as $campo) if ($item[$campo] === $nota[$campo]) $item[$campo] = '';
        $itens[] = $item;
    }
    if (!$itens) throw new InvalidArgumentException('Inclua pelo menos um material da nota.');
    if (count($itens) > RAST_MAX_ITENS) throw new InvalidArgumentException('Uma nota pode ter no máximo ' . RAST_MAX_ITENS . ' materiais.');
    return [$nota, $itens];
}

/** FOR UPDATE só no MySQL (os testes usam SQLite). */
function rastParaAtualizar(PDO $db): string {
    return $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
}

function rastTravar(PDO $db): void {
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return;
    if (!(int)$db->query("SELECT GET_LOCK('axion_rastreabilidade', 10)")->fetchColumn()) {
        throw new RuntimeException('Outro lançamento está sendo salvo agora. Tente de novo em instantes.');
    }
}
function rastDestravar(PDO $db): void {
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return;
    try { $db->query("SELECT RELEASE_LOCK('axion_rastreabilidade')"); } catch (PDOException $e) { /* a conexão já liberou */ }
}

/** Grava a nota (nova ou editada). Itens novos recebem o próximo código AX. */
function rastSalvarNota(PDO $db, int $id, array $nota, array $itens, ?int $userId): int {
    rastTravar($db);
    $db->beginTransaction();
    try {
        $existentes = [];
        if ($id) {
            $s = $db->prepare('SELECT * FROM rastreabilidade_notas WHERE id = ?' . rastParaAtualizar($db));
            $s->execute([$id]);
            $antiga = $s->fetch(PDO::FETCH_ASSOC);
            if (!$antiga) throw new InvalidArgumentException('Nota não encontrada. Ela pode ter sido excluída.');
            $s = $db->prepare('SELECT * FROM rastreabilidade_itens WHERE nota_id = ?');
            $s->execute([$id]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $linha) $existentes[(int)$linha['id']] = $linha;
            if (function_exists('auditLog')) auditLog('update', 'rastreabilidade_notas', $id, ['nota' => $antiga, 'itens' => array_values($existentes)]);
            $db->prepare('UPDATE rastreabilidade_notas SET data_entrada=?, fornecedor=?, cnpj=?, nota_fiscal=?, os=?, romaneio=?, responsavel=?, aplicacao=?, obs_nota=? WHERE id=?')
               ->execute([$nota['data_entrada'], $nota['fornecedor'], $nota['cnpj'], $nota['nota_fiscal'], $nota['os'], $nota['romaneio'], $nota['responsavel'], $nota['aplicacao'], $nota['obs_nota'], $id]);
        } else {
            $db->prepare('INSERT INTO rastreabilidade_notas (data_entrada, fornecedor, cnpj, nota_fiscal, os, romaneio, responsavel, aplicacao, obs_nota, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)')
               ->execute([$nota['data_entrada'], $nota['fornecedor'], $nota['cnpj'], $nota['nota_fiscal'], $nota['os'], $nota['romaneio'], $nota['responsavel'], $nota['aplicacao'], $nota['obs_nota'], $userId]);
            $id = (int)$db->lastInsertId();
        }
        $proximo = rastProximoCodigo($db);
        $manter = [];
        $atualizar = $db->prepare('UPDATE rastreabilidade_itens SET ordem=?, descricao=?, qtd_recebida=?, quantidade=?, unidade=?, os=?, romaneio=?, certificado=?, lote=?, corrida=?, observacoes=? WHERE id=? AND nota_id=?');
        $inserir = $db->prepare('INSERT INTO rastreabilidade_itens (nota_id, ordem, codigo, descricao, qtd_recebida, quantidade, unidade, os, romaneio, certificado, lote, corrida, observacoes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($itens as $ordem => $item) {
            $valores = [$item['descricao'], $item['qtd_recebida'], $item['quantidade'], $item['unidade'], $item['os'], $item['romaneio'], $item['certificado'], $item['lote'], $item['corrida'], $item['observacoes']];
            if ($item['id'] && isset($existentes[$item['id']])) {
                $atualizar->execute([$ordem, ...$valores, $item['id'], $id]);
                $manter[$item['id']] = true;
            } else {
                $inserir->execute([$id, $ordem, rastCodigo($proximo++), ...$valores]);
            }
        }
        $apagar = $db->prepare('DELETE FROM rastreabilidade_itens WHERE id = ? AND nota_id = ?');
        foreach (array_keys($existentes) as $itemId) if (!isset($manter[$itemId])) $apagar->execute([$itemId, $id]);
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    } finally {
        rastDestravar($db);
    }
}

function rastExcluirNota(PDO $db, int $id): void {
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT * FROM rastreabilidade_notas WHERE id = ?' . rastParaAtualizar($db));
        $s->execute([$id]);
        $nota = $s->fetch(PDO::FETCH_ASSOC);
        if (!$nota) throw new InvalidArgumentException('Nota não encontrada.');
        $s = $db->prepare('SELECT * FROM rastreabilidade_itens WHERE nota_id = ?');
        $s->execute([$id]);
        if (function_exists('auditLog')) auditLog('delete', 'rastreabilidade_notas', $id, ['nota' => $nota, 'itens' => $s->fetchAll(PDO::FETCH_ASSOC)]);
        $db->prepare('DELETE FROM rastreabilidade_itens WHERE nota_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM rastreabilidade_notas WHERE id = ?')->execute([$id]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/* ── Importar a planilha antiga (Controle_Rastreabilidade_Material_Terceiro.xlsx) ── */

const RAST_CABECALHOS = [
    'DATADEENTRADA' => 'data', 'DATAENTRADA' => 'data', 'DATA' => 'data',
    'FORNECEDOR' => 'fornecedor', 'CLIENTE' => 'fornecedor',
    'CNPJCPF' => 'cnpj', 'CNPJ' => 'cnpj', 'CPFCNPJ' => 'cnpj',
    'NOTAFISCAL' => 'nota_fiscal', 'NF' => 'nota_fiscal', 'NFE' => 'nota_fiscal',
    'DESCRICAODOMATERIAL' => 'descricao', 'DESCRICAO' => 'descricao', 'MATERIAL' => 'descricao',
    'CODIGOINTERNO' => 'codigo', 'CODIGO' => 'codigo',
    'QUANTIDADERECEBIDA' => 'qtd_recebida', 'QTDRECEBIDA' => 'qtd_recebida',
    'QUANTIDADE' => 'quantidade', 'PESO' => 'quantidade', 'QTD' => 'quantidade',
    'UNIDADE' => 'unidade', 'UN' => 'unidade', 'UND' => 'unidade',
    'OS' => 'os', 'ROMANEIO' => 'romaneio',
    'RESPONSAVELPELORECEBIMENTO' => 'responsavel', 'RESPONSAVEL' => 'responsavel',
    'APLICACAO' => 'aplicacao', 'CERTIFICADO' => 'certificado', 'LOTE' => 'lote', 'CORRIDA' => 'corrida',
    'OBSERVACOES' => 'observacoes', 'OBSERVACAO' => 'observacoes', 'OBS' => 'observacoes',
];

/** Lê a planilha e devolve as notas agrupadas (data + fornecedor + nota fiscal). */
function rastLerPlanilha(string $arquivo): array {
    foreach (['ZipArchive', 'XMLReader', 'SimpleXMLElement'] as $classe) {
        if (!class_exists($classe)) throw new InvalidArgumentException('A hospedagem precisa das extensões ZIP e XML do PHP para ler a planilha.');
    }
    $zip = new ZipArchive();
    if ($zip->open($arquivo) !== true) throw new InvalidArgumentException('Envie um arquivo .xlsx válido.');
    try {
        $rels = prodXml((string)$zip->getFromName('xl/_rels/workbook.xml.rels'));
        $book = prodXml((string)$zip->getFromName('xl/workbook.xml'));
        $alvos = [];
        foreach ($rels->xpath('//*[local-name()="Relationship"]') as $rel) {
            if (str_ends_with((string)$rel['Type'], '/worksheet')) $alvos[(string)$rel['Id']] = (string)$rel['Target'];
        }
        $aba = null;
        foreach ($book->xpath('//*[local-name()="sheet"]') as $sheet) {
            $id = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (!isset($alvos[$id])) continue;
            $caminho = str_starts_with($alvos[$id], '/') ? ltrim($alvos[$id], '/') : 'xl/' . $alvos[$id];
            if (!str_contains($caminho, '..')) { $aba = $caminho; break; }
        }
        if (!$aba) throw new InvalidArgumentException('Nenhuma aba encontrada na planilha.');
        $textos = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            foreach (prodXlsxStream($zip, 'xl/sharedStrings.xml') as $si) {
                $t = '';
                foreach ($si->xpath('.//*[local-name()="t"]') as $parte) $t .= (string)$parte;
                $textos[] = $t;
            }
        }
        $mapa = [];
        $grupos = [];
        $avisos = [];
        $total = 0;
        foreach (prodXlsxStream($zip, $aba) as $row) {
            $linha = (int)$row['r'];
            $celulas = [];
            foreach ($row->xpath('./*[local-name()="c"]') as $c) {
                $col = preg_replace('/\d/', '', (string)$c['r']);
                $v = $c->xpath('./*[local-name()="v"]');
                $valor = $v ? (string)$v[0] : '';
                if ((string)$c['t'] === 's') $valor = $textos[(int)$valor] ?? '';
                if ((string)$c['t'] === 'inlineStr') { $valor = ''; foreach ($c->xpath('.//*[local-name()="t"]') as $t) $valor .= (string)$t; }
                if ((string)$c['t'] === 'e') $valor = '';
                if (trim($valor) !== '') $celulas[$col] = trim($valor);
            }
            if (!$mapa) {
                $achados = [];
                foreach ($celulas as $col => $valor) {
                    $chave = RAST_CABECALHOS[prodCabecalho($valor)] ?? null;
                    if ($chave && !in_array($chave, $achados, true)) $achados[$col] = $chave;
                }
                if (in_array('descricao', $achados, true) && (in_array('nota_fiscal', $achados, true) || in_array('codigo', $achados, true))) $mapa = $achados;
                continue;
            }
            $d = [];
            foreach ($mapa as $col => $campo) {
                $valor = $celulas[$col] ?? '';
                $d[$campo] = $valor === '-' ? '' : $valor;
            }
            if (($d['descricao'] ?? '') === '') continue;
            try {
                $data = null;
                try { $data = prodXlsxData($d['data'] ?? ''); }
                catch (InvalidArgumentException $e) { $avisos[] = 'Linha ' . $linha . ': data "' . ($d['data'] ?? '') . '" inválida, ficou em branco.'; }
                $nota = ['data_entrada' => $data];
                foreach (RAST_CAMPOS_NOTA as $campo) $nota[$campo] = rastTexto($d[$campo] ?? '', $campo);
                $nota['fornecedor'] = mb_strtoupper($nota['fornecedor']);
                $item = ['codigo' => mb_substr(rastTexto($d['codigo'] ?? '', 'descricao'), 0, 20)];
                foreach (RAST_CAMPOS_ITEM as $campo) $item[$campo] = rastTexto($d[$campo] ?? '', $campo);
                // 8.5999999999999993E-2 (como o Excel grava) vira 0.086
                if (is_numeric($item['qtd_recebida'])) $item['qtd_recebida'] = rtrim(rtrim(number_format((float)$item['qtd_recebida'], 3, '.', ''), '0'), '.');
                try { $item['quantidade'] = rastNumero($d['quantidade'] ?? ''); }
                catch (InvalidArgumentException $e) {
                    $item['quantidade'] = null;
                    $avisos[] = 'Linha ' . $linha . ': quantidade "' . ($d['quantidade'] ?? '') . '" não é número, foi para observações.';
                    $item['observacoes'] = trim($item['observacoes'] . ' (qtd: ' . ($d['quantidade'] ?? '') . ')');
                }
                $item['unidade'] = mb_strtoupper($item['unidade']);
                $item['linha'] = $linha;
                $chave = ($data ?? '') . '|' . $nota['fornecedor'] . '|' . $nota['nota_fiscal'];
                $grupos[$chave] ??= ['nota' => $nota, 'itens' => []];
                $grupos[$chave]['itens'][] = $item;
                if (++$total > 20000) throw new InvalidArgumentException('Planilha grande demais (mais de 20.000 itens).');
            } catch (InvalidArgumentException $e) {
                $avisos[] = 'Linha ' . $linha . ': ' . $e->getMessage() . ' Linha ignorada.';
            }
            if (count($avisos) > 200) throw new InvalidArgumentException('Erros demais na planilha. Confira se é a planilha de rastreabilidade.');
        }
        if (!$mapa) throw new InvalidArgumentException('Não achei o cabeçalho. A planilha precisa das colunas "Descrição do Material" e "Nota Fiscal".');
        if (!$grupos) throw new InvalidArgumentException('Nenhum material preenchido na planilha.');
        // OS e romaneio da nota = o valor mais comum entre os itens; o item guarda só quando é diferente.
        foreach ($grupos as &$grupo) {
            foreach (['os', 'romaneio'] as $campo) {
                $contagem = array_count_values(array_map(fn($i) => $i[$campo], $grupo['itens']));
                arsort($contagem);
                $grupo['nota'][$campo] = (string)array_key_first($contagem);
                foreach ($grupo['itens'] as &$item) if ($item[$campo] === $grupo['nota'][$campo]) $item[$campo] = '';
                unset($item);
            }
        }
        unset($grupo);
        return ['grupos' => array_values($grupos), 'avisos' => $avisos, 'itens' => $total];
    } finally {
        $zip->close();
    }
}

/** Grava a planilha lida. Itens que já existem (mesmo código e descrição) são pulados. */
function rastImportar(PDO $db, array $lido, ?int $userId): array {
    rastTravar($db);
    $db->beginTransaction();
    try {
        $ja = [];
        foreach ($db->query('SELECT codigo, descricao FROM rastreabilidade_itens') as $linha) {
            $ja[mb_strtoupper($linha['codigo'] . '|' . $linha['descricao'])] = true;
        }
        $buscarNota = $db->prepare('SELECT id FROM rastreabilidade_notas WHERE (data_entrada = ? OR (data_entrada IS NULL AND ? IS NULL)) AND fornecedor = ? AND nota_fiscal = ? LIMIT 1');
        $criarNota = $db->prepare('INSERT INTO rastreabilidade_notas (data_entrada, fornecedor, cnpj, nota_fiscal, os, romaneio, responsavel, aplicacao, created_by) VALUES (?,?,?,?,?,?,?,?,?)');
        $criarItem = $db->prepare('INSERT INTO rastreabilidade_itens (nota_id, ordem, codigo, descricao, qtd_recebida, quantidade, unidade, os, romaneio, certificado, lote, corrida, observacoes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $proximo = rastProximoCodigo($db);
        foreach ($lido['grupos'] as $grupo) foreach ($grupo['itens'] as $item) {
            if (preg_match('/(\d+)\s*$/', $item['codigo'], $m)) $proximo = max($proximo, (int)$m[1] + 1);
        }
        $notas = 0; $itens = 0; $pulados = 0;
        $descricoesDaNota = $db->prepare('SELECT descricao FROM rastreabilidade_itens WHERE nota_id = ?');
        foreach ($lido['grupos'] as $grupo) {
            $n = $grupo['nota'];
            $buscarNota->execute([$n['data_entrada'], $n['data_entrada'], $n['fornecedor'], $n['nota_fiscal']]);
            $notaId = (int)$buscarNota->fetchColumn();
            // Sem código na planilha: já existe se a mesma nota tem um material com a mesma descrição.
            $naNota = [];
            if ($notaId) {
                $descricoesDaNota->execute([$notaId]);
                foreach ($descricoesDaNota->fetchAll(PDO::FETCH_COLUMN) as $d) $naNota[mb_strtoupper($d)] = true;
            }
            $novos = array_values(array_filter($grupo['itens'], fn($i) => $i['codigo'] === ''
                ? !isset($naNota[mb_strtoupper($i['descricao'])])
                : !isset($ja[mb_strtoupper($i['codigo'] . '|' . $i['descricao'])])));
            $pulados += count($grupo['itens']) - count($novos);
            if (!$novos) continue;
            if (!$notaId) {
                $criarNota->execute([$n['data_entrada'], $n['fornecedor'], $n['cnpj'], $n['nota_fiscal'], $n['os'], $n['romaneio'], $n['responsavel'], $n['aplicacao'], $userId]);
                $notaId = (int)$db->lastInsertId();
                $notas++;
            }
            foreach ($novos as $ordem => $i) {
                $codigo = $i['codigo'] !== '' ? $i['codigo'] : rastCodigo($proximo++);
                $criarItem->execute([$notaId, $ordem, $codigo, $i['descricao'], $i['qtd_recebida'], $i['quantidade'], $i['unidade'], $i['os'], $i['romaneio'], $i['certificado'], $i['lote'], $i['corrida'], $i['observacoes']]);
                $ja[mb_strtoupper($codigo . '|' . $i['descricao'])] = true;
                $itens++;
            }
        }
        $db->commit();
        return ['notas' => $notas, 'itens' => $itens, 'pulados' => $pulados];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    } finally {
        rastDestravar($db);
    }
}

/* ── Filtros e consulta ── */

function rastFiltros(array $get): array {
    $txt = fn(string $k, int $max) => mb_substr(trim(is_string($get[$k] ?? null) ? $get[$k] : ''), 0, $max);
    $data = function (string $k) use ($get): string {
        $v = is_string($get[$k] ?? null) ? $get[$k] : '';
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    };
    return ['q' => $txt('q', 100), 'fornecedor' => $txt('fornecedor', 150), 'os' => $txt('os', 50), 'de' => $data('de'), 'ate' => $data('ate')];
}

/** Monta o WHERE das notas: a nota aparece se ela ou algum item bate com a busca. */
function rastWhere(array $f): array {
    $where = []; $args = [];
    if ($f['fornecedor'] !== '') { $where[] = 'n.fornecedor = ?'; $args[] = $f['fornecedor']; }
    if ($f['de'] !== '') { $where[] = 'n.data_entrada >= ?'; $args[] = $f['de']; }
    if ($f['ate'] !== '') { $where[] = 'n.data_entrada <= ?'; $args[] = $f['ate']; }
    if ($f['os'] !== '') {
        $where[] = '(n.os LIKE ? OR EXISTS (SELECT 1 FROM rastreabilidade_itens i WHERE i.nota_id = n.id AND i.os LIKE ?))';
        array_push($args, '%' . $f['os'] . '%', '%' . $f['os'] . '%');
    }
    if ($f['q'] !== '') {
        $like = '%' . $f['q'] . '%';
        $where[] = '(n.fornecedor LIKE ? OR n.nota_fiscal LIKE ? OR n.cnpj LIKE ? OR n.romaneio LIKE ? OR n.aplicacao LIKE ? OR n.obs_nota LIKE ? OR EXISTS (SELECT 1 FROM rastreabilidade_itens i WHERE i.nota_id = n.id AND (i.descricao LIKE ? OR i.codigo LIKE ? OR i.certificado LIKE ? OR i.lote LIKE ? OR i.corrida LIKE ? OR i.romaneio LIKE ? OR i.observacoes LIKE ?)))';
        array_push($args, ...array_fill(0, 13, $like));
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $args];
}

/** Itens das notas, já com OS/romaneio herdados da nota quando vazios. */
function rastItensDasNotas(PDO $db, array $notas): array {
    if (!$notas) return [];
    $porId = [];
    foreach ($notas as $n) $porId[(int)$n['id']] = $n;
    $marcas = implode(',', array_fill(0, count($porId), '?'));
    $s = $db->prepare("SELECT * FROM rastreabilidade_itens WHERE nota_id IN ($marcas) ORDER BY nota_id, ordem, id");
    $s->execute(array_keys($porId));
    $itens = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $i) {
        $n = $porId[(int)$i['nota_id']];
        $i['os_efetiva'] = $i['os'] !== '' ? $i['os'] : $n['os'];
        $i['romaneio_efetivo'] = $i['romaneio'] !== '' ? $i['romaneio'] : $n['romaneio'];
        $itens[(int)$i['nota_id']][] = $i;
    }
    return $itens;
}

/* ── Exportar para Excel, com a cor de cada nota ── */

function rastExcel(string $nome, array $notas, array $itensPorNota): never {
    $corpo = rastExcelConteudo($notas, $itensPorNota);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nome . '.xlsx"');
    header('X-Content-Type-Options: nosniff');
    echo $corpo;
    exit;
}

/** Bytes do .xlsx (separado para dar para testar). */
function rastExcelConteudo(array $notas, array $itensPorNota): string {
    $xml = fn($v) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $cabecalho = ['Data de Entrada', 'Fornecedor', 'CNPJ/CPF', 'Nota Fiscal', 'Descrição do Material', 'Código Interno', 'Quantidade Recebida', 'Quantidade', 'Unidade', 'OS', 'Romaneio', 'Responsável pelo Recebimento', 'Aplicação', 'Certificado', 'Lote', 'Corrida', 'Observações'];
    $coluna = function (int $i): string { $c = ''; $n = $i + 1; while ($n > 0) { $n--; $c = chr(65 + $n % 26) . $c; $n = intdiv($n, 26); } return $c; };
    $cores = count(RAST_CORES);
    // Estilos: 0 normal · 1 título · 2 cabeçalho · por cor k: 3+3k texto, 4+3k número, 5+3k data.
    $sheet = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="1" width="13" customWidth="1"/><col min="2" max="2" width="22" customWidth="1"/><col min="3" max="3" width="20" customWidth="1"/><col min="4" max="4" width="12" customWidth="1"/><col min="5" max="5" width="44" customWidth="1"/><col min="6" max="6" width="13" customWidth="1"/><col min="7" max="9" width="12" customWidth="1"/><col min="10" max="11" width="15" customWidth="1"/><col min="12" max="13" width="20" customWidth="1"/><col min="14" max="16" width="15" customWidth="1"/><col min="17" max="17" width="30" customWidth="1"/></cols><sheetData>'
        . '<row r="1"><c r="A1" s="1" t="inlineStr"><is><t>CONTROLE DE RASTREABILIDADE MATERIAL</t></is></c></row><row r="2">';
    foreach ($cabecalho as $i => $titulo) $sheet .= '<c r="' . $coluna($i) . '2" s="2" t="inlineStr"><is><t>' . $xml($titulo) . '</t></is></c>';
    $sheet .= '</row>';
    $r = 2;
    foreach ($notas as $posicao => $n) {
        $k = $posicao % $cores;
        foreach ($itensPorNota[(int)$n['id']] ?? [] as $i) {
            $r++;
            $valores = [
                $n['data_entrada'] ? ['d', (int)((strtotime($n['data_entrada'] . ' 00:00:00 UTC') / 86400) + 25569)] : ['s', ''],
                ['s', $n['fornecedor']], ['s', $n['cnpj']], ['s', $n['nota_fiscal']], ['s', $i['descricao']], ['s', $i['codigo']],
                is_numeric($i['qtd_recebida']) ? ['n', (float)$i['qtd_recebida']] : ['s', $i['qtd_recebida']],
                $i['quantidade'] !== null ? ['n', (float)$i['quantidade']] : ['s', ''],
                ['s', $i['unidade']], ['s', $i['os_efetiva']], ['s', $i['romaneio_efetivo']], ['s', $n['responsavel']], ['s', $n['aplicacao']],
                ['s', $i['certificado']], ['s', $i['lote']], ['s', $i['corrida']], ['s', $i['observacoes']],
            ];
            $sheet .= '<row r="' . $r . '">';
            foreach ($valores as $c => [$tipo, $valor]) {
                $ref = $coluna($c) . $r;
                if ($tipo === 'n') $sheet .= '<c r="' . $ref . '" s="' . (4 + 3 * $k) . '"><v>' . $valor . '</v></c>';
                elseif ($tipo === 'd') $sheet .= '<c r="' . $ref . '" s="' . (5 + 3 * $k) . '"><v>' . $valor . '</v></c>';
                else $sheet .= '<c r="' . $ref . '" s="' . (3 + 3 * $k) . '" t="inlineStr"><is><t xml:space="preserve">' . $xml($valor) . '</t></is></c>';
            }
            $sheet .= '</row>';
        }
    }
    $sheet .= '</sheetData><autoFilter ref="A2:Q' . max(2, $r) . '"/></worksheet>';

    $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F1828"/><bgColor indexed="64"/></patternFill></fill>';
    foreach (RAST_CORES as $cor) $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $cor . '"/><bgColor indexed="64"/></patternFill></fill>';
    $xfs = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>';
    foreach (RAST_CORES as $k => $_) {
        $fill = 3 + $k;
        $xfs .= '<xf numFmtId="0" fontId="0" fillId="' . $fill . '" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="' . $fill . '" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="14" fontId="0" fillId="' . $fill . '" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>';
    }
    $totalXfs = 3 + 3 * count(RAST_CORES);
    $styles = '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
        . '<fills count="' . (3 + count(RAST_CORES)) . '">' . $fills . '</fills>'
        . '<borders count="2"><border/><border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right><top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . $totalXfs . '">' . $xfs . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets><sheet name="Rastreabilidade" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $sheet,
    ];
    // ZIP sem compressão: não depende da extensão ZipArchive na hospedagem.
    $zip = ''; $diretorio = '';
    foreach ($files as $arquivo => $conteudo) {
        $offset = strlen($zip); $tamanho = strlen($conteudo); $crc = crc32($conteudo); $len = strlen($arquivo);
        $zip .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33, $crc, $tamanho, $tamanho, $len, 0) . $arquivo . $conteudo;
        $diretorio .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 33, $crc, $tamanho, $tamanho, $len, 0, 0, 0, 0, 0, $offset) . $arquivo;
    }
    return $zip . $diretorio . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($diretorio), strlen($zip), 0);
}
