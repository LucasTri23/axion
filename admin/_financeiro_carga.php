<?php
require_once __DIR__ . '/_producao_xlsx.php';
require_once __DIR__ . '/_folha_pagamentos.php';

function financeiroEstilosLinhaPaga(ZipArchive $zip): array {
    $path = 'xl/styles.xml';
    $info = $zip->statName($path);
    if (!$info) return [];
    if ($info['size'] > 2 * 1024 * 1024) throw new InvalidArgumentException('Tabela de estilos XLSX muito grande.');
    $xml = prodXml($zip->getFromName($path));
    $greenFills = [];
    foreach ($xml->xpath('./*[local-name()="fills"]/*[local-name()="fill"]') as $index => $fill) {
        $colors = $fill->xpath('./*[local-name()="patternFill" and @patternType="solid"]/*[local-name()="fgColor"]');
        if (isset($colors[0]) && strtoupper(substr((string)$colors[0]['rgb'], -6)) === 'A3FFA3') {
            $greenFills[$index] = true;
        }
    }
    $styles = [];
    foreach ($xml->xpath('./*[local-name()="cellXfs"]/*[local-name()="xf"]') as $index => $style) {
        if (isset($greenFills[(int)$style['fillId']])) $styles[$index] = true;
    }
    return $styles;
}

function financeiroAbasCarga(string $file): array {
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) throw new InvalidArgumentException('Informe uma planilha XLSX válida.');
    try {
        $targets = [];
        foreach (['xl/workbook.xml', 'xl/_rels/workbook.xml.rels'] as $path) {
            $stat = $zip->statName($path);
            if (!$stat || $stat['size'] > 2 * 1024 * 1024) throw new InvalidArgumentException('Estrutura XLSX inválida.');
        }
        $rels = prodXml($zip->getFromName('xl/_rels/workbook.xml.rels'));
        foreach ($rels->xpath('//*[local-name()="Relationship"]') as $rel) {
            $target = ltrim((string)$rel['Target'], '/');
            if (str_ends_with((string)$rel['Type'], '/worksheet') && !str_contains($target, '..')) {
                $targets[(string)$rel['Id']] = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }
        $strings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            foreach (prodXlsxStream($zip, 'xl/sharedStrings.xml') as $item) {
                $strings[] = implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]')));
                if (count($strings) > 30000) throw new InvalidArgumentException('Planilha com textos demais.');
            }
        }
        $sheets = [];
        $estilosPagos = financeiroEstilosLinhaPaga($zip);
        $book = prodXml($zip->getFromName('xl/workbook.xml'));
        foreach ($book->xpath('//*[local-name()="sheet"]') as $sheet) {
            $name = prodCabecalho((string)$sheet['name']);
            if (!in_array($name, ['FLUXODECAIXA', 'CUSTOSFIXOS'], true)) continue;
            $attributes = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $target = $targets[(string)$attributes['id']] ?? '';
            foreach (prodXlsxStream($zip, $target) as $row) {
                $cells = [];
                $verdes = [];
                foreach ($row->xpath('./*[local-name()="c"]') as $cell) {
                    $col = preg_replace('/\d/', '', (string)$cell['r']);
                    if (isset($estilosPagos[(int)$cell['s']])) $verdes[$col] = true;
                    $values = $cell->xpath('./*[local-name()="v"]');
                    $value = (string)($values[0] ?? '');
                    $value = match ((string)$cell['t']) {
                        's' => $strings[(int)$value] ?? '',
                        'inlineStr' => implode('', array_map('strval', $cell->xpath('.//*[local-name()="t"]'))),
                        default => $value,
                    };
                    if (trim($value) !== '') $cells[$col] = trim($value);
                }
                if ($name === 'FLUXODECAIXA' && isset($verdes['B'], $verdes['H'], $verdes['J'])) {
                    $cells['_linha_verde'] = true;
                }
                if ($cells) $sheets[$name][(int)$row['r']] = $cells;
                if (count($sheets[$name] ?? []) > 10000) throw new InvalidArgumentException('Aba com mais de 10.000 linhas.');
            }
        }
        if (!isset($sheets['FLUXODECAIXA'], $sheets['CUSTOSFIXOS'])) {
            throw new InvalidArgumentException('A planilha precisa ter as abas Fluxo de Caixa e Custos Fixos.');
        }
        return $sheets;
    } finally {
        $zip->close();
    }
}

function financeiroCargaValor(string $value, bool $aceitarSinalDeSaida = false): string {
    $value = trim(str_replace(['R$', "\xc2\xa0"], '', $value));
    if ($value === '' || $value === '-') return '0.00';
    if (str_contains($value, ',')) $value = str_replace(['.', ','], ['', '.'], $value);
    if (!is_numeric($value) || (!$aceitarSinalDeSaida && (float)$value < 0) || abs((float)$value) >= 10000000000) {
        throw new InvalidArgumentException('Valor inválido ou negativo.');
    }
    return number_format(abs((float)$value), 2, '.', '');
}

