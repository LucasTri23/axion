<?php
/**
 * Semana de pagamentos/recebimentos: o que vence em cada dia (segunda a domingo) e quanto.
 * Uso: echo financeiroSemanaHtml($db, 'SAIDA', $_GET['semana'] ?? '', $linkBase);
 */
require_once __DIR__ . '/_financeiro_filtros.php';

/** Segunda-feira da semana pedida (ou da semana atual). */
function financeiroSemanaInicio(?string $pedida): DateTimeImmutable {
    $hoje = new DateTimeImmutable(financeiroHoje());
    $base = is_string($pedida) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pedida) && strtotime($pedida) ? new DateTimeImmutable($pedida) : $hoje;
    return $base->modify((int)$base->format('N') === 1 ? 'today' : 'monday this week');
}

function financeiroSemanaDados(PDO $db, string $tipo, DateTimeImmutable $segunda, string $os = ''): array {
    $col = $tipo === 'ENTRADA' ? 'valor_entrada' : 'valor_saida';
    $pago = "UPPER(TRIM(COALESCE(situacao,''))) = 'OK'";
    $domingo = $segunda->modify('+6 days');
    $filtroOs = ''; $pOs = [];
    if ($os !== '') { $filtroOs = ' AND ' . financeiroOsSql('os') . ' = ?'; $pOs = [financeiroOsNormal($os)]; }

    $s = $db->prepare("SELECT id, cliente_fornecedor, descricao, nfe, parcela, vencimento, $col AS valor, ($pago) AS pago
        FROM centro_lancamentos WHERE tipo = ? AND vencimento >= ? AND vencimento <= ? AND COALESCE($col,0) > 0$filtroOs
        ORDER BY vencimento, ($pago), $col DESC, id");
    $s->execute(array_merge([$tipo, $segunda->format('Y-m-d'), $domingo->format('Y-m-d')], $pOs));
    $dias = [];
    for ($i = 0; $i < 7; $i++) $dias[$segunda->modify("+$i days")->format('Y-m-d')] = ['aberto' => 0, 'pago' => 0, 'itens' => []];
    $tot = ['aberto' => 0, 'pago' => 0, 'qtd' => 0];
    foreach ($s as $r) {
        $c = (int)round((float)$r['valor'] * 100);
        $k = $r['pago'] ? 'pago' : 'aberto';
        $dias[$r['vencimento']][$k] += $c;
        $dias[$r['vencimento']]['itens'][] = $r + ['centavos' => $c];
        $tot[$k] += $c;
        if (!$r['pago']) $tot['qtd']++;
    }
    // Atrasadas: em aberto com vencimento antes de hoje (fora desta semana ou não).
    $s = $db->prepare("SELECT COUNT(*) AS qtd, COALESCE(SUM($col),0) AS total FROM centro_lancamentos
        WHERE tipo = ? AND NOT ($pago) AND vencimento < ? AND COALESCE($col,0) > 0$filtroOs");
    $s->execute(array_merge([$tipo, financeiroHoje()], $pOs));
    $atr = $s->fetch();
    return ['dias' => $dias, 'tot' => $tot, 'atrasadas' => ['qtd' => (int)$atr['qtd'], 'centavos' => (int)round((float)$atr['total'] * 100)]];
}

/**
 * @param callable $url fn(array $params): string — monta links (semana anterior/próxima e "ver o dia").
 */
function financeiroSemanaHtml(PDO $db, string $tipo, ?string $semana, callable $url, string $os = ''): string {
    $seg = financeiroSemanaInicio($semana);
    $d = financeiroSemanaDados($db, $tipo, $seg, $os);
    $hoje = financeiroHoje();
    $atual = financeiroSemanaInicio(null)->format('Y-m-d') === $seg->format('Y-m-d');
    $pagar = $tipo !== 'ENTRADA';
    $nomes = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    $brl = fn(int $c) => 'R$ ' . number_format($c / 100, 2, ',', '.');
    $max = max(1, ...array_values(array_map(fn($x) => $x['aberto'] + $x['pago'], $d['dias'])));
    ob_start(); ?>
<section class="card fin-semana<?= $pagar ? "" : " is-receber" ?>" id="semana" aria-labelledby="semana-t">
  <div class="fs-head">
    <div>
      <h2 class="card-title" id="semana-t"><?= icon('calendar') ?><?= $atual ? ($pagar ? 'A pagar esta semana' : 'A receber esta semana') : ($pagar ? 'A pagar na semana' : 'A receber na semana') ?></h2>
      <p class="text-muted"><?= e($seg->format('d/m')) ?> a <?= e($seg->modify('+6 days')->format('d/m/Y')) ?></p>
    </div>
    <nav class="fs-nav" aria-label="Trocar semana">
      <a class="btn btn-ghost btn-sm" href="<?= e($url(['semana' => $seg->modify('-7 days')->format('Y-m-d')])) ?>#semana" aria-label="Semana anterior">‹</a>
      <?php if (!$atual): ?><a class="btn btn-ghost btn-sm" href="<?= e($url(['semana' => null])) ?>#semana">Hoje</a><?php endif ?>
      <a class="btn btn-ghost btn-sm" href="<?= e($url(['semana' => $seg->modify('+7 days')->format('Y-m-d')])) ?>#semana" aria-label="Próxima semana">›</a>
    </nav>
  </div>
  <div class="fs-resumo">
    <div class="fs-big"><span><?= $pagar ? 'Falta pagar' : 'Falta receber' ?></span><strong><?= e($brl($d['tot']['aberto'])) ?></strong><small><?= $d['tot']['qtd'] ?> conta(s) em aberto</small></div>
    <div><span><?= $pagar ? 'Já pago' : 'Já recebido' ?></span><strong class="is-ok"><?= e($brl($d['tot']['pago'])) ?></strong></div>
    <div><span>Total da semana</span><strong><?= e($brl($d['tot']['aberto'] + $d['tot']['pago'])) ?></strong></div>
    <?php if ($d['atrasadas']['qtd']): ?>
      <a class="fs-atraso" href="<?= e($url(['semana' => null, 'status' => 'vencido', 'de' => null, 'ate' => null, 'mes' => null, '_lista' => 1])) ?>"><span>Atrasadas</span><strong><?= e($brl($d['atrasadas']['centavos'])) ?></strong><small><?= $d['atrasadas']['qtd'] ?> conta(s) · ver →</small></a>
    <?php endif ?>
  </div>
  <div class="fs-dias">
    <?php $i = 0; foreach ($d['dias'] as $dia => $x): $total = $x['aberto'] + $x['pago']; ?>
      <div class="fs-dia<?= $dia === $hoje ? ' is-hoje' : '' ?><?= $dia < $hoje && $x['aberto'] ? ' is-atraso' : '' ?><?= !$total ? ' is-vazio' : '' ?>">
        <div class="fs-dia-top"><b><?= $nomes[$i++] ?></b><span><?= e(date('d/m', strtotime($dia))) ?></span><?= $dia === $hoje ? '<em>hoje</em>' : '' ?></div>
        <strong class="fs-dia-val"><?= $total ? e($brl($x['aberto'])) : '—' ?></strong>
        <?php if ($x['pago']): ?><small class="fs-dia-pago">+ <?= e($brl($x['pago'])) ?> <?= $pagar ? 'pago' : 'recebido' ?></small><?php endif ?>
        <div class="fs-bar"><i class="o" style="height:<?= round($x['aberto'] / $max * 100) ?>%"></i><i class="p" style="height:<?= round($x['pago'] / $max * 100) ?>%"></i></div>
        <?php if ($x['itens']): ?>
        <ul>
          <?php foreach (array_slice($x['itens'], 0, 4) as $it): ?>
            <li class="<?= $it['pago'] ? 'is-pago' : '' ?>" title="<?= e(trim(($it['descricao'] ?? '') . ($it['nfe'] ? ' · NF ' . $it['nfe'] : '') . ($it['parcela'] ? ' · Parc. ' . $it['parcela'] : ''))) ?>"><span><?= e($it['cliente_fornecedor'] ?: ($it['descricao'] ?: 'Conta #' . $it['id'])) ?></span><b><?= e($brl($it['centavos'])) ?></b></li>
          <?php endforeach ?>
        </ul>
        <?php if (count($x['itens']) > 4): ?><a class="fs-mais" href="<?= e($url(['semana' => null, 'de' => $dia, 'ate' => $dia, 'mes' => null, 'status' => '', '_lista' => 1])) ?>">+ <?= count($x['itens']) - 4 ?> conta(s)</a><?php endif ?>
        <a class="fs-ver" href="<?= e($url(['semana' => null, 'de' => $dia, 'ate' => $dia, 'mes' => null, 'status' => '', '_lista' => 1])) ?>">Ver o dia</a>
        <?php endif ?>
      </div>
    <?php endforeach ?>
  </div>
</section>
<?php
    return (string)ob_get_clean();
}
