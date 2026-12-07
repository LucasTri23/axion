<?php
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_financeiro_filtros.php';
require_once __DIR__ . '/_folha_pagamentos.php';

if (($_GET['visao'] ?? '') === 'financeiro') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $query = http_build_query(array_diff_key($_GET, ['visao' => true]));
        redirect('/admin/financeiro.php' . ($query === '' ? '' : '?' . $query));
    }
    require __DIR__ . '/_financeiro_visao_geral.php';
    return;
}

$db = db();
$tz = new DateTimeZone('America/Sao_Paulo');
$now = new DateTimeImmutable('now', $tz);
$today = $now->format('Y-m-d');
$in7 = $now->modify('+7 days')->format('Y-m-d');
$in14 = $now->modify('+14 days')->format('Y-m-d');
$open = "UPPER(TRIM(COALESCE(situacao,''))) <> 'OK'";

// ── Contas a pagar e a receber em aberto ─────────────────────────
$s = $db->prepare("SELECT
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento < ? THEN 1 ELSE 0 END),0) venc_n,
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento < ? THEN valor_saida ELSE 0 END),0) venc_v,
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento = ? THEN 1 ELSE 0 END),0) hoje_n,
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento = ? THEN valor_saida ELSE 0 END),0) hoje_v,
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento > ? AND vencimento <= ? THEN 1 ELSE 0 END),0) prox_n,
    COALESCE(SUM(CASE WHEN tipo='SAIDA' AND vencimento > ? AND vencimento <= ? THEN valor_saida ELSE 0 END),0) prox_v,
    COALESCE(SUM(CASE WHEN tipo='ENTRADA' THEN 1 ELSE 0 END),0) rec_n,
    COALESCE(SUM(CASE WHEN tipo='ENTRADA' THEN valor_entrada ELSE 0 END),0) rec_v,
    COALESCE(SUM(CASE WHEN tipo='ENTRADA' AND vencimento < ? THEN valor_entrada ELSE 0 END),0) rec_atraso
    FROM centro_lancamentos WHERE $open");
$s->execute([$today, $today, $today, $today, $today, $in7, $today, $in7, $today]);
$k = $s->fetch();

