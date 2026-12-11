<?php
/**
 * Visualização para impressão/PDF da proposta — layout fiel aos dois
 * padrões AXION (Técnica/Grande antiga, Comercial/Pequena e Personalizada).
 * Uso: botão "Baixar PDF" chama window.print() — o navegador gera o PDF
 * (Salvar como PDF) preservando o layout exato via CSS de impressão.
 */
require_once __DIR__ . '/_auth.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM propostas WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) { http_response_code(404); exit('Proposta não encontrada.'); }

$d = json_decode($p['dados'] ?: '[]', true) ?: [];
$g = fn($k, $fb = '') => $d[$k] ?? $fb;

$MESES = [1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'];
$dataFmt = $p['data_proposta'] ? date('d/m/Y', strtotime($p['data_proposta'])) : '';
$dataExtenso = '';
if ($p['data_proposta']) {
    $ts = strtotime($p['data_proposta']);
    $dataExtenso = date('d', $ts) . ' de ' . $MESES[(int)date('n', $ts)] . ' de ' . date('Y', $ts);
}

// Escape antes de aplicar a marcação; HTML digitado nunca é executado.
function proposalText(string $text): string {
    return preg_replace('/\*\*([^\r\n]+?)\*\*/u', '<strong>$1</strong>', e($text));
}

function bullets(string $text): string {
    $out = '';
    foreach (preg_split('/\r?\n/', $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $out .= '<li>' . proposalText($line) . "</li>\n";
    }
    return $out;
}
function paragraphs(string $text): string {
    $out = '';
    foreach (preg_split('/\r?\n/', $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $out .= '<p>' . proposalText($line) . "</p>\n";
    }
    return $out;
}
/** Negrito e itálico (texto já escapado por proposalText). */
function richInline(string $text): string {
    $html = proposalText($text);
    return preg_replace('/(?<![*\w])\*(?!\s)([^*\r\n]+?)(?<!\s)\*(?![*\w])/u', '<em>$1</em>', $html);
}

/** Divide uma linha de tabela "| a | b |" em células. */
function tableCells(string $line): array {
    $line = trim($line);
    if (str_starts_with($line, '|')) $line = substr($line, 1);
    if (str_ends_with($line, '|')) $line = substr($line, 0, -1);
    return array_map('trim', explode('|', $line));
}

/**
 * Texto livre da proposta personalizada: parágrafos, subtítulos (#),
 * listas (- / 1.), linha (---) e tabelas no formato | a | b |.
 * Tudo é escapado antes; nenhum HTML digitado é executado.
 */
function richText(string $text): string {
    $lines = preg_split('/\r?\n/', $text);
    $out = '';
    $list = '';
    $closeList = function () use (&$out, &$list) {
        if ($list !== '') { $out .= "</$list>\n"; $list = ''; }
    };
    $n = count($lines);
    for ($i = 0; $i < $n; $i++) {
        $line = trim($lines[$i]);
        if ($line === '') { $closeList(); continue; }

        if ($line[0] === '|') {
            $closeList();
            $rows = [];
            while ($i < $n && ($l = trim($lines[$i])) !== '' && $l[0] === '|') { $rows[] = tableCells($l); $i++; }
            $i--;
            $header = null; $align = [];
            $isSep = fn(array $r) => $r && count(array_filter($r, fn($c) => !preg_match('/^:?-{2,}:?$/', $c))) === 0;
            if (count($rows) >= 2 && $isSep($rows[1])) {
                $header = $rows[0];
                foreach ($rows[1] as $k => $c) {
                    $align[$k] = str_ends_with($c, ':') ? (str_starts_with($c, ':') ? 'center' : 'right') : 'left';
                }
                $rows = array_slice($rows, 2);
            }
            $st = fn($k) => isset($align[$k]) && $align[$k] !== 'left' ? ' style="text-align:' . $align[$k] . '"' : '';
            $out .= '<table class="data-tbl rich-tbl">';
            if ($header) {
                $out .= '<thead><tr>';
                foreach ($header as $k => $c) $out .= '<th' . $st($k) . '>' . richInline($c) . '</th>';
                $out .= '</tr></thead>';
            }
            $out .= '<tbody>';
            foreach ($rows as $r) {
                $out .= '<tr>';
                foreach ($r as $k => $c) $out .= '<td' . $st($k) . '>' . richInline($c) . '</td>';
                $out .= '</tr>';
            }
            $out .= "</tbody></table>\n";
            continue;
        }
        if (preg_match('/^(#{1,6})\s+(.+)$/u', $line, $m)) {
            $closeList();
            $tag = strlen($m[1]) >= 4 ? 'h4' : 'h3';
            $out .= "<$tag class=\"sub\">" . richInline(trim($m[2], " *")) . "</$tag>\n";
            continue;
        }
        if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $line)) { $closeList(); $out .= "<hr class=\"rich-hr\">\n"; continue; }
        if (preg_match('/^[-*•]\s+(.+)$/u', $line, $m)) {
            if ($list !== 'ul') { $closeList(); $out .= '<ul>'; $list = 'ul'; }
            $out .= '<li>' . richInline($m[1]) . "</li>\n";
            continue;
        }
        if (preg_match('/^(\d+)[.)]\s+(.+)$/u', $line, $m)) {
            if ($list !== 'ol') { $closeList(); $out .= '<ol start="' . (int)$m[1] . '">'; $list = 'ol'; }
            $out .= '<li>' . richInline($m[2]) . "</li>\n";
            continue;
        }
        $closeList();
        $out .= '<p>' . richInline($line) . "</p>\n";
    }
    $closeList();
    return $out;
}

function materialLabel(string $m, string $obs): string {
    if ($m === 'cliente') return 'O material será fornecido pelo CONTRATANTE.';
    if ($m === 'outro')   return $obs !== '' ? proposalText($obs) : 'A definir entre as partes.';
    return 'O material será fornecido pela AXION INDUSTRIAL LTDA.';
}

$tipo = $p['tipo'];
$docKind = match ($tipo) {
    'grande'        => 'Proposta Técnica',
    'personalizada' => trim($g('titulo_documento')) !== '' ? mb_convert_case($g('titulo_documento'), MB_CASE_TITLE, 'UTF-8') : 'Proposta Comercial',
    default         => 'Proposta Comercial',
};
$filled = fn($k) => trim((string)$g($k)) !== '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<link rel="icon" type="image/png" href="/img/logo.png?v=20261019">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Proposta — <?= e($p['cliente_nome']) ?> — Axion</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Calibri','Segoe UI',Arial,sans-serif;color:#1a1a1a;background:#e8e8e8;font-size:14px;line-height:1.55}
.toolbar{position:sticky;top:0;z-index:10;background:#080F1E;color:#fff;padding:12px 20px;display:flex;gap:12px;align-items:center;box-shadow:0 2px 10px rgba(0,0,0,.3)}
.toolbar a,.toolbar button{font-family:'Segoe UI',Arial,sans-serif;font-size:13.5px;font-weight:600;padding:9px 18px;border-radius:8px;border:none;cursor:pointer;text-decoration:none}
.toolbar .back{background:rgba(255,255,255,.08);color:#fff}
.toolbar .pdf{background:linear-gradient(135deg,#E8751A,#FF8F2C);color:#fff;margin-left:auto}
.sheet{max-width:850px;margin:24px auto;background:#fff;padding:38px 46px;box-shadow:0 4px 24px rgba(0,0,0,.25)}
.hdr{display:flex;border:1px solid #444;margin-bottom:22px}
.hdr .logo-cell{width:150px;display:flex;align-items:center;justify-content:center;padding:8px;border-right:1px solid #444}
.hdr .logo-cell img{max-width:100%;max-height:60px}
.hdr .mid-cell{flex:1;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;border-right:1px solid #444;padding:8px;text-align:center}
.hdr .info-cell{width:220px;font-size:11.5px}
.hdr .info-cell div{padding:5px 10px;border-bottom:1px solid #444}
.hdr .info-cell div:last-child{border-bottom:none}
.hdr .info-cell b{font-weight:700}
h1.title{font-size:26px;text-align:center;margin:30px 0 4px;letter-spacing:.5px}
p.subtitle{text-align:center;font-size:15px;font-weight:600;margin-bottom:26px}
.company-name{text-align:center;font-size:19px;font-weight:700;margin:18px 0 6px}
.company-cnpj{text-align:center;font-size:12.5px;color:#444;margin-bottom:22px}
.center-logo{display:block;margin:0 auto 6px;max-height:90px}
h2.sec{font-size:15px;font-weight:700;color:#0D1B3E;border-bottom:2px solid #3AAFE4;padding-bottom:4px;margin:26px 0 10px}
h3.sub{font-size:13.5px;font-weight:700;margin:16px 0 6px}
p{margin-bottom:8px;text-align:justify}
ul{margin:6px 0 12px 22px}
li{margin-bottom:4px}
table.info-tbl{width:100%;border-collapse:collapse;margin-bottom:18px;font-size:13px}
table.info-tbl td{border:1px solid #999;padding:7px 10px}
table.info-tbl td.k{background:#0D1B3E;color:#fff;font-weight:700;width:200px}
table.data-tbl{width:100%;border-collapse:collapse;margin:10px 0 16px;font-size:13px}
table.data-tbl th{background:#0D1B3E;color:#fff;text-align:left;padding:8px 10px;font-size:12px}
table.data-tbl td{border:1px solid #ccc;padding:8px 10px}
.valor-total{font-size:15px;font-weight:700;margin:12px 0}
.sign{margin-top:34px}
.sign b{display:block}
.footer-bar{border-top:3px solid #3AAFE4;margin-top:34px;padding-top:8px;text-align:center;font-size:11px;color:#555}
@media print {
  body{background:#fff}
  .toolbar{display:none}
  .sheet{box-shadow:none;margin:0;max-width:100%;padding:14mm 16mm}
  h2.sec{break-after:avoid}
  .escopo-block, table{break-inside:avoid}
  @page{size:A4;margin:12mm}
}
:root{--corp-navy:#07111f;--corp-blue:#10263d;--corp-orange:#e8751a;--corp-ink:#17212b;--corp-muted:#66717d;--corp-line:#d9dfe5;--corp-soft:#f3f5f7}
body{font-family:'Segoe UI',Arial,sans-serif;color:var(--corp-ink);background:#dfe3e7;font-size:13px}
.toolbar{background:var(--corp-navy);box-shadow:0 2px 10px rgba(0,0,0,.25)}
.toolbar a,.toolbar button{border-radius:3px}
.toolbar .pdf{background:var(--corp-orange)}
.sheet{padding:0 46px 34px;box-shadow:0 8px 40px rgba(7,17,31,.18);overflow:hidden}
.brand-header{margin:0 -46px 30px;padding:24px 46px 22px;background:var(--corp-navy);color:#fff;border-bottom:5px solid var(--corp-orange)}
.brand-top{display:flex;align-items:center;justify-content:space-between;gap:24px}
.brand-logo{width:126px;height:auto;display:block}
.doc-kind{text-align:right;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#c8d1da}
.doc-kind strong{display:block;margin-top:4px;font-size:22px;line-height:1.1;letter-spacing:.5px;color:#fff}
.brand-meta{display:grid;grid-template-columns:1.4fr 1fr 1fr;margin-top:22px;border-top:1px solid rgba(255,255,255,.16);padding-top:14px;gap:20px}
.brand-meta span{display:block;font-size:9px;letter-spacing:1.2px;text-transform:uppercase;color:#91a0ae;margin-bottom:3px}
.brand-meta b{font-size:12px;font-weight:600;color:#fff}
h1.title{font-size:28px;line-height:1.1;text-align:left;margin:28px 0 7px;color:var(--corp-navy);letter-spacing:-.4px}
p.subtitle{text-align:left;font-size:14px;font-weight:600;margin-bottom:24px;color:var(--corp-muted)}
h2.sec{font-size:14px;color:var(--corp-navy);border:0;border-left:4px solid var(--corp-orange);padding:4px 0 4px 11px;margin:28px 0 12px;text-transform:uppercase;letter-spacing:.5px;background:linear-gradient(90deg,var(--corp-soft),transparent)}
h3.sub{font-size:13px;color:var(--corp-blue);margin:17px 0 7px}
.sheet p,.sheet li{text-align:justify}
.sheet .money-observation{text-align:justify}
table.info-tbl,table.data-tbl{border-collapse:separate;border-spacing:0;border:1px solid var(--corp-line);border-radius:4px;overflow:hidden}
table.info-tbl td,table.data-tbl td{border:0;border-bottom:1px solid var(--corp-line);padding:9px 11px;vertical-align:top}
table.info-tbl tr:last-child td,table.data-tbl tr:last-child td{border-bottom:0}
table.info-tbl td.k{background:var(--corp-soft);color:var(--corp-navy);width:185px}
table.data-tbl th{background:var(--corp-blue);padding:9px 11px;font-size:10.5px;text-transform:uppercase;letter-spacing:.6px}
table.data-tbl tbody tr:nth-child(even) td{background:#f8f9fa}
.money-table td:last-child,.money-table th:last-child{text-align:right;width:170px;white-space:nowrap}
.money-observation{margin-top:8px;font-size:12px;line-height:1.6;overflow-wrap:anywhere}
.money-table td:first-child{overflow-wrap:anywhere}
.money-table td:nth-child(2),.money-table th:nth-child(2){width:95px;text-align:center}
.money-total{display:flex;justify-content:space-between;align-items:center;background:var(--corp-navy);color:#fff;padding:14px 16px;margin:-8px 0 16px;border-radius:4px}
.money-total span{font-size:10px;text-transform:uppercase;letter-spacing:1px;color:#b9c4ce}
.money-total strong{font-size:18px}
.sign{padding-top:18px;border-top:1px solid var(--corp-line)}
.sign b{color:var(--corp-navy)}
.footer-bar{border-top:2px solid var(--corp-orange);font-size:9.5px;color:var(--corp-muted)}
.escopo-obs{margin:14px 0 6px;padding:10px 14px;background:var(--corp-soft);border-left:3px solid var(--corp-line);border-radius:3px;break-inside:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.escopo-obs p:last-child{margin-bottom:0}
ol{margin:6px 0 12px 22px}
h4.sub{font-size:12.5px;font-weight:700;color:var(--corp-blue);margin:12px 0 6px}
hr.rich-hr{border:0;border-top:1px solid var(--corp-line);margin:18px 0}
table.rich-tbl{font-size:12px}
table.rich-tbl th{font-size:10px}
table.rich-tbl td{overflow-wrap:anywhere}
@media print{
  body{background:#fff}
  .sheet{padding:0 0 8mm;overflow:visible;margin:0;box-shadow:none}
  .brand-header{margin:0 -6mm 8mm;padding:8mm 6mm 6mm;break-inside:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  h1.title,h2.sec,h3.sub{break-after:avoid}
  table.data-tbl,table.info-tbl{break-inside:auto}
  table.data-tbl tr,table.info-tbl tr{break-inside:avoid}
  h2.sec,table.data-tbl th,.money-total{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  /* A marca ocupa a margem superior somente a partir da segunda página. */
  @page {
    size:A4;
    margin:32mm 16mm 0;
    @top-center {
      content:"axionindustrial";
      background:url('/img/logo.png') center 5mm / 16mm 16mm no-repeat;
      vertical-align:bottom;
      padding-bottom:4mm;
      font-family:'Segoe UI',Arial,sans-serif;
      font-size:9pt;
      font-weight:600;
      color:#07111f;
      -webkit-print-color-adjust:exact;
      print-color-adjust:exact;
    }
  }
  @page :first {
    margin-top:0;
    @top-center { content:none; background:none; }
  }
}
</style>
<script src="/js/admin-proposta-imprimir.js" defer></script>
</head>
<body>

<div class="toolbar">
  <a href="/admin/propostas.php" class="back">← Voltar</a>
  <span style="font-size:13px;color:#B8C4D0">Proposta — <?= e($p['cliente_nome']) ?></span>
  <button type="button" class="pdf" id="baixar-pdf">🖨️ Baixar PDF</button>
</div>

<div class="sheet">

  <header class="brand-header">
    <div class="brand-top">
      <img src="/img/logo.png" class="brand-logo" alt="Axion Industrial">
      <div class="doc-kind">Documento comercial<strong><?= e($docKind) ?></strong></div>
    </div>
    <div class="brand-meta">
      <div><span>Cliente</span><b><?= e($p['cliente_nome']) ?></b></div>
      <div><span>Proposta</span><b><?= e($p['numero'] ?: 'Em elaboração') ?> / Rev. <?= e($p['revisao'] ?: '00') ?></b></div>
      <div><span>Emissão</span><b><?= e($dataFmt ?: 'Não informada') ?></b></div>
    </div>
  </header>

<?php if ($tipo === 'grande'): ?>

  <h1 class="title">PROPOSTA TÉCNICA<br>COMERCIAL</h1>
  <p class="subtitle" style="font-weight:400;font-size:14px">Axion Industrial Ltda</p>
  <p class="subtitle"><?= e($p['objeto'] ?: '') ?></p>

  <p style="font-size:12px;font-weight:700;margin:24px 0 10px">AXION INDUSTRIAL LTDA – CNPJ 63.637.526/0001-05</p>

  <h2 class="sec">1 – Apresentação</h2>
  <p>À</p>
  <p><b><?= e($p['cliente_nome']) ?></b></p>
  <?php if ($p['cliente_cnpj']): ?><p>CNPJ: <?= e($p['cliente_cnpj']) ?></p><?php endif ?>
  <?php if ($p['cliente_contato']): ?><p>A/C: <?= e($p['cliente_contato']) ?>,</p><?php endif ?>
  <p style="margin-top:10px">Prezado(a)<?= $p['cliente_contato'] ? ' ' . e($p['cliente_contato']) : '' ?>,</p>
  <?= paragraphs($g('apresentacao')) ?>
  <p style="margin-top:14px"><?= e($g('cidade_assinatura','Matozinhos')) ?><?= $dataExtenso ? ', ' . $dataExtenso . '.' : '.' ?></p>
  <p style="margin-top:14px">Atenciosamente,</p>
  <div class="sign">
    <b><?= e($g('resp_nome')) ?></b>
    <span><?= e($g('resp_cargo')) ?></span><br>
    <span>Axion Industrial Ltda</span><br>
    <span><?= e($g('resp_tel')) ?></span>
  </div>

  <h2 class="sec">2 – Introdução</h2>
  <h3 class="sub">2.1 Objetivo</h3>
  <?= paragraphs($g('objetivo')) ?>

  <h3 class="sub">2.2 Endereços para Entrega, Fabricação e Faturamento</h3>
  <p>Unidade fabril (entrega, fabricação, montagem, tratamento de superfície e pintura):</p>
  <p><?= e($g('end_entrega_rua')) ?> — <?= e($g('end_entrega_bairro')) ?> — <?= e($g('end_entrega_cidade')) ?> — CEP <?= e($g('end_entrega_cep')) ?></p>
  <p style="margin-top:10px"><b>Endereço para faturamento</b> (sede administrativa):</p>
  <p><?= e($g('end_fat_rua')) ?> — <?= e($g('end_fat_bairro')) ?> — <?= e($g('end_fat_cidade')) ?> — CEP <?= e($g('end_fat_cep')) ?></p>

  <h2 class="sec">3 – Escopo dos Serviços</h2>
  <?php $n = 1; foreach ($g('escopo', []) as $item): ?>
    <div class="escopo-block">
      <h3 class="sub">3.<?= $n++ ?> <?= e($item['titulo']) ?></h3>
      <ul>
        <li><b>Valor:</b> <?= proposalText($item['valor']) ?></li>
        <?= bullets($item['corpo']) ?>
      </ul>
    </div>
  <?php endforeach ?>

  <?php if (trim($g('obs_escopo'))): ?>
    <div class="escopo-obs">
      <p><b>Observações sobre o escopo:</b></p>
      <?= paragraphs($g('obs_escopo')) ?>
    </div>
  <?php endif ?>

  <div class="escopo-block">
    <h3 class="sub">3.<?= $n ?> Armazenamento e Embalagem</h3>
    <?= paragraphs($g('armazenamento')) ?>
    <ul>
      <li>Área coberta de pintura: <?= e($g('area_pintura')) ?></li>
      <li>Área externa para peças expostas: <?= e($g('area_externa')) ?></li>
    </ul>
  </div>

  <h2 class="sec">4 – Prazo de Execução</h2>
  <?= paragraphs($g('prazo_execucao')) ?>
  <?php if ($g('data_inicio')): ?>
    <p>A AXION declara-se disponível para início de fabricação a partir de <b><?= e($g('data_inicio')) ?></b>.</p>
  <?php endif ?>

  <h2 class="sec">5 – Valores</h2>
  <p>Os valores dos serviços serão apurados conforme abaixo:</p>
  <ul>
    <?php foreach ($g('escopo', []) as $item): ?>
      <li><?= e($item['titulo']) ?>: <?= proposalText($item['valor']) ?></li>
    <?php endforeach ?>
  </ul>
  <p>A medição será realizada com base em ticket de balança ou boletim de medição, conforme o tipo de serviço.</p>

  <h2 class="sec">6 – Condições de Pagamento</h2>
  <ul><?= bullets($g('condicao_pagamento')) ?></ul>
  <p><b>Fornecimento de material:</b> <?= materialLabel($g('material','axion'), $g('material_obs')) ?></p>
  <p style="margin-top:10px"><i>A emissão das Notas Fiscais de faturamento ocorrerá somente após a conclusão da fabricação das peças, devidamente conferidas, pesadas e aprovadas, conforme os respectivos Boletins de Medição.</i></p>

  <h2 class="sec">7 – Exclusões de Fornecimento</h2>
  <p>Não fazem parte do escopo desta proposta, salvo acordo formal entre as partes:</p>
  <ul><?= bullets($g('exclusoes')) ?></ul>

  <h2 class="sec">8 – Responsabilidade da Contratada (Axion Industrial Ltda)</h2>
  <ul><?= bullets($g('resp_contratada')) ?></ul>

  <h2 class="sec">9 – Responsabilidade da Contratante (<?= e($p['cliente_nome']) ?>)</h2>
  <ul><?= bullets($g('resp_contratante')) ?></ul>

  <h2 class="sec">10 – Comentários Gerais</h2>
  <?= paragraphs($g('comentarios')) ?>
  <?php if (trim($g('observacoes'))): ?>
    <h3 class="sub">Observações</h3>
    <?= paragraphs($g('observacoes')) ?>
  <?php endif ?>

  <div class="sign" style="margin-top:26px">
    <b>Axion Industrial Ltda</b>
    <span><?= e($g('cidade_assinatura','Matozinhos')) ?> – MG</span><br>
    <span>Telefone: <?= e($g('resp_tel')) ?></span>
  </div>

  <div class="footer-bar">AXION INDUSTRIAL LTDA &nbsp;·&nbsp; Contatos: (31) 97191-9658 &nbsp;|&nbsp; (31) 97159-4583</div>

<?php elseif ($tipo === 'personalizada'): /* ── PERSONALIZADA ─────────── */ ?>

  <h1 class="title" style="font-size:22px"><?= e(mb_strtoupper(trim($g('titulo_documento')) ?: 'PROPOSTA COMERCIAL', 'UTF-8')) ?></h1>
  <?php if ($p['objeto']): ?><p class="subtitle"><?= e(mb_strtoupper($p['objeto'], 'UTF-8')) ?></p><?php endif ?>

  <table class="info-tbl">
    <tr><td class="k">Cliente</td><td><?= e($p['cliente_nome']) ?></td></tr>
    <?php if ($p['cliente_contato']): ?><tr><td class="k">A/C</td><td><?= e($p['cliente_contato']) ?></td></tr><?php endif ?>
    <?php if ($p['cliente_cnpj']): ?><tr><td class="k">CNPJ do Cliente</td><td><?= e($p['cliente_cnpj']) ?></td></tr><?php endif ?>
    <tr><td class="k">Data</td><td><?= e($dataFmt ?: '—') ?></td></tr>
    <tr><td class="k">Proponente</td><td>AXION INDUSTRIAL LTDA</td></tr>
    <tr><td class="k">CNPJ</td><td>63.637.526/0001-05</td></tr>
  </table>

  <?php $n = 1; foreach ($g('secoes', []) as $sec): $t = trim($sec['titulo'] ?? ''); ?>
    <?php if ($t !== ''): ?>
      <h2 class="sec"><?= preg_match('/^\d/', $t) ? '' : ($n . '. ') ?><?= e($t) ?></h2>
      <?php $n++; ?>
    <?php endif ?>
    <?php if (($sec['formato'] ?? '') === 'lista'): ?>
      <ul><?= bullets($sec['conteudo'] ?? '') ?></ul>
    <?php else: ?>
      <?= richText($sec['conteudo'] ?? '') ?>
    <?php endif ?>
  <?php endforeach ?>

  <?php if ($g('assinatura_padrao', '1') !== '0'): ?>
  <div class="sign" style="text-align:center;margin-top:34px">
    <p>Atenciosamente,</p>
    <b>AXION INDUSTRIAL LTDA</b>
    <span>CNPJ: 63.637.526/0001-05</span>
  </div>
  <?php endif ?>

  <div class="footer-bar">AXION INDUSTRIAL LTDA &nbsp;·&nbsp; Contatos: (31) 97191-9658 &nbsp;|&nbsp; (31) 97159-4583</div>

<?php else: /* ── PADRÃO COMERCIAL (pequena) ── seções vazias não aparecem ── */ ?>

  <h1 class="title" style="font-size:22px">PROPOSTA COMERCIAL</h1>
  <p class="subtitle"><?= e(mb_strtoupper($p['objeto'] ?: '', 'UTF-8')) ?></p>

  <table class="info-tbl">
    <tr><td class="k">Cliente</td><td><?= e($p['cliente_nome']) ?></td></tr>
    <?php if ($p['cliente_contato']): ?><tr><td class="k">A/C</td><td><?= e($p['cliente_contato']) ?></td></tr><?php endif ?>
    <?php if ($p['cliente_cnpj']): ?><tr><td class="k">CNPJ do Cliente</td><td><?= e($p['cliente_cnpj']) ?></td></tr><?php endif ?>
    <tr><td class="k">Data</td><td><?= e($dataFmt ?: '—') ?></td></tr>
    <tr><td class="k">Proponente</td><td>AXION INDUSTRIAL LTDA</td></tr>
    <tr><td class="k">CNPJ</td><td>63.637.526/0001-05</td></tr>
  </table>

  <?php $n = 1; ?>
  <?php if ($filled('apresentacao')): ?>
    <h2 class="sec"><?= $n++ ?>. Apresentação</h2>
    <p>Prezados,</p>
    <?= paragraphs($g('apresentacao')) ?>
  <?php endif ?>

  <?php $itens = $g('itens', []); ?>
  <?php if ($itens || $filled('fornecimento') || $filled('obs_escopo')): ?>
    <h2 class="sec"><?= $n++ ?>. Escopo de Fornecimento</h2>
    <?php if ($itens): ?>
      <p>A presente proposta contempla a fabricação dos seguintes componentes:</p>
      <table class="data-tbl">
        <tr><th>Descrição</th><th>Desenho</th><th>Posição</th></tr>
        <?php foreach ($itens as $item): ?>
          <tr><td><?= proposalText($item['descricao']) ?></td><td><?= e($item['desenho']) ?></td><td><?= e($item['posicao']) ?></td></tr>
        <?php endforeach ?>
      </table>
    <?php endif ?>
    <?php if ($filled('fornecimento')): ?>
      <p><b>O fornecimento contempla:</b></p>
      <ul><?= bullets($g('fornecimento')) ?></ul>
    <?php endif ?>
    <?php if ($filled('obs_escopo')): ?>
      <div class="escopo-obs">
        <p><b>Observações sobre o escopo:</b></p>
        <?= paragraphs($g('obs_escopo')) ?>
      </div>
    <?php endif ?>
  <?php endif ?>

  <h2 class="sec"><?= $n ?>. Valor</h2>
  <?php
    $valores = $g('valores', []);
    if (!$valores && $g('valor_total')) {
        $valores = [['descricao' => 'Valor total da proposta', 'valor' => $g('valor_total')]];
    }
  ?>
  <?php if ($valores): ?>
    <table class="data-tbl money-table">
      <thead><tr><th>Composição comercial</th><th>Quantidade</th><th>Valor</th></tr></thead>
      <tbody>
      <?php foreach ($valores as $valor): ?>
        <tr>
          <td><?= proposalText($valor['descricao'] ?: 'Item comercial') ?><?php if (trim($valor['observacao'] ?? '')): ?><div class="money-observation"><b>Observação:</b> <?= nl2br(proposalText($valor['observacao'])) ?></div><?php endif ?></td>
          <td><?= e($valor['quantidade'] ?? '') ?: '—' ?></td>
          <td>R$ <?= proposalText($valor['valor'] ?: '—') ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
  <?php if ($filled('valor_total')): ?>
    <div class="money-total"><span>Valor total da proposta</span><strong>R$ <?= proposalText($g('valor_total')) ?></strong></div>
  <?php endif ?>
  <?php if ($filled('obs_fiscal')): ?><p><b>Observação fiscal:</b> <?= nl2br(proposalText($g('obs_fiscal'))) ?></p><?php endif ?>

  <h3 class="sub"><?= $n++ ?>.1. Dados Fiscais para Emissão de Nota</h3>
  <table class="data-tbl">
    <tr><th>Regime Tributário</th><td><?= e($g('regime_tributario', 'Lucro Presumido')) ?></td></tr>
    <tr><th>ICMS</th><td><?= e($g('icms', '18%')) ?></td></tr>
    <tr><th>PIS</th><td><?= e($g('pis')) ?></td></tr>
    <tr><th>COFINS</th><td><?= e($g('cofins')) ?></td></tr>
    <tr><th>ISS</th><td><?= e($g('iss')) ?></td></tr>
    <tr><th>Retenção de INSS na nota de serviço de obra</th><td><?= e($g('inss')) ?></td></tr>
  </table>

  <h2 class="sec"><?= $n++ ?>. Condições Comerciais</h2>
  <table class="data-tbl">
    <?php if ($filled('condicao_pagamento')): ?><tr><th style="width:220px">Condição de pagamento</th><td><?= nl2br(proposalText($g('condicao_pagamento'))) ?></td></tr><?php endif ?>
    <?php if ($filled('prazo_entrega')): ?><tr><th style="width:220px">Prazo de entrega</th><td><?= nl2br(proposalText($g('prazo_entrega'))) ?></td></tr><?php endif ?>
    <?php if ($filled('frete')): ?><tr><th style="width:220px">Frete</th><td><?= proposalText($g('frete')) ?></td></tr><?php endif ?>
    <?php if ($filled('validade')): ?><tr><th style="width:220px">Validade da proposta</th><td><?= proposalText($g('validade')) ?></td></tr><?php endif ?>
    <tr><th style="width:220px">Fornecimento de material</th><td><?= materialLabel($g('material','axion'), $g('material_obs')) ?></td></tr>
  </table>

  <?php if ($filled('resp_contratada')): ?>
    <h2 class="sec"><?= $n++ ?>. Responsabilidades da AXION</h2>
    <ul><?= bullets($g('resp_contratada')) ?></ul>
  <?php endif ?>

  <?php if ($filled('resp_contratante')): ?>
    <h2 class="sec"><?= $n++ ?>. Responsabilidades da Contratante – <?= e($p['cliente_nome']) ?></h2>
    <ul><?= bullets($g('resp_contratante')) ?></ul>
  <?php endif ?>

  <?php if ($filled('exclusoes')): ?>
    <h2 class="sec"><?= $n++ ?>. Exclusões</h2>
    <ul><?= bullets($g('exclusoes')) ?></ul>
  <?php endif ?>

  <?php if ($filled('observacoes')): ?>
    <h2 class="sec">Observações</h2>
    <?= paragraphs($g('observacoes')) ?>
  <?php endif ?>

  <div class="sign" style="text-align:center;margin-top:34px">
    <p>Atenciosamente,</p>
    <b>AXION INDUSTRIAL LTDA</b>
    <span>CNPJ: 63.637.526/0001-05</span>
  </div>

  <div class="footer-bar">AXION INDUSTRIAL LTDA &nbsp;·&nbsp; Contatos: (31) 97191-9658 &nbsp;|&nbsp; (31) 97159-4583</div>

<?php endif ?>


</div>
</body>
</html>
