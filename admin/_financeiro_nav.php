<?php
/** Navegação do financeiro. Cada tela define $finTab antes de incluir este arquivo. */
$financeiroNav = [
    'Financeiro' => [
        'geral' => ['Visão geral', 'financeiro.php'],
        'fluxo' => ['Fluxo de caixa', 'financeiro_fluxo.php'],
        'contas' => ['A pagar e receber', 'financeiro_contas.php'],
        'recorrentes' => ['Recorrências', 'financeiro_recorrentes.php'],
    ],
    'Centros de custo' => [
        'obras' => ['Obras', 'financeiro_obras.php'],
        'jato' => ['Jato e pintura', 'financeiro_jato.php'],
    ],
    'Custos fixos · Funcionários' => [
        'folha' => ['Pagamentos e períodos', 'financeiro_folha.php'],
        'funcionarios' => ['Funcionários', 'financeiro_funcionarios.php'],
    ],
    'Dados' => [
        'pendencias' => ['Conferir planilha', 'financeiro_pendencias.php'],
    ],
];
?>
<nav class="fin-module-nav" aria-label="Seções do financeiro">
  <?php foreach ($financeiroNav as $group => $links): ?>
    <div class="fin-module-group">
      <span class="fin-module-label"><?= e($group) ?></span>
      <div class="fin-module-links">
        <?php foreach ($links as $key => [$label, $href]): ?>
          <a href="/admin/<?= e($href) ?>" <?= ($finTab ?? '') === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach ?>
      </div>
    </div>
  <?php endforeach ?>
</nav>