function financeiroCargaParcela(string $value): string {
    if (!preg_match('/^(\d+)\s*\/\s*(\d+)$/D', $value, $parts)) return $value;
    return (int)$parts[1] . '/' . (int)$parts[2];
}

function financeiroCargaPlanejar(array $sheets): array {
    $fluxo = $sheets['FLUXODECAIXA'];
    if (prodCabecalho($fluxo[1]['A'] ?? '') !== 'DATAEMISSAO'
        || prodCabecalho($fluxo[1]['H'] ?? '') !== 'VENCIMENTO'
        || prodCabecalho($fluxo[1]['I'] ?? '') !== 'ENTRADAR'
        || prodCabecalho($fluxo[1]['J'] ?? '') !== 'SAIDAR') {
        throw new InvalidArgumentException('O cabeçalho de Fluxo de Caixa difere do arquivo de referência.');
    }
    $result = ['lancamentos' => [], 'pagamentos' => [], 'pendencias' => []];
    $seen = [];
    foreach ($fluxo as $line => $row) {
        if ($line === 1) continue;
        // As fórmulas de saldo podem existir em linhas sem movimentação.
        if (!array_intersect_key($row, array_flip(str_split('ABCDEFGHIJLM')))) continue;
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
            $emissao = prodXlsxData($row['A'] ?? '');
            $vencimento = prodXlsxData($row['H'] ?? '');
            $nf = $row['E'] ?? '';
            $fornecedor = $row['F'] ?? '';
            $parcela = financeiroCargaParcela($row['G'] ?? '');
            $key = hash('sha256', json_encode([$tipo, mb_strtoupper($fornecedor), $nf, $emissao, $parcela]));
            if ($nf !== '' && $fornecedor !== '' && $parcela !== '' && isset($seen[$key])) {
                throw new InvalidArgumentException('NF e parcela repetidas. Compare com a linha ' . $seen[$key] . '.');
            }
            $paga = prodCabecalho($row['L'] ?? '') === 'OK' || ($tipo === 'SAIDA' && ($row['_linha_verde'] ?? false));
            $result['lancamentos'][] = [
                $tipo, $row['C'] ?? '', $row['D'] ?? '', $nf, $fornecedor, $parcela, $emissao, $vencimento,
                $entrada, $saida, $paga ? 'OK' : '', 'GERAL', $row['M'] ?? '',
            ];
            $seen[$key] = $line;
        } catch (InvalidArgumentException $error) {
            $result['pendencias'][] = ['aba' => 'Fluxo de Caixa', 'linha' => $line, 'motivo' => $error->getMessage(), 'original' => $row];
        }
    }
    $periodo = null;
    $folhaIniciada = false;
    foreach ($sheets['CUSTOSFIXOS'] as $line => $row) {
        $nome = $row['A'] ?? '';
        $label = prodCabecalho($nome);
        if (in_array($label, ['SALARIOADIANTAMENTO', 'SALARIOFECHAMENTO'], true)) {
            $folhaIniciada = true;
            $periodo = null;
            try {
                $data = prodXlsxData($row['C'] ?? '');
                if (!$data) throw new InvalidArgumentException('Cabeçalho sem data válida.');
                $tipo = $label === 'SALARIOADIANTAMENTO' ? 'Adiantamento' : 'Fechamento';
                $competencia = $tipo === 'Fechamento' && (int)substr($data, 8, 2) <= 10
                    ? (new DateTimeImmutable($data))->modify('first day of previous month')->format('Y-m') : substr($data, 0, 7);
                $periodo = [$data, $competencia, $tipo];
                if ($tipo === 'Fechamento' && (int)substr($data, 8, 2) > 10) {
                    $result['pendencias'][] = ['aba' => 'Custos Fixos', 'linha' => $line,
                        'motivo' => 'Confirme a competência do fechamento registrado após o dia 10.', 'original' => $data];
                }
            } catch (InvalidArgumentException $error) {
                $result['pendencias'][] = ['aba' => 'Custos Fixos', 'linha' => $line, 'motivo' => $error->getMessage()];
            }
            continue;
        }
        if ((!$nome || str_starts_with($label, 'TOTAL')) && isset($row['C']) && is_numeric($row['C'])) {
            $periodo = null;
            continue;
        }
        if (!$folhaIniciada || !$nome || in_array($label, ['NOME', 'FUNCIONARIO', 'FUNCIONARIOS'], true)
             || (!isset($row['C']) && !isset($row['D']))) continue;
        try {
            $valor = financeiroCargaValor($row['C'] ?? '');
            $transporte = financeiroCargaValor($row['D'] ?? '');
            if ($valor === '0.00' && $transporte === '0.00') continue;
            if (!$periodo) throw new InvalidArgumentException('Pagamento sem período identificado.');
            $result['pagamentos'][] = [$periodo, mb_substr($nome, 0, 150), $valor, $transporte, mb_substr($row['G'] ?? '', 0, 255)];
        } catch (InvalidArgumentException $error) {
            $result['pendencias'][] = ['aba' => 'Custos Fixos', 'linha' => $line, 'motivo' => $error->getMessage(), 'original' => $row];
        }
    }
    return $result;
}
