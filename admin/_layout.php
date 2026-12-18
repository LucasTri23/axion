<?php
/**
 * Layout compartilhado do painel admin
 * Uso: layout_start('Seção — Título', 'page-key');  ...HTML...  layout_end();
 */

/** Ícones de traço (24×24) usados no menu e nos botões. */
function icon(string $name, string $class = 'ico'): string {
    static $paths = [
        'home'     => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/>',
        'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'out'      => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
        'in'       => '<path d="M17 7 7 17"/><path d="M16 17H7V8"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'repeat'   => '<path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/>',
        'building' => '<path d="M3 21h18"/><path d="M5 21V8l7-5 7 5v13"/><path d="M9 21v-5h6v5"/><path d="M9 11h.01M15 11h.01"/>',
        'spray'    => '<path d="M3 7h3M3 3l2 2M3 11l2-2"/><rect x="9" y="9" width="8" height="12" rx="2"/><path d="M11 9V5h4v4M12 5V3"/>',
        'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/>',
        'inbox'    => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
        'factory'  => '<path d="M2 20V9l6 4V9l6 4V4h6v16z"/><path d="M2 20h20"/>',
        'type'     => '<path d="M4 7V4h16v3"/><path d="M9 20h6M12 4v16"/>',
        'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
        'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'bell'     => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'receipt'  => '<path d="M4 2v20l3-2 3 2 3-2 3 2 3-2 2 2V2l-2 2-3-2-3 2-3-2-3 2-3-2z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'alert'    => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
        'clock'    => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'wallet'   => '<path d="M20 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3v4a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V5"/>',
        'chevron'  => '<path d="m9 18 6-6-6-6"/>',
        'back'     => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'sheet'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/>',
        'package'  => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/><path d="m7.5 5.5 9 5"/>',
    ];
    return '<svg class="' . $class . '" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** Menu lateral: grupos → [chave, rótulo, link, ícone]. */
$NAV = [
    ''              => [['index', 'Painel', 'index.php', 'home']],
    'Financeiro'    => [
        ['fin-geral',    'Visão geral',          'financeiro.php', 'chart'],
        ['fin-pagar',    'Contas a pagar',       'financeiro_fluxo.php?visao=contas&tipo=SAIDA&status=pendente', 'out'],
        ['fin-receber',  'Contas a receber',     'financeiro_fluxo.php?visao=contas&tipo=ENTRADA&status=pendente', 'in'],
        ['fin-mov',      'Movimentações',        'financeiro_fluxo.php', 'list'],
        ['fin-func',     'Funcionários e folha', 'financeiro_funcionarios.php', 'users'],
        ['fin-import',   'Importar planilha',    'financeiro_importar.php', 'upload'],
    ],
    'Comercial'     => [
        ['quotes',    'Pedidos de orçamento', 'quotes.php', 'inbox'],
        ['propostas', 'Propostas',            'propostas.php', 'file'],
    ],
    'Produção'      => [
        ['producao',        'Produção / PCP',          'producao.php', 'factory'],
        ['rastreabilidade', 'Rastreabilidade material', 'rastreabilidade.php', 'package'],
    ],
    'Site e acesso' => [
        ['content',  'Textos do site',  'content.php', 'type'],
        ['images',   'Imagens do site', 'images.php', 'image'],
        ['usuarios', 'Usuários',        'usuarios.php', 'shield'],
        ['settings', 'Configurações',   'settings.php', 'settings'],
    ],
];

/** Descobre o item ativo do menu pela página e pelos filtros da URL. */
function navAtivo(string $activePage): string {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script === 'financeiro_fluxo.php') {
        if (($_GET['visao'] ?? '') === 'contas') {
            return ['SAIDA' => 'fin-pagar', 'ENTRADA' => 'fin-receber'][$_GET['tipo'] ?? ''] ?? 'fin-pagar';
        }
        return 'fin-mov';
    }
    $map = [
        'financeiro.php' => 'fin-geral', 'financeiro_funcionarios.php' => 'fin-func', 'financeiro_folha.php' => 'fin-func', 'financeiro_folha_lancar.php' => 'fin-func',
        'financeiro_recorrentes.php' => 'fin-rec', 'financeiro_obras.php' => 'fin-obras', 'financeiro_jato.php' => 'fin-jato',
        'financeiro_importar.php' => 'fin-import', 'financeiro_pendencias.php' => 'fin-import',
        'producao_importar.php' => 'producao', 'notificacoes.php' => 'producao',
    ];
    return $map[$script] ?? $activePage;
}

