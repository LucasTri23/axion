<?php
$financeiroNav = [
    'geral' => ['Visão geral', 'financeiro.php'],
    'fluxo' => ['Fluxo', 'financeiro_fluxo.php'],
    'funcionarios' => ['Funcionários', 'financeiro_funcionarios.php'],
];
$finSection = match ($finTab ?? '') {
    'geral' => 'geral',
    'fluxo', 'contas', 'recorrentes', 'pendencias' => 'fluxo',
    'funcionarios', 'folha' => 'funcionarios',
    default => '',
};
?>
<nav class="fin-module-nav" aria-label="Seções do financeiro">
  <div class="fin-module-links">
    <?php foreach ($financeiroNav as $key => [$label, $href]): ?>
      <a href="/admin/<?= e($href) ?>" <?= $finSection === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
  </div>
</nav>
