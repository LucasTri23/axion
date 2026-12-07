<?php
/**
 * Financeiro — atualização a partir da planilha CENTROS DE CUSTO (.xlsx).
 *
 * Diferente da carga inicial, esta rotina roda com o banco já em uso:
 *  - compara cada linha do "Fluxo de Caixa" com os lançamentos existentes;
 *  - lança o que ainda não existe (saída verde entra como paga; entrada entra em aberto para conferência);
 *  - marca como paga a conta que estava em aberto no sistema e ficou verde na planilha;
 *  - nunca reabre, apaga ou altera valores de lançamentos já existentes;
 *  - na aba "Custos Fixos", cadastra funcionários novos, completa função/PIX vazios e lança os
 *    pagamentos da folha que ainda não existem (como "a confirmar").
 */
require_once __DIR__ . '/_financeiro_carga.php';
require_once __DIR__ . '/_financeiro_filtros.php';

const SYNC_LIMITES = ['descricao' => 255, 'os' => 20, 'nfe' => 50, 'fornecedor' => 255, 'parcela' => 20, 'obs' => 255];

function syncTexto(?string $s): string { return prodCabecalho((string)$s); }
function syncNf(?string $s): string { $n = syncTexto($s); return $n === '' ? '' : $n; }
function syncCentavos($v): int { return (int)round(((float)$v) * 100); }
function syncCorta(string $s, int $n): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', $s)), 0, $n); }

/**
 * Linhas da área de impressão da aba Fluxo de Caixa ([inicial, final]) ou null se não houver.
 * É o recorte que a planilha imprime em PDF; o resto da aba fica de fora da importação.
 */
function syncAreaImpressao(string $file): ?array {
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) return null;
    $xml = (string)$zip->getFromName('xl/workbook.xml');
    $zip->close();
    preg_match_all('/<sheet\b[^>]*\bname="([^"]*)"/', $xml, $abas);
    $indice = null;
    foreach ($abas[1] as $i => $nome) {
        if (prodCabecalho(html_entity_decode($nome, ENT_QUOTES | ENT_XML1, 'UTF-8')) === 'FLUXODECAIXA') { $indice = $i; break; }
    }
    if ($indice === null) return null;
    preg_match_all('/<definedName\b([^>]*)>([^<]*)</', $xml, $m, PREG_SET_ORDER);
    foreach ($m as $def) {
        if (!preg_match('/\bname="_xlnm\.Print_Area"/', $def[1])
            || !preg_match('/\blocalSheetId="(\d+)"/', $def[1], $id) || (int)$id[1] !== $indice) continue;
        if (preg_match('/!\$?[A-Z]+\$?(\d+):\$?[A-Z]+\$?(\d+)$/', trim(html_entity_decode($def[2], ENT_QUOTES | ENT_XML1, 'UTF-8')), $r)) {
            $ini = (int)$r[1]; $fim = (int)$r[2];
            return $ini <= $fim ? [$ini, $fim] : null;
        }
    }
    return null;
}