// Agenda: vencidas + próximos 14 dias
$s = $db->prepare("SELECT id, descricao, cliente_fornecedor, nfe, parcela, vencimento, valor_saida
    FROM centro_lancamentos WHERE tipo='SAIDA' AND $open AND vencimento IS NOT NULL AND vencimento <= ?
    ORDER BY vencimento, id");
$s->execute([$in14]);
$agenda = ['atrasadas' => [], 'dias' => []];
foreach ($s->fetchAll() as $r) {
    if ($r['vencimento'] < $today) $agenda['atrasadas'][] = $r;
    else $agenda['dias'][$r['vencimento']][] = $r;
}

// A receber: em aberto, mais antigos primeiro
$s = $db->prepare("SELECT id, descricao, cliente_fornecedor, nfe, vencimento, valor_entrada, observacao
    FROM centro_lancamentos WHERE tipo='ENTRADA' AND $open
    ORDER BY (vencimento IS NULL), vencimento, id LIMIT 6");
$s->execute();
$receber = $s->fetchAll();

// Projeção semanal (próximas 8 semanas, pela data de vencimento)
$weekStart = $now->modify('monday this week');
$weeks = [];
for ($i = 0; $i < 8; $i++) {
    $a = $weekStart->modify("+$i week");
    $weeks[] = ['ini' => $a->format('Y-m-d'), 'fim' => $a->modify('+6 days')->format('Y-m-d'), 'out' => 0.0, 'in' => 0.0];
}
$s = $db->prepare("SELECT vencimento, valor_entrada, valor_saida FROM centro_lancamentos
    WHERE $open AND vencimento >= ? AND vencimento <= ?");
$s->execute([$weeks[0]['ini'], $weeks[7]['fim']]);
foreach ($s->fetchAll() as $r) {
    $idx = intdiv((int)(new DateTimeImmutable($r['vencimento'], $tz))->diff($weekStart)->days, 7);
    if (isset($weeks[$idx])) { $weeks[$idx]['out'] += (float)$r['valor_saida']; $weeks[$idx]['in'] += (float)$r['valor_entrada']; }
}
$weekMax = max(1, ...array_map(fn($w) => max($w['out'], $w['in']), $weeks));

// Folha da competência atual
$mes = $now->format('Y-m');
$folha = ['previsto' => 0, 'pago' => 0, 'confirmar' => 0, 'pessoas' => 0];
foreach (folhaPagamentosCompetencia($db, $mes) as $pg) {
    $folha['previsto'] += folhaCentavos($pg['valor']) + folhaCentavos($pg['vale_transporte']);
    $folha['pago'] += folhaCentavos($pg['valor_pago'] ?? '0');
    $folha['confirmar'] += $pg['situacao_pagamento'] === 'a_confirmar' ? 1 : 0;
    $folha['pessoas']++;
}
$folhaPct = $folha['previsto'] > 0 ? min(100, round($folha['pago'] / $folha['previsto'] * 100)) : 0;

// Comercial
$novos = (int)$db->query("SELECT COUNT(*) FROM quotes WHERE status='novo'")->fetchColumn();
$andam = (int)$db->query("SELECT COUNT(*) FROM quotes WHERE status='andamento'")->fetchColumn();
$pedidos = $db->query("SELECT id, name, company, service, status, created_at FROM quotes ORDER BY created_at DESC LIMIT 5")->fetchAll();
// Produção: OS em andamento, ordenadas pelo prazo (atrasadas primeiro)
$prodOs = null;
try {
    require_once __DIR__ . '/_producao_painel.php';
    if (prodReady($db)) {
        $resumos = prodResumoOs($db);
        $prodOs = [];
        foreach ($db->query('SELECT id, numero, cliente, titulo, prazo FROM producao_os') as $o) {
            $r = $resumos[(int)$o['id']] ?? ['concluida' => false, 'avanco' => 0];
            if ($r['concluida']) continue;
            [$o['cls'], $o['txt']] = prodPrazo($o['prazo'], false);
            $o['avanco'] = $r['avanco'];
            $prodOs[] = $o;
        }
        usort($prodOs, fn($x, $y) => [($x['prazo'] ?: '9999'), $x['numero']] <=> [($y['prazo'] ?: '9999'), $y['numero']]);
    }
} catch (Throwable $e) { $prodOs = null; }
$prodAtrasadas = $prodOs ? count(array_filter($prodOs, fn($o) => $o['cls'] === 'late')) : 0;
$statusLabel = ['novo' => ['b-novo', 'Novo'], 'andamento' => ['b-andamento', 'Em andamento'],
    'concluido' => ['b-concluido', 'Concluído'], 'cancelado' => ['b-cancelado', 'Cancelado']];

$hora = (int)$now->format('G');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$nome = ucfirst((string)($_SESSION['username'] ?? ''));
$dias = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$dataLonga = $dias[(int)$now->format('w')] . ', ' . $now->format('j') . ' de ' . $meses[(int)$now->format('n')];
$diaCurto = function (string $d) use ($tz, $today, $dias): string {
    $dt = new DateTimeImmutable($d, $tz);
    if ($d === $today) return 'Hoje';
    if ($d === (new DateTimeImmutable($today, $tz))->modify('+1 day')->format('Y-m-d')) return 'Amanhã';
    return mb_substr($dias[(int)$dt->format('w')], 0, 3) . ' · ' . $dt->format('d/m');
};
$contas = '/admin/financeiro_fluxo.php?visao=contas&tipo=SAIDA';
$baixada = filter_var($_GET['baixada'] ?? null, FILTER_VALIDATE_INT) ?: 0;

/** Linha da agenda com botão de baixa que volta para o painel. */
function agendaLinha(array $r): void { ?>
  <div class="agenda-row">
    <div class="who">
      <strong><?= e($r['cliente_fornecedor'] ?: $r['descricao']) ?></strong>
      <span><?= e(implode(' · ', array_filter([$r['cliente_fornecedor'] ? $r['descricao'] : '', $r['nfe'] && $r['nfe'] !== '-' ? 'NF ' . $r['nfe'] : '', $r['parcela'] ? 'Parc. ' . $r['parcela'] : '']))) ?></span>
    </div>
    <span class="val"><?= e(brl($r['valor_saida'])) ?></span>
    <form method="POST" action="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=SAIDA" data-confirm="Marcar como paga: <?= e(($r['cliente_fornecedor'] ?: $r['descricao']) . ' — ' . brl($r['valor_saida'])) ?>?">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="quitar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="retorno" value="painel">
      <button class="btn btn-success btn-sm" type="submit"><?= icon('check') ?>Pagar</button>
    </form>
  </div>
<?php }

layout_start('Painel', 'index');
?>

<?php if ($baixada): ?><div class="alert alert-success">Pagamento registrado. A conta saiu da agenda.</div><?php endif ?>

<div class="hello">
  <div>
    <span class="eyebrow"><?= e($dataLonga) ?></span>
    <h2><?= e($saudacao . ($nome ? ', ' . $nome : '')) ?></h2>
    <p>Resumo do que precisa de atenção no financeiro e no comercial.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-ghost" href="/admin/financeiro_importar.php"><?= icon('upload') ?>Importar planilha</a>
    <a class="btn btn-primary" href="/admin/financeiro_fluxo.php?novo_lancamento=1#form-lancamento"><?= icon('plus') ?>Novo lançamento</a>
  </div>
</div>

<div class="stat-grid">
  <a class="stat is-red" href="<?= $contas ?>&amp;status=vencido">
    <span class="stat-top">Contas vencidas<?= icon('alert') ?></span>
    <strong><?= e(brl($k['venc_v'])) ?></strong>
    <small><?= (int)$k['venc_n'] ?> conta(s) em atraso</small>
  </a>
  <a class="stat is-orange" href="<?= $contas ?>&amp;status=hoje">
    <span class="stat-top">Vencem hoje<?= icon('clock') ?></span>
    <strong><?= e(brl($k['hoje_v'])) ?></strong>
    <small><?= (int)$k['hoje_n'] ?> conta(s)</small>
  </a>
  <a class="stat is-yellow" href="<?= $contas ?>&amp;status=proximos&amp;limite=7">
    <span class="stat-top">Próximos 7 dias<?= icon('calendar') ?></span>
    <strong><?= e(brl($k['prox_v'])) ?></strong>
    <small><?= (int)$k['prox_n'] ?> conta(s) a pagar</small>
  </a>
  <a class="stat is-green" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=ENTRADA&amp;status=pendente">
    <span class="stat-top">A receber em aberto<?= icon('in') ?></span>
    <strong><?= e(brl($k['rec_v'])) ?></strong>
    <small><?= (int)$k['rec_n'] ?> lançamento(s)<?= (float)$k['rec_atraso'] > 0 ? ' · ' . e(brl($k['rec_atraso'])) . ' em atraso' : '' ?></small>
  </a>
</div>

<?php
require_once __DIR__ . '/_financeiro_semana.php';
echo financeiroSemanaHtml($db, 'SAIDA', $_GET['semana'] ?? null, function (array $p): string {
    if (isset($p['_lista'])) {
        unset($p['_lista'], $p['semana']);
        return '/admin/financeiro_fluxo.php?' . http_build_query(array_filter(['visao' => 'contas', 'tipo' => 'SAIDA'] + $p, fn($v) => $v !== null)) . '#lista';
    }
    return '/admin/index.php' . (!empty($p['semana']) ? '?semana=' . rawurlencode($p['semana']) : '');
});
?>
<div class="dash-grid">
  <div class="dash-col">
    <section class="card" id="agenda" aria-labelledby="agenda-t">
      <div class="card-head">
        <h2 class="card-title" id="agenda-t"><?= icon('calendar') ?>Agenda de pagamentos</h2>
        <a class="card-link" href="<?= $contas ?>&amp;status=pendente">Todas as contas a pagar →</a>
      </div>
      <?php if (!$agenda['atrasadas'] && !$agenda['dias']): ?>
        <div class="empty"><div class="empty-icon">✓</div><p>Nada vencido e nenhum pagamento nas próximas duas semanas.</p></div>
      <?php endif ?>
      <?php if ($agenda['atrasadas']):
        $tot = array_sum(array_column($agenda['atrasadas'], 'valor_saida')); ?>
        <div class="agenda-day">
          <div class="agenda-date"><strong class="is-late">Vencidas · <?= count($agenda['atrasadas']) ?></strong><span><?= e(brl($tot)) ?></span></div>
          <?php foreach (array_slice($agenda['atrasadas'], 0, 6) as $r) agendaLinha($r); ?>
          <?php if (count($agenda['atrasadas']) > 6): ?>
            <a class="card-link" href="<?= $contas ?>&amp;status=vencido">+ <?= count($agenda['atrasadas']) - 6 ?> vencida(s) — ver todas →</a>
          <?php endif ?>
        </div>
      <?php endif ?>
      <?php foreach ($agenda['dias'] as $dia => $rows): ?>
        <div class="agenda-day">
          <div class="agenda-date"><strong class="<?= $dia === $today ? 'is-today' : '' ?>"><?= e($diaCurto($dia)) ?></strong><span><?= e(brl(array_sum(array_column($rows, 'valor_saida')))) ?></span></div>
          <?php foreach ($rows as $r) agendaLinha($r); ?>
        </div>
      <?php endforeach ?>
    </section>

    <section class="card" aria-labelledby="proj-t">
      <div class="card-head">
        <h2 class="card-title" id="proj-t"><?= icon('chart') ?>Próximas 8 semanas</h2>
        <div class="legend"><span><i style="background:#e0636f"></i>A pagar</span><span><i style="background:#34c98b"></i>A receber</span></div>
      </div>
      <p class="text-muted">Contas em aberto pela data de vencimento. Vencidas não entram no gráfico.</p>
      <div class="week-chart" role="img" aria-label="Contas a pagar e a receber por semana">
        <?php foreach ($weeks as $w): ?>
          <div class="week-col" title="<?= e(date('d/m', strtotime($w['ini'])) . ' a ' . date('d/m', strtotime($w['fim'])) . ' — pagar ' . brl($w['out']) . ' · receber ' . brl($w['in'])) ?>">
            <div class="week-bars">
              <i class="out" style="height:<?= round($w['out'] / $weekMax * 100, 1) ?>%"></i>
              <i class="in" style="height:<?= round($w['in'] / $weekMax * 100, 1) ?>%"></i>
            </div>
            <span><?= e(date('d/m', strtotime($w['ini']))) ?></span>
          </div>
        <?php endforeach ?>
      </div>
    </section>
  </div>

  <div class="dash-col">
    <section class="card" aria-labelledby="rec-t">
      <div class="card-head">
        <h2 class="card-title" id="rec-t"><?= icon('in') ?>A receber</h2>
        <a class="card-link" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=ENTRADA&amp;status=pendente">Conferir →</a>
      </div>
      <?php if (!$receber): ?>
        <p class="text-muted">Nenhuma entrada em aberto.</p>
      <?php else: ?>
        <div class="mini-list">
          <?php foreach ($receber as $r): $late = $r['vencimento'] && $r['vencimento'] < $today; ?>
            <a class="mini-item" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=ENTRADA&amp;status=pendente&amp;destaque=<?= (int)$r['id'] ?>#conta-<?= (int)$r['id'] ?>">
              <div>
                <strong><?= e($r['cliente_fornecedor'] ?: $r['descricao']) ?></strong>
                <span><?= e(trim(($r['nfe'] && $r['nfe'] !== '-' ? 'NF ' . $r['nfe'] . ' · ' : '') . ($r['vencimento'] ? date('d/m/Y', strtotime($r['vencimento'])) : 'Sem vencimento') . ($r['observacao'] ? ' · ' . $r['observacao'] : ''))) ?></span>
              </div>
              <div class="val" style="color:<?= $late ? 'var(--yellow)' : 'var(--green)' ?>"><?= e(brl($r['valor_entrada'])) ?></div>
            </a>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </section>

    <section class="card" aria-labelledby="folha-t">
      <div class="card-head">
        <h2 class="card-title" id="folha-t"><?= icon('users') ?>Folha de <?= e($meses[(int)$now->format('n')]) ?></h2>
        <a class="card-link" href="/admin/financeiro_folha.php?mes=<?= e($mes) ?>#folha-mensal">Abrir folha →</a>
      </div>
      <?php if (!$folha['pessoas']): ?>
        <p class="text-muted">Nenhum pagamento lançado nesta competência ainda.</p>
      <?php else: ?>
        <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:10px">
          <div><span class="text-muted">Pago</span><div class="kpi-val g" style="font-size:22px"><?= e(brl($folha['pago'] / 100)) ?></div></div>
          <div style="text-align:right"><span class="text-muted">Previsto</span><div class="kpi-val" style="font-size:22px"><?= e(brl($folha['previsto'] / 100)) ?></div></div>
        </div>
        <div class="progress" aria-label="<?= $folhaPct ?>% pago"><i style="width:<?= $folhaPct ?>%"></i></div>
        <p class="text-muted" style="margin-top:10px"><?= $folha['pessoas'] ?> lançamento(s)<?= $folha['confirmar'] ? ' · ' . $folha['confirmar'] . ' a confirmar' : '' ?></p>
      <?php endif ?>
    </section>

    <?php if ($prodOs !== null): ?>
    <section class="card" aria-labelledby="prod-t">
      <div class="card-head">
        <h2 class="card-title" id="prod-t"><?= icon('factory') ?>Produção</h2>
        <a class="card-link" href="/admin/producao.php">Abrir PCP →</a>
      </div>
      <p class="text-muted" style="margin:-6px 0 8px"><?= count($prodOs) ?> OS em andamento<?= $prodAtrasadas ? ' · <b style="color:var(--red)">' . $prodAtrasadas . ' atrasada(s)</b>' : '' ?></p>
      <?php if (!$prodOs): ?>
        <p class="text-muted">Nenhuma OS em andamento.</p>
      <?php else: ?>
        <div class="mini-list">
          <?php foreach (array_slice($prodOs, 0, 5) as $o): ?>
            <a class="mini-item" href="/admin/producao.php?os=<?= (int)$o['id'] ?>">
              <div style="flex:1;min-width:0"><strong>OS <?= e($o['numero']) ?> · <?= e($o['cliente']) ?></strong>
                <span style="display:flex;align-items:center;gap:8px"><span class="progress" style="flex:1;margin:0"><i style="width:<?= round($o['avanco'], 1) ?>%"></i></span><?= e(prodFmtPct($o['avanco'])) ?></span></div>
              <span class="badge <?= ['late' => 'b-cancelado', 'soon' => 'b-andamento'][$o['cls']] ?? 'b-concluido' ?>"><?= e($o['txt']) ?></span>
            </a>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </section>
    <?php endif ?>
    <section class="card" aria-labelledby="ped-t">
      <div class="card-head">
        <h2 class="card-title" id="ped-t"><?= icon('inbox') ?>Pedidos de orçamento</h2>
        <a class="card-link" href="/admin/quotes.php">Ver todos →</a>
      </div>
      <p class="text-muted" style="margin:-6px 0 8px"><?= $novos ?> novo(s) · <?= $andam ?> em andamento</p>
      <?php if (!$pedidos): ?>
        <p class="text-muted">Nenhum pedido recebido pelo site ainda.</p>
      <?php else: ?>
        <div class="mini-list">
          <?php foreach ($pedidos as $q): [$cls, $lbl] = $statusLabel[$q['status']] ?? ['b-novo', 'Novo']; ?>
            <a class="mini-item" href="/admin/quotes.php?id=<?= (int)$q['id'] ?>">
              <div><strong><?= e($q['name']) ?></strong><span><?= e(trim(($q['company'] ?: '') . ($q['company'] && $q['service'] ? ' · ' : '') . ($q['service'] ?: ''))) ?: '&nbsp;' ?></span></div>
              <span class="badge <?= $cls ?>"><?= $lbl ?></span>
            </a>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </section>

    <section class="card" aria-label="Atalhos">
      <div class="quick-grid">
        <a class="quick" href="/admin/financeiro_fluxo.php?novo_lancamento=1#form-lancamento"><?= icon('out') ?>Conta a pagar</a>
        <a class="quick" href="/admin/financeiro_fluxo.php?novo_lancamento=1&amp;tipo=ENTRADA#form-lancamento"><?= icon('in') ?>Conta a receber</a>
        <a class="quick" href="/admin/propostas.php"><?= icon('file') ?>Nova proposta</a>
        <a class="quick" href="/admin/producao.php"><?= icon('factory') ?>Produção</a>
      </div>
    </section>
  </div>
</div>

<?php layout_end(); ?>
