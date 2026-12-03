<?php
$fluxoViews = [
    'movimentacoes' => ['Movimentações', ['status' => null]],
    'pagar' => ['A pagar', ['visao' => 'contas', 'tipo' => 'SAIDA', 'status' => 'pendente']],
    'receber' => ['A receber', ['visao' => 'contas', 'tipo' => 'ENTRADA', 'status' => 'pendente']],
];
?>
<nav class="fin-flow-nav" aria-label="Visões do fluxo de caixa">
  <?php foreach ($fluxoViews as $key => [$label, $query]): ?>
    <a class="fpill<?= $fluxoView === $key ? ' active' : '' ?>"
       <?= $fluxoView === $key ? 'aria-current="page"' : '' ?>
       href="/admin/financeiro_fluxo.php?<?= e(financeiroQuery(array_intersect_key($filters, array_flip(['mes', 'os', 'q', 'nfe'])), $query)) ?>"><?= e($label) ?></a>
  <?php endforeach ?>
</nav>