/** Lê as duas abas e devolve o plano da planilha (sem consultar o banco). $faixa limita as linhas do Fluxo de Caixa. */
function syncPlanejar(array $sheets, ?array $faixa = null): array {
    $fluxo = $sheets['FLUXODECAIXA'];
    if (prodCabecalho($fluxo[1]['A'] ?? '') !== 'DATAEMISSAO' || prodCabecalho($fluxo[1]['J'] ?? '') !== 'SAIDAR') {
        throw new InvalidArgumentException('O cabeçalho da aba Fluxo de Caixa não é o esperado (Data Emissão … Saída R$).');
    }
    $plano = ['lancamentos' => [], 'folha' => [], 'cadastros' => [], 'pendencias' => [], 'faixa' => $faixa];
    $vistos = [];
    foreach ($fluxo as $linha => $row) {
        // Fora da área de impressão a linha não cria lançamentos, mas ainda serve para dar baixa no que já existe.
        $fora = $faixa && ($linha < $faixa[0] || $linha > $faixa[1]);
        if ($linha === 1 || !array_intersect_key($row, array_flip(str_split('ABCDEFGHIJLM')))) continue;
        try {
            $entrada = financeiroCargaValor($row['I'] ?? '');
            $saida = financeiroCargaValor($row['J'] ?? '', true);
            $tipo = prodCabecalho($row['B'] ?? '');
            if ($entrada === '0.00' && $saida === '0.00' && $tipo === '') continue;
            if (($tipo === 'ENTRADA' && ($entrada === '0.00' || $saida !== '0.00'))
                || ($tipo === 'SAIDA' && ($saida === '0.00' || $entrada !== '0.00'))
                || !in_array($tipo, ['ENTRADA', 'SAIDA'], true)) {
                throw new InvalidArgumentException('Tipo e valor do movimento precisam ser conferidos.');
            }
            $item = [
                'linha' => $linha, 'tipo' => $tipo,
                'descricao' => syncCorta($row['C'] ?? '', SYNC_LIMITES['descricao']),
                'os' => syncCorta(financeiroOsNormal($row['D'] ?? ''), SYNC_LIMITES['os']),
                'nfe' => syncCorta($row['E'] ?? '', SYNC_LIMITES['nfe']),
                'fornecedor' => syncCorta($row['F'] ?? '', SYNC_LIMITES['fornecedor']),
                'parcela' => syncCorta(financeiroCargaParcela($row['G'] ?? ''), SYNC_LIMITES['parcela']),
                'emissao' => prodXlsxData($row['A'] ?? ''),
                'vencimento' => prodXlsxData($row['H'] ?? ''),
                'entrada' => $entrada, 'saida' => $saida,
                // Saída verde (ou com OK) = paga. Entradas sempre entram em aberto para conferência.
                'paga' => $tipo === 'SAIDA' && (prodCabecalho($row['L'] ?? '') === 'OK' || !empty($row['_linha_verde'])),
                'obs' => syncCorta($row['M'] ?? '', SYNC_LIMITES['obs']),
                'aviso' => '',
            ];
            // Sem NF (cheques, empreiteiros, combustível…) só é repetição se também vencer no mesmo dia.
            $nf = syncNf($item['nfe']);
            $chave = implode('|', [$tipo, syncTexto($item['fornecedor']), $nf, $item['parcela'], syncCentavos($tipo === 'ENTRADA' ? $entrada : $saida), $nf === '' ? (string)$item['vencimento'] : '']);
            if (isset($vistos[$chave])) {
                [$outraLinha, $outroVenc] = $vistos[$chave];
                $item['aviso'] = ($nf === '' ? 'Mesmo fornecedor, valor e vencimento' : 'Mesma NF, parcela e valor')
                    . ' da linha ' . $outraLinha . ($outroVenc ? ' (vence ' . date('d/m/Y', strtotime($outroVenc)) . ')' : '') . '.';
            }
            $vistos[$chave] = [$linha, $item['vencimento']];
            if ($fora) { $item['fora_area'] = true; $item['aviso'] = ''; }
            $plano['lancamentos'][] = $item;
        } catch (InvalidArgumentException $error) {
            if ($fora) continue;
            $plano['pendencias'][] = ['aba' => 'Fluxo de Caixa', 'linha' => $linha, 'motivo' => $error->getMessage(), 'original' => syncResumoLinha($row)];
        }
    }

    // ── Custos Fixos: blocos de pagamento da folha ───────────────
    $periodo = null; $iniciada = false; $aposTotal = false;
    foreach ($sheets['CUSTOSFIXOS'] as $linha => $row) {
        $nome = syncCorta($row['A'] ?? '', 150);
        $label = prodCabecalho($nome);
        $decimoTerceiro = preg_match('/^(\d)PARCELA13$/', $label, $m13) === 1;
        if (in_array($label, ['SALARIOADIANTAMENTO', 'SALARIOFECHAMENTO'], true) || $decimoTerceiro) {
            $iniciada = true; $periodo = null; $aposTotal = false;
            try {
                $data = prodXlsxData($row['C'] ?? '');
                if (!$data) throw new InvalidArgumentException('Cabeçalho do bloco sem data válida.');
                $tipo = $label === 'SALARIOADIANTAMENTO' ? 'Adiantamento' : 'Fechamento';
                $competencia = $tipo === 'Fechamento' && !$decimoTerceiro && (int)substr($data, 8, 2) <= 10
                    ? (new DateTimeImmutable($data))->modify('first day of previous month')->format('Y-m') : substr($data, 0, 7);
                $periodo = ['data' => $data, 'competencia' => $competencia, 'tipo' => $tipo,
                    'rotulo' => $decimoTerceiro ? $m13[1] . 'ª parcela do 13º' : ($tipo === 'Adiantamento' ? 'Adiantamento' : 'Pagamento')];
            } catch (InvalidArgumentException $error) {
                $plano['pendencias'][] = ['aba' => 'Custos Fixos', 'linha' => $linha, 'motivo' => $error->getMessage(), 'original' => syncResumoLinha($row)];
            }
            continue;
        }
        if ($nome === '' && isset($row['C']) && is_numeric($row['C'])) { $aposTotal = true; continue; } // linha de total do bloco
        if (!$iniciada || $nome === '' || str_starts_with($label, 'TOTAL') || in_array($label, ['NOME', 'FUNCIONARIO', 'FUNCIONARIOS'], true)) continue;

        // Dados de cadastro: a informação mais recente da planilha prevalece
        $chave = syncTexto($nome);
        $cad = $plano['cadastros'][$chave] ?? ['nome' => $nome, 'funcao' => '', 'pix' => '', 'banco' => ''];
        $funcao = syncCorta($row['B'] ?? '', 80);
        if ($funcao !== '' && prodCabecalho($funcao) !== 'FUNCAO') $cad['funcao'] = $funcao;
        $pix = syncCorta($row['E'] ?? '', 150);
        if ($pix !== '' && $pix !== '-') {
            if (preg_match('/\bAG\b|AG:|C\/C|C\/P|CONTA/i', $pix)) $cad['banco'] = $pix; else $cad['pix'] = $pix;
        }
        $plano['cadastros'][$chave] = $cad;

        if (!isset($row['C']) && !isset($row['D'])) continue;
        try {
            $valor = financeiroCargaValor($row['C'] ?? '');
            $transporte = financeiroCargaValor($row['D'] ?? '');
            if ($valor === '0.00' && $transporte === '0.00') continue;
            if (!$periodo) throw new InvalidArgumentException('Pagamento fora de um bloco com data.');
            $notas = array_filter([
                $periodo['rotulo'] !== 'Pagamento' && $periodo['rotulo'] !== 'Adiantamento' ? $periodo['rotulo'] : '',
                syncCorta($row['G'] ?? '', 120),
                syncCorta($row['H'] ?? '', 120),
                isset($row['F']) && !is_numeric($row['F']) && $row['F'] !== '-' ? syncCorta($row['F'], 60) : '',
            ]);
            $plano['folha'][] = ['linha' => $linha, 'periodo' => $periodo, 'nome' => $nome, 'chave' => $chave,
                'valor' => $valor, 'transporte' => $transporte, 'obs' => mb_substr(implode(' · ', $notas), 0, 255),
                'aviso' => $aposTotal ? 'Está abaixo da linha de total do bloco.' : ''];
        } catch (InvalidArgumentException $error) {
            $plano['pendencias'][] = ['aba' => 'Custos Fixos', 'linha' => $linha, 'motivo' => $error->getMessage(), 'original' => syncResumoLinha($row)];
        }
    }
    return $plano;
}