function navBadge(): int {
    static $n = -1;
    if ($n < 0) {
        $r = db()->query("SELECT COUNT(*) FROM quotes WHERE status = 'novo'");
        $n = (int)($r ? $r->fetchColumn() : 0);
    }
    return $n;
}

/** Quantidade de contas a pagar vencidas (selo vermelho do menu). */
function navVencidas(): int {
    try {
        $s = db()->prepare("SELECT COUNT(*) FROM centro_lancamentos
            WHERE tipo='SAIDA' AND UPPER(TRIM(COALESCE(situacao,''))) <> 'OK' AND vencimento < ?");
        $s->execute([(new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d')]);
        return (int)$s->fetchColumn();
    } catch (PDOException $error) {
        return 0;
    }
}

function layout_start(string $title, string $activePage): void {
    global $NAV;
    $perfil = perfilAtual();
    $isAdmin = $perfil === 'admin';
    $financeiroStyles = $activePage === 'financeiro';
    $active = navAtivo($activePage);
    $badges = $isAdmin ? ['quotes' => [navBadge(), ''], 'fin-pagar' => [navVencidas(), 'is-red']] : [];
    $prodBadge = 0;
    if (producaoDisponivel(db()) && podeGerenciarProducao()) {
        $s = db()->prepare('SELECT COUNT(*) FROM producao_notificacoes WHERE user_id=? AND lida_em IS NULL');
        $s->execute([$_SESSION['user_id']]); $prodBadge = (int)$s->fetchColumn();
    }
    $user = (string)($_SESSION['username'] ?? 'Admin');
    $parts = explode(' — ', $title, 2);
    [$section, $heading] = count($parts) === 2 ? $parts : ['', $title];
    // Voltar: histórico do navegador quando veio do próprio painel; senão, a seção do menu (ou o início).
    $aqui = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $inicio = inicioUsuario();
    $voltarPara = $inicio;
    foreach ($NAV as $navItems) foreach ($navItems as [$navKey, , $navHref]) {
        if ($navKey === $active && '/admin/' . $navHref !== ($_SERVER['REQUEST_URI'] ?? '')) $voltarPara = '/admin/' . $navHref;
    }
    $GLOBALS['layoutVoltar'] = $aqui !== basename(strtok($inicio, '?')) ? $voltarPara : null;
    $perfilLabel = ['admin' => 'Administrador', 'pcp' => 'PCP', 'ajudante' => 'Ajudante'][$perfil] ?? ucfirst($perfil);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> — Axion Admin</title>
<link rel="icon" type="image/png" href="/img/logo.png?v=20261019">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Montserrat:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/admin.css?v=20261214b">
<link rel="stylesheet" href="/css/notificacoes.css?v=20261019">
<?php if ($financeiroStyles): ?>
<link rel="stylesheet" href="/css/financeiro-workspace.css?v=20261207d">
<?php endif ?>
</head>
<body class="<?= $financeiroStyles ? 'fin-workspace' : ($activePage === 'producao' ? 'prod-workspace' : '') ?>">
<div class="layout">
  <aside class="sidebar" id="sidebar" aria-label="Menu principal">
    <a class="sb-head" href="<?= e(inicioUsuario()) ?>">
      <img src="/img/logo.png" alt="">
      <span class="sb-brand"><strong>AXION</strong><small>Painel interno</small></span>
    </a>
    <nav class="sb-nav">
      <?php foreach ($NAV as $group => $items):
        $items = array_filter($items, fn($item) => paginaPermitida($perfil, strtok($item[2], '?')));
        if (!$items) continue;
        $temAtivo = in_array($active, array_column($items, 0), true);
        $groupBadge = 0;
        foreach ($items as [$navKey]) $groupBadge += (int)($badges[$navKey][0] ?? 0);
        $groupId = 'sbg-' . substr(md5($group), 0, 8); ?>
        <div class="sb-group<?= $group === '' || $temAtivo ? ' is-open' : '' ?><?= $temAtivo ? ' has-active' : '' ?>"<?= $group !== '' ? ' data-sb-group="' . e($groupId) . '"' : '' ?>>
          <?php if ($group !== ''): ?>
            <button type="button" class="sb-label sb-toggle" aria-expanded="<?= $temAtivo ? 'true' : 'false' ?>" aria-controls="<?= e($groupId) ?>">
              <span><?= e($group) ?></span>
              <?php if ($groupBadge): ?><span class="n-badge sb-gbadge is-red" title="Itens pendentes neste grupo"><?= $groupBadge ?></span><?php endif ?>
              <?= icon('chevron', 'ico sb-chev') ?>
            </button>
          <?php endif ?>
          <div class="sb-items" id="<?= e($groupId) ?>"><div class="sb-items-in">
          <?php foreach ($items as [$key, $label, $href, $ico]): ?>
            <a href="/admin/<?= e($href) ?>" class="nav-item<?= $active === $key ? ' active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
              <?= icon($ico) ?><span><?= e($label) ?></span>
              <?php if (!empty($badges[$key][0])): ?><span class="n-badge <?= $badges[$key][1] ?>" title="<?= $key === 'fin-pagar' ? 'Contas vencidas' : 'Pedidos novos' ?>"><?= (int)$badges[$key][0] ?></span><?php endif ?>
            </a>
          <?php endforeach ?>
          </div></div>
        </div>
      <?php endforeach ?>
    </nav>
    <div class="sb-foot">
      <div class="sb-user">
        <span class="user-av" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user, 0, 1))) ?></span>
        <div><strong><?= e($user) ?></strong><small><?= e($perfilLabel) ?></small></div>
        <form method="POST" action="/admin/logout.php">
          <?= csrfField() ?>
          <button type="submit" class="btn-logout" title="Sair" aria-label="Sair"><?= icon('logout') ?></button>
        </form>
      </div>
    </div>
  </aside>
  <div class="sb-scrim" data-nav-close></div>

  <div class="main">
    <header class="topbar">
      <div class="tb-left">
        <button type="button" class="tb-icon tb-menu" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="Abrir menu"><?= icon('menu') ?></button>
        <?php if ($GLOBALS['layoutVoltar']): ?><a class="tb-icon tb-back" href="<?= e($GLOBALS['layoutVoltar']) ?>" data-back title="Voltar" aria-label="Voltar"><?= icon('back') ?></a><?php endif ?>
        <div class="tb-title">
          <?php if ($section !== ''): ?><small><?= e($section) ?></small><?php endif ?>
          <h1><?= e($heading) ?></h1>
        </div>
      </div>
      <div class="tb-right">
        <?php if ($isAdmin): ?>
          <details class="tb-new">
            <summary class="btn btn-primary btn-sm"><?= icon('plus') ?><span>Novo</span></summary>
            <div class="tb-pop">
              <a href="/admin/financeiro_fluxo.php?nova_nota=1#form-lancamento"><?= icon('receipt') ?>Conta parcelada (nota fiscal)</a>
              <a href="/admin/financeiro_fluxo.php?novo_lancamento=1#form-lancamento"><?= icon('out') ?>Conta a pagar</a>
              <a href="/admin/financeiro_fluxo.php?novo_lancamento=1&amp;tipo=ENTRADA#form-lancamento"><?= icon('in') ?>Conta a receber</a>
              <a href="/admin/financeiro_funcionarios.php?novo=1#editar-cadastro"><?= icon('users') ?>Funcionário</a>
              <hr>
              <a href="/admin/rastreabilidade.php?nova=1"><?= icon('package') ?>Entrada de material (nota)</a>
              <a href="/admin/propostas.php"><?= icon('file') ?>Proposta comercial</a>
              <a href="/admin/financeiro_importar.php"><?= icon('upload') ?>Importar planilha</a>
            </div>
          </details>
        <?php endif ?>
        <?php if (podeGerenciarProducao() && paginaPermitida($perfil, 'notificacoes.php')): ?>
          <a href="/admin/notificacoes.php" class="tb-icon" title="Notificações" aria-label="Notificações" <?= $activePage === 'notificacoes' ? 'aria-current="page"' : '' ?>>
            <?= icon('bell') ?>
            <span class="n-badge" data-prod-notifications <?= $prodBadge ? '' : 'hidden' ?>><?= $prodBadge ?></span>
          </a>
        <?php endif ?>
      </div>
    </header>
    <div class="page-area">
<?php
} // fim layout_start

function layout_end(): void {
?>
    <?php if (!empty($GLOBALS['layoutVoltar'])): ?>
      <div class="page-back"><a class="btn btn-ghost" href="<?= e($GLOBALS['layoutVoltar']) ?>" data-back><?= icon('back') ?>Voltar</a></div>
    <?php endif ?>
    </div><!-- .page-area -->
  </div><!-- .main -->
</div><!-- .layout -->
<script src="/js/admin.js?v=20261214" defer></script>
<script src="/js/notificacoes.js?v=20261019" defer></script>
<?php if(podeGerenciarProducao()): ?><script src="/js/producao-alertas.js?v=20261019" defer></script><?php endif ?>
</body>
</html>
<?php
} // fim layout_end