function syncResumoLinha(array $row): string {
    unset($row['_linha_verde'], $row['K']);
    $out = [];
    foreach ($row as $col => $v) $out[] = $col . ': ' . mb_substr((string)$v, 0, 60);
    return implode(' · ', $out);
}

function syncFuncaoDisponivel(PDO $db): bool { return folhaFuncaoDisponivel($db); }

/** Cruza o plano com o banco atual. Não grava nada. */
function syncComparar(PDO $db, array $plano): array {
    $rows = $db->query('SELECT id, tipo, descricao, nfe, cliente_fornecedor, parcela, data_lancamento, vencimento,
        valor_entrada, valor_saida, situacao FROM centro_lancamentos')->fetchAll();
    $idx = [1 => [], 2 => [], 3 => []];
    $porId = [];
    foreach ($rows as $r) {
        $porId[$r['id']] = $r;
        $c = syncCentavos($r['tipo'] === 'ENTRADA' ? $r['valor_entrada'] : $r['valor_saida']);
        $f = syncTexto($r['cliente_fornecedor']); $nf = syncNf($r['nfe']);
        $idx[1][implode('|', [$r['tipo'], $c, $r['parcela'], $r['vencimento'], $f])][] = $r['id'];
        if ($nf !== '') $idx[2][implode('|', [$r['tipo'], $c, $r['parcela'], $nf])][] = $r['id'];
        $idx[3][implode('|', [$r['tipo'], $c, $r['parcela'], $r['data_lancamento'], $f])][] = $r['id'];
    }
    $usados = [];
    $match = [];
    $itens = $plano['lancamentos'];
    foreach ([1, 2, 3] as $passo) {
        foreach ($itens as $i => $it) {
            if (isset($match[$i])) continue;
            $c = syncCentavos($it['tipo'] === 'ENTRADA' ? $it['entrada'] : $it['saida']);
            $f = syncTexto($it['fornecedor']); $nf = syncNf($it['nfe']);
            $key = match ($passo) {
                1 => implode('|', [$it['tipo'], $c, $it['parcela'], $it['vencimento'], $f]),
                2 => $nf === '' ? null : implode('|', [$it['tipo'], $c, $it['parcela'], $nf]),
                3 => implode('|', [$it['tipo'], $c, $it['parcela'], $it['emissao'], $f]),
            };
            if ($key === null) continue;
            foreach ($idx[$passo][$key] ?? [] as $id) {
                if (isset($usados[$id])) continue;
                $usados[$id] = true; $match[$i] = $id; break;
            }
        }
    }
    // Parecidos: mesmo valor e mesmo fornecedor/NF, mas datas diferentes — podem ser o mesmo lançamento editado.
    $parecidos = [];
    foreach ($rows as $r) {
        if (isset($usados[$r['id']])) continue;
        $c = syncCentavos($r['tipo'] === 'ENTRADA' ? $r['valor_entrada'] : $r['valor_saida']);
        $parecidos[$r['tipo'] . '|' . $c][] = $r;
    }
    // Em aberto no sistema, mas com uma saída verde na planilha de mesmo valor e mesmo fornecedor/NF,
    // escrita de outro jeito (parcela, vencimento ou nome diferentes). Liga cada conta a no máximo uma linha.
    $verdes = [];
    foreach ($itens as $i => $it) {
        if ($it['tipo'] === 'SAIDA' && $it['paga']) $verdes[syncCentavos($it['saida'])][] = $i;
    }
    $conferir = []; $vinculadas = [];
    $abertas = array_filter($rows, fn($r) => $r['tipo'] === 'SAIDA' && !isset($usados[$r['id']])
        && strtoupper(trim((string)$r['situacao'])) !== 'OK');
    usort($abertas, fn($a, $b) => strcmp((string)$a['vencimento'], (string)$b['vencimento']));
    foreach ($abertas as $r) {
        $escolhido = null;
        foreach ($verdes[syncCentavos($r['valor_saida'])] ?? [] as $i) {
            $it = $itens[$i];
            $mesmoForn = syncTexto($r['cliente_fornecedor']) !== '' && syncTexto($r['cliente_fornecedor']) === syncTexto($it['fornecedor']);
            $mesmaNf = syncNf($it['nfe']) !== '' && syncNf($r['nfe']) === syncNf($it['nfe']);
            if (!$mesmoForn && !$mesmaNf) continue;
            if (isset($vinculadas[$i])) continue;
            // Parcelas numeradas diferentes (1/3 x 2/3) são contas diferentes, não a mesma escrita de outro jeito.
            if (preg_match('#^(\d+)/\d+$#', (string)$r['parcela'], $pa) && preg_match('#^(\d+)/\d+$#', (string)$it['parcela'], $pb)
                && (int)$pa[1] !== (int)$pb[1]) continue;
            // Prefere a linha verde que ainda não corresponde a nenhuma conta do sistema.
            if ($escolhido === null || (isset($match[$escolhido]) && !isset($match[$i]))) $escolhido = $i;
        }
        if ($escolhido === null) continue;
        $it = $itens[$escolhido];
        $livre = !isset($match[$escolhido]);
        if ($livre) $vinculadas[$escolhido] = (int)$r['id'];
        $conferir[] = [
            'id' => (int)$r['id'], 'fornecedor' => $r['cliente_fornecedor'], 'descricao' => $r['descricao'], 'nfe' => $r['nfe'],
            'parcela' => $r['parcela'], 'vencimento' => $r['vencimento'], 'saida' => $r['valor_saida'], 'entrada' => '0.00', 'tipo' => 'SAIDA',
            'linha' => $it['linha'], 'chave' => (int)$r['id'], 'emissao' => $r['data_lancamento'], 'os' => '', 'obs' => '',
            'planilha' => 'Linha ' . $it['linha'] . ' verde · ' . $it['fornecedor'] . ($it['parcela'] ? ' · parc. ' . $it['parcela'] : '')
                . ' · venc. ' . ($it['vencimento'] ? date('d/m/Y', strtotime($it['vencimento'])) : '—'),
            'aviso' => $livre ? '' : 'Essa linha da planilha já corresponde à conta #' . $match[$escolhido] . '. Esta pode ser um lançamento duplicado no sistema.',
        ];
    }

    $out = ['novos' => [], 'baixar' => [], 'iguais' => [], 'pagos_no_sistema' => [], 'conferir' => $conferir];
    foreach ($itens as $i => $it) {
        $fora = !empty($it['fora_area']);
        // Linha verde ligada a uma conta em aberto: vira baixa dessa conta, não um lançamento novo.
        if (isset($vinculadas[$i])) continue;
        if ($fora && (!isset($match[$i]) || !($it['tipo'] === 'SAIDA' && $it['paga']))) continue;
        if (!isset($match[$i])) {
            $c = syncCentavos($it['tipo'] === 'ENTRADA' ? $it['entrada'] : $it['saida']);
            foreach ($parecidos[$it['tipo'] . '|' . $c] ?? [] as $r) {
                $mesmoForn = syncTexto($r['cliente_fornecedor']) === syncTexto($it['fornecedor']);
                $mesmaNf = syncNf($it['nfe']) !== '' && syncNf($r['nfe']) === syncNf($it['nfe']);
                $parcelaOk = $r['parcela'] === '' || $it['parcela'] === '' || $r['parcela'] === $it['parcela'];
                if (($mesmoForn || $mesmaNf) && $parcelaOk) {
                    $it['parecido'] = '#' . $r['id'] . ' (venc. ' . ($r['vencimento'] ? date('d/m/Y', strtotime($r['vencimento'])) : '—') . ')';
                    break;
                }
            }
            $out['novos'][] = $it;
            continue;
        }
        $db_ = $porId[$match[$i]];
        $it['id'] = (int)$db_['id'];
        $pagoDb = strtoupper(trim((string)$db_['situacao'])) === 'OK';
        $dif = [];
        if ($db_['vencimento'] !== $it['vencimento']) $dif[] = 'vencimento no sistema ' . ($db_['vencimento'] ? date('d/m/Y', strtotime($db_['vencimento'])) : '—');
        $it['diferenca'] = implode('; ', $dif);
        if ($it['tipo'] === 'SAIDA' && $it['paga'] && !$pagoDb) $out['baixar'][] = $it;
        elseif ($fora) continue;
        elseif ($it['tipo'] === 'SAIDA' && !$it['paga'] && $pagoDb) $out['pagos_no_sistema'][] = $it;
        else $out['iguais'][] = $it + ['pago_sistema' => $pagoDb];
    }

    // ── Folha ───────────────────────────────────────────────────
    $temFuncao = syncFuncaoDisponivel($db);
    $func = [];
    foreach ($db->query('SELECT * FROM centro_funcionarios')->fetchAll() as $f) $func[syncTexto($f['nome'])] = $f;
    $periodos = [];
    foreach ($db->query('SELECT id, data_periodo, tipo FROM centro_folha_periodos')->fetchAll() as $p) $periodos[$p['data_periodo'] . '|' . $p['tipo']] = (int)$p['id'];
    $existentes = [];
    foreach ($db->query('SELECT periodo_id, funcionario_id FROM centro_folha_pagamentos')->fetchAll() as $p) {
        $k = $p['periodo_id'] . '|' . $p['funcionario_id'];
        $existentes[$k] = ($existentes[$k] ?? 0) + 1;
    }
    $folhaNovos = []; $folhaIguais = 0; $vistosNaPlanilha = [];
    foreach ($plano['folha'] as $pg) {
        $pid = $periodos[$pg['periodo']['data'] . '|' . $pg['periodo']['tipo']] ?? null;
        $fid = isset($func[$pg['chave']]) ? (int)$func[$pg['chave']]['id'] : null;
        $k = $pid . '|' . $fid;
        $vistosNaPlanilha[$k] = ($vistosNaPlanilha[$k] ?? 0) + 1;
        if ($pid && $fid && $vistosNaPlanilha[$k] <= ($existentes[$k] ?? 0)) { $folhaIguais++; continue; }
        $folhaNovos[] = $pg + ['periodo_novo' => !$pid, 'funcionario_novo' => !$fid];
    }
    $funcNovos = []; $cadastro = [];
    foreach ($plano['cadastros'] as $chave => $cad) {
        if (!isset($func[$chave])) {
            // só cadastra quem aparece em algum pagamento novo ou tem dados de contato
            $funcNovos[$chave] = $cad;
            continue;
        }
        $f = $func[$chave]; $muda = [];
        if ($temFuncao && trim((string)($f['funcao'] ?? '')) === '' && $cad['funcao'] !== '') $muda['funcao'] = $cad['funcao'];
        if (trim((string)$f['pix_chave']) === '' && $cad['pix'] !== '') $muda['pix_chave'] = $cad['pix'];
        if (trim((string)$f['banco_info']) === '' && $cad['banco'] !== '') $muda['banco_info'] = $cad['banco'];
        if ($muda) $cadastro[] = ['id' => (int)$f['id'], 'nome' => $f['nome'], 'muda' => $muda];
    }
    return $out + ['folha_novos' => $folhaNovos, 'folha_iguais' => $folhaIguais, 'func_novos' => $funcNovos,
        'cadastro' => $cadastro, 'tem_funcao' => $temFuncao, 'pendencias' => $plano['pendencias']];
}

/**
 * Grava as linhas escolhidas. $sel = ['novos' => [linha…], 'baixar' => [linha…], 'folha' => [linha…], 'cadastro' => bool].
 * Recalcula a comparação dentro da trava para não duplicar nada se o banco mudou desde a prévia.
 */
function syncAplicar(PDO $db, array $plano, array $sel, string $origem, string $sha): array {
    // ALTER TABLE encerra transações no MySQL: precisa rodar antes do BEGIN.
    if (!syncFuncaoDisponivel($db)) {
        try { $db->exec("ALTER TABLE centro_funcionarios ADD COLUMN funcao VARCHAR(80) NOT NULL DEFAULT ''"); }
        catch (PDOException $error) { error_log('[Axion sync] coluna funcao: ' . $error->getMessage()); }
    }
    if ((int)$db->query("SELECT GET_LOCK('axion-financeiro-notas', 5)")->fetchColumn() !== 1) {
        throw new RuntimeException('O financeiro está ocupado por outra operação. Tente de novo em instantes.');
    }
    $feito = ['novos' => 0, 'pagos' => 0, 'entradas' => 0, 'baixas' => 0, 'funcionarios' => 0, 'cadastros' => 0, 'folha' => 0, 'pendencias' => 0];
    try {
        $cmp = syncComparar($db, $plano);
        $selNovos = array_flip(array_map('intval', $sel['novos'] ?? []));
        $selBaixar = array_flip(array_map('intval', $sel['baixar'] ?? []));
        $selFolha = array_flip(array_map('intval', $sel['folha'] ?? []));
        $db->beginTransaction();

        $ins = $db->prepare('INSERT INTO centro_lancamentos (tipo, descricao, os, nfe, cliente_fornecedor, parcela, data_lancamento, vencimento,
            valor_entrada, valor_saida, situacao, centro, observacao) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($cmp['novos'] as $it) {
            if (!isset($selNovos[$it['linha']])) continue;
            $ins->execute([$it['tipo'], $it['descricao'], $it['os'], $it['nfe'], $it['fornecedor'], $it['parcela'], $it['emissao'],
                $it['vencimento'], $it['entrada'], $it['saida'], $it['paga'] ? 'OK' : '', 'GERAL', $it['obs']]);
            $feito['novos']++;
            if ($it['tipo'] === 'ENTRADA') $feito['entradas']++; elseif ($it['paga']) $feito['pagos']++;
        }
        $upd = $db->prepare("UPDATE centro_lancamentos SET situacao='OK' WHERE id=? AND UPPER(TRIM(COALESCE(situacao,''))) <> 'OK'");
        foreach ($cmp['baixar'] as $it) {
            if (!isset($selBaixar[$it['linha']])) continue;
            $upd->execute([$it['id']]);
            if ($upd->rowCount()) { $feito['baixas']++; auditLog('update', 'centro_lancamentos', $it['id'], ['situacao' => 'OK', 'origem' => 'planilha ' . $origem . ' linha ' . $it['linha']]); }
        }
        // Contas em aberto que a planilha mostra pagas com outra parcela/vencimento/nome (conferidas na tela).
        $selConferir = array_flip(array_map('intval', $sel['conferir'] ?? []));
        foreach ($cmp['conferir'] ?? [] as $it) {
            if (!isset($selConferir[$it['id']])) continue;
            $upd->execute([$it['id']]);
            if ($upd->rowCount()) { $feito['baixas']++; auditLog('update', 'centro_lancamentos', $it['id'], ['situacao' => 'OK', 'origem' => 'planilha ' . $origem . ' linha ' . $it['linha'] . ' (conferida)']); }
        }

        // Funcionários e folha
        $temFuncao = syncFuncaoDisponivel($db);
        $ids = [];
        foreach ($db->query('SELECT id, nome FROM centro_funcionarios')->fetchAll() as $f) $ids[syncTexto($f['nome'])] = (int)$f['id'];
        $folhaSel = array_values(array_filter($cmp['folha_novos'], fn($pg) => isset($selFolha[$pg['linha']])));
        $precisa = array_flip(array_column($folhaSel, 'chave'));
        foreach ($cmp['func_novos'] as $chave => $cad) {
            if (isset($ids[$chave]) || !isset($precisa[$chave])) continue;
            $cols = ['nome', 'pix_chave', 'banco_info']; $vals = [$cad['nome'], $cad['pix'], $cad['banco']];
            if ($temFuncao) { $cols[] = 'funcao'; $vals[] = $cad['funcao']; }
            $db->prepare('INSERT INTO centro_funcionarios (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute($vals);
            $ids[$chave] = (int)$db->lastInsertId();
            auditLog('create', 'centro_funcionarios', $ids[$chave], array_combine($cols, $vals) + ['origem' => 'planilha ' . $origem]);
            $feito['funcionarios']++;
        }
        if (!empty($sel['cadastro'])) {
            foreach ($cmp['cadastro'] as $c) {
                $muda = $temFuncao ? $c['muda'] : array_diff_key($c['muda'], ['funcao' => 1]);
                if (!$muda) continue;
                $set = implode(', ', array_map(fn($k) => "$k = CASE WHEN TRIM(COALESCE($k,'')) = '' THEN ? ELSE $k END", array_keys($muda)));
                $db->prepare("UPDATE centro_funcionarios SET $set WHERE id = ?")->execute([...array_values($muda), $c['id']]);
                auditLog('update', 'centro_funcionarios', $c['id'], ['completado_pela_planilha' => $muda]);
                $feito['cadastros']++;
            }
        }
        $periodos = [];
        foreach ($db->query('SELECT id, data_periodo, tipo FROM centro_folha_periodos')->fetchAll() as $p) $periodos[$p['data_periodo'] . '|' . $p['tipo']] = (int)$p['id'];
        $insPer = $db->prepare('INSERT INTO centro_folha_periodos (data_periodo, competencia, tipo) VALUES (?,?,?)');
        $insPg = $db->prepare("INSERT INTO centro_folha_pagamentos (periodo_id, funcionario_id, valor, vale_transporte, observacao, situacao_pagamento)
            VALUES (?,?,?,?,?,'a_confirmar')");
        foreach ($folhaSel as $pg) {
            $pk = $pg['periodo']['data'] . '|' . $pg['periodo']['tipo'];
            if (!isset($periodos[$pk])) {
                $insPer->execute([$pg['periodo']['data'], $pg['periodo']['competencia'], $pg['periodo']['tipo']]);
                $periodos[$pk] = (int)$db->lastInsertId();
            }
            if (!isset($ids[$pg['chave']])) continue;
            $insPg->execute([$periodos[$pk], $ids[$pg['chave']], $pg['valor'], $pg['transporte'], $pg['obs']]);
            $feito['folha']++;
        }

        // Linhas que não puderam ser lidas ficam na tela "Conferir planilha"
        $ja = $db->prepare('SELECT COUNT(*) FROM centro_import_pendencias WHERE sha256 = ?');
        $ja->execute([$sha]);
        if (!(int)$ja->fetchColumn()) {
            $pend = $db->prepare('INSERT INTO centro_import_pendencias (origem, sha256, dados) VALUES (?,?,?)');
            foreach ($cmp['pendencias'] as $p) {
                $pend->execute([$origem, $sha, json_encode($p, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
                $feito['pendencias']++;
            }
        }
        auditLog('create', 'centro_lancamentos', 0, ['atualizacao_planilha' => $origem, 'sha256' => $sha] + $feito);
        $db->commit();
        return $feito;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    } finally {
        $db->query("SELECT RELEASE_LOCK('axion-financeiro-notas')");
    }
}
