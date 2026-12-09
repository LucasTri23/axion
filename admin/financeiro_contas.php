<?php
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_financeiro_filtros.php';
require_once __DIR__ . '/_financeiro_selecao.php';
require_once __DIR__ . '/_financeiro_email.php';
$db = db();
$filters = financeiroFiltros($_GET);
if (!isset($_GET['status'])) $filters['status'] = 'pendente';
$contasUrl = static fn(array $overrides = []): string => '/admin/financeiro_fluxo.php?'
    . financeiroQuery($filters, ['visao' => 'contas'] + $overrides);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'quitar_lote') {
        try {
            $conferencia = is_string($_POST['conferencia'] ?? null) ? $_POST['conferencia'] : '';
            $pagas = financeiroQuitarSelecionadas($db, $conferencia);
            redirect($contasUrl(['pagas_lote' => $pagas]));
        } catch (InvalidArgumentException $error) {
            redirect($contasUrl(['revisar_lote' => 1, 'lote_desatualizado' => 1]) . '#baixar-lote');
        }
    }
    $retorno = [];
    if ($id > 0 && in_array($action, ['quitar', 'reabrir'], true)) {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT * FROM centro_lancamentos WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if ($old) {
                $status = $action === 'quitar' ? 'OK' : '';
                $db->prepare('UPDATE centro_lancamentos SET situacao=? WHERE id=?')->execute([$status, $id]);
                auditLog('update', 'centro_lancamentos', $id, ['situacao_anterior' => $old['situacao'], 'situacao' => $status]);
                financeiroAgendarBaixa($db, $old, array_replace($old, ['situacao' => $status]));
                $retorno = $action === 'quitar' ? ['baixada' => $id, 'tipo' => $old['tipo']] : ['reaberta' => $id];
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
    if (($_POST['retorno'] ?? '') === 'painel') {
        redirect('/admin/index.php?' . http_build_query($retorno ? ['baixada' => $retorno['baixada'] ?? '', 'tipo' => $retorno['tipo'] ?? ''] : []) . '#agenda');
    }
    redirect($contasUrl($retorno));
}
[$where, $params] = financeiroWhere($filters, 'vencimento');
$today = financeiroHoje();
$stmt = $db->prepare("SELECT COUNT(*) AS qtd,
    COALESCE(SUM(valor_saida),0) AS saidas, COALESCE(SUM(valor_entrada),0) AS entradas
    FROM centro_lancamentos $where");
$stmt->execute($params);
$tot = $stmt->fetch();
$pages = max(1, (int)ceil((int)$tot['qtd'] / 50));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * 50;
$orderSql = financeiroOrdem($filters);
$destaque = filter_var($_GET['destaque'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
if ($destaque) {
    $orderSql = '(id = ?) DESC, ' . $orderSql;
    $params[] = $destaque;
}
$stmt = $db->prepare("SELECT * FROM centro_lancamentos $where ORDER BY $orderSql LIMIT 50 OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();
$obras = financeiroObras($db);
$selection = financeiroSelecionados($db);
$selectedIds = array_column($selection['items'], 'id');
$statuses = ['' => 'Todas as situações', 'pendente' => 'Todas em aberto', 'vencido' => 'Vencidas', 'hoje' => 'Vencem hoje', 'proximos' => 'A vencer', 'sem_vencimento' => 'Sem vencimento', 'quitado' => 'Pagas / recebidas'];
layout_start('Financeiro — Fluxo de caixa', 'financeiro');
$finTab = 'fluxo';
require __DIR__ . '/_financeiro_nav.php';
$fluxoView = ['SAIDA' => 'pagar', 'ENTRADA' => 'receber'][$filters['tipo']] ?? '';
$quitadas = $filters['status'] === 'quitado';
$historicoLabel = ['pagar' => 'Pagas', 'receber' => 'Recebidas'][$fluxoView] ?? 'Quitadas';
$baixada = filter_var($_GET['baixada'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$reaberta = filter_var($_GET['reaberta'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$pagasLote = filter_var($_GET['pagas_lote'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
require __DIR__ . '/_financeiro_fluxo_nav.php';
?>
<link rel="stylesheet" href="/css/financeiro.css">
<?php if ($pagasLote): ?>
  <div class="alert alert-success fin-account-feedback" role="status">
    <span><?= $pagasLote === 1 ? '1 conta baixada.' : $pagasLote . ' contas baixadas.' ?></span>
    <a class="btn btn-secondary btn-sm" href="<?= e($contasUrl(['status' => 'quitado', 'limite' => null, 'pagas_lote' => null])) ?>">Ver contas quitadas</a>
  </div>
<?php elseif ($baixada): ?>
  <div class="alert alert-success fin-account-feedback" role="status">
    <span><?= $fluxoView === 'receber' ? 'Recebimento registrado.' : 'Pagamento registrado.' ?> A conta está em <strong><?= e($historicoLabel) ?></strong>.</span>
    <a class="btn btn-secondary btn-sm" href="<?= e($contasUrl(['status' => 'quitado', 'limite' => null, 'destaque' => $baixada])) ?>#conta-<?= $baixada ?>">Ver conta <?= $fluxoView === 'receber' ? 'recebida' : 'paga' ?></a>
  </div>
<?php elseif ($reaberta): ?>
  <div class="alert alert-success fin-account-feedback" role="status">
    <span>Conta reaberta.</span>
    <a class="btn btn-secondary btn-sm" href="<?= e($contasUrl(['status' => 'pendente', 'limite' => null, 'destaque' => $reaberta])) ?>#conta-<?= $reaberta ?>">Ver conta em aberto</a>
  </div>
<?php endif ?>
<?php if (isset($_GET['revisar_lote'])): ?>
  <?php $lote = financeiroLoteSelecionado($selection); ?>
  <section class="card" id="baixar-lote" aria-labelledby="baixar-lote-titulo">
    <h2 class="card-title" id="baixar-lote-titulo">Confirmar baixa das selecionadas</h2>
    <?php if (isset($_GET['lote_desatualizado'])): ?>
      <p class="alert alert-error" role="alert">A seleção ou os dados das contas mudaram. Revise o lote antes de confirmar.</p>
    <?php endif ?>
    <?php if (!$lote): ?>
      <p>Selecione pelo menos uma conta em aberto.</p>
    <?php else: ?>
      <p><?= count($lote) ?> conta(s)<?php if ($selection['pagar']): ?> · A pagar <strong class="mono"><?= e(brl($selection['pagar'] / 100)) ?></strong><?php endif ?><?php if ($selection['receber']): ?> · A receber <strong class="mono"><?= e(brl($selection['receber'] / 100)) ?></strong><?php endif ?></p>
      <div class="fin-table-scroll">
        <table>
          <thead><tr><th>Conta</th><th>Tipo</th><th>Cliente / fornecedor</th><th>Vencimento</th><th>Valor</th></tr></thead>
          <tbody>
            <?php foreach ($lote as $conta): ?>
              <tr>
                <td><?= e($conta['descricao'] ?: 'Lançamento #' . $conta['id']) ?>
                  <?php $documento = array_filter([$conta['nfe'] ? 'NF ' . $conta['nfe'] : '', $conta['parcela'] ? 'Parcela ' . $conta['parcela'] : '']); ?>
                  <?php if ($documento): ?><div class="td-sub"><?= e(implode(' · ', $documento)) ?></div><?php endif ?>
                </td>
                <td><?= $conta['tipo'] === 'ENTRADA' ? 'A receber' : 'A pagar' ?></td>
                <td><?= e($conta['cliente'] ?: '—') ?></td>
                <td><?= e($conta['vencimento'] ? date('d/m/Y', strtotime($conta['vencimento'])) : 'Sem data') ?></td>
                <td class="mono"><?= e(brl($conta['centavos'] / 100)) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <form method="post" action="<?= e($contasUrl()) ?>" class="fin-account-actions">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="quitar_lote">
        <input type="hidden" name="conferencia" value="<?= e(financeiroConferenciaBaixa($lote)) ?>">
        <button class="btn btn-primary" type="submit">Confirmar baixa em lote</button>
        <a class="btn btn-ghost" href="<?= e($contasUrl()) ?>">Cancelar</a>
      </form>
    <?php endif ?>
  </section>
<?php endif ?>
<?php if (empty($_GET['revisar_lote']) && $filters['status'] !== 'quitado') {
    require_once __DIR__ . '/_financeiro_semana.php';
    echo financeiroSemanaHtml($db, $filters['tipo'] ?: 'SAIDA', $_GET['semana'] ?? null,
        fn(array $p) => isset($p['_lista'])
            ? $contasUrl(array_diff_key($p, ['_lista' => 1]) + ['page' => null]) . '#lista'
            : $contasUrl($p + ['page' => null]),
        $filters['os']);
} ?>
<div class="card fin-filters">
  <?php if(($filters['limite']??'')==='7'): ?><p class="text-muted">Mostrando vencimentos de amanhã até os próximos 7 dias. <a href="<?= e($contasUrl(['limite'=>''])) ?>">Ver todos os próximos vencimentos</a></p><?php endif ?>
  <h2 class="card-title"><?= $fluxoView === 'pagar' ? 'Contas a pagar' : ($fluxoView === 'receber' ? 'Contas a receber' : 'Contas a pagar e receber') ?></h2>
  <nav class="fin-account-states" aria-label="Situação das contas">
    <?php $estado = $quitadas ? 'quitado' : ($filters['status'] === '' ? '' : 'pendente'); ?>
    <?php foreach (['pendente' => 'Em aberto', 'quitado' => $historicoLabel, '' => 'Todas'] as $key => $label): ?>
      <a href="<?= e($contasUrl(['status' => $key, 'limite' => null])) ?>" <?= $estado === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach ?>
  </nav>
  <?php
    $hojeP = new DateTimeImmutable(financeiroHoje());
    $iniMes = $hojeP->modify('first day of this month');
    $atalhos = [
        'Esta semana' => [$hojeP->modify('monday this week')->format('Y-m-d'), $hojeP->modify('sunday this week')->format('Y-m-d')],
        'Próxima semana' => [$hojeP->modify('monday next week')->format('Y-m-d'), $hojeP->modify('sunday next week')->format('Y-m-d')],
        'Este mês' => [$iniMes->format('Y-m-d'), $iniMes->modify('last day of this month')->format('Y-m-d')],
        'Próximo mês' => [$iniMes->modify('+1 month')->format('Y-m-d'), $iniMes->modify('+1 month')->modify('last day of this month')->format('Y-m-d')],
        'Próximos 30 dias' => [$hojeP->format('Y-m-d'), $hojeP->modify('+30 days')->format('Y-m-d')],
    ];
    $deDia = strlen($filters['de']) === 7 ? $filters['de'] . '-01' : $filters['de'];
    $ateDia = strlen($filters['ate']) === 7 ? (new DateTimeImmutable($filters['ate'] . '-01'))->modify('last day of this month')->format('Y-m-d') : $filters['ate'];
    if ($filters['mes'] !== '') { $deDia = $filters['mes'] . '-01'; $ateDia = (new DateTimeImmutable($deDia))->modify('last day of this month')->format('Y-m-d'); }
    $semPeriodo = $deDia === '' && $ateDia === '';
  ?>
  <form method="GET" action="/admin/financeiro_fluxo.php" class="fin-periodo" aria-label="Período de vencimento">
    <?php foreach (array_merge($filters, ['visao' => 'contas']) as $key => $value): ?>
      <?php if (!in_array($key, ['de', 'ate', 'mes'], true) && ($value !== '' || $key === 'status')): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endif ?>
    <?php endforeach ?>
    <span class="fin-periodo-rot">Vencimento</span>
    <div class="fin-periodo-atalhos">
      <a href="<?= e($contasUrl(['de' => null, 'ate' => null, 'mes' => null, 'page' => null])) ?>" <?= $semPeriodo ? 'aria-current="page"' : '' ?>>Qualquer data</a>
      <?php foreach ($atalhos as $rot => [$d1, $d2]): ?>
        <a href="<?= e($contasUrl(['de' => $d1, 'ate' => $d2, 'mes' => null, 'page' => null])) ?>" <?= $deDia === $d1 && $ateDia === $d2 ? 'aria-current="page"' : '' ?>><?= e($rot) ?></a>
      <?php endforeach ?>
    </div>
    <span class="fin-periodo-datas"><label class="fin-periodo-campo">De <input type="date" name="de" value="<?= e($deDia) ?>"></label>
    <label class="fin-periodo-campo">até <input type="date" name="ate" value="<?= e($ateDia) ?>"></label>
    <button type="submit" class="btn btn-secondary btn-sm">Aplicar</button></span>
  </form>
  <form method="GET" action="/admin/financeiro_fluxo.php" class="fin-nfe-search">
    <?php foreach (array_merge($filters, ['visao' => 'contas']) as $key => $value): ?>
      <?php if ($key !== 'nfe' && ($value !== '' || $key === 'status')): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endif ?>
    <?php endforeach ?>
    <label class="fg">Número da NF<input type="search" name="nfe" maxlength="50" value="<?= e($filters['nfe']) ?>"></label>
    <button type="submit" class="btn btn-secondary">Buscar NF</button>
    <?php if ($filters['nfe'] !== ''): ?><a class="btn btn-ghost" href="<?= e($contasUrl(['nfe' => null])) ?>">Limpar NF</a><?php endif ?>
  </form>
  <details class="fin-advanced-filters" <?= $filters['q'] || $filters['mes'] || $filters['os'] || ($estado === 'pendente' && $filters['status'] !== 'pendente') ? 'open' : '' ?>>
  <summary>Buscar e filtrar</summary>
  <form method="GET" action="/admin/financeiro_fluxo.php" class="frow fin-filter-fields">
    <input type="hidden" name="visao" value="contas">
    <input type="hidden" name="nfe" value="<?= e($filters['nfe']) ?>">
    <?php foreach (['de', 'ate'] as $k): if ($filters[$k] !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($filters[$k]) ?>"><?php endif; endforeach ?>
    <?php if(($filters['limite']??'')==='7'): ?><input type="hidden" name="limite" value="7"><?php endif ?>
    <div class="fg"><label>Mês de vencimento</label><input type="month" name="mes" value="<?= e($filters['mes']) ?>"></div>
    <div class="fg"><label>Obra / OS</label><select name="os"><option value="">Todas as obras</option><?php foreach ($obras as $obra): ?><option value="<?= e($obra['os']) ?>" <?= $filters['os'] === $obra['os'] ? 'selected' : '' ?>><?= e('OS ' . $obra['os'] . ($obra['nome'] !== '' ? ' — ' . $obra['nome'] : '')) ?></option><?php endforeach ?></select></div>
    <div class="fg"><label>Tipo de conta</label><select name="tipo"><option value="">Pagar e receber</option><option value="SAIDA" <?= $filters['tipo'] === 'SAIDA' ? 'selected' : '' ?>>A pagar</option><option value="ENTRADA" <?= $filters['tipo'] === 'ENTRADA' ? 'selected' : '' ?>>A receber</option></select></div>
    <div class="fg"><label>Situação</label><select name="status"><?php foreach (array_replace($statuses, ['quitado' => $historicoLabel]) as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
    <div class="fg"><label>Buscar descrição, cliente ou documento</label><input type="text" name="q" value="<?= e($filters['q']) ?>"></div>
    <div class="fg"><label>Ordenar por</label><select name="ordem"><?php foreach (['vencimento_asc' => 'Vencimento: mais antigo primeiro', 'vencimento_desc' => 'Vencimento: mais recente primeiro', 'emissao_asc' => 'Emissão: mais antiga primeiro', 'emissao_desc' => 'Emissão: mais recente primeiro'] as $key => $label): ?><option value="<?= e($key) ?>" <?= ($filters['ordem'] ?: 'vencimento_asc') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
    <div class="fg" style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-primary" type="submit">Filtrar</button><a class="btn btn-ghost" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=<?= e($filters['tipo']) ?>">Limpar</a></div>
  </form>
  </details>
  <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap">
    <a class="btn btn-secondary btn-sm" href="/admin/financeiro_fluxo.php?novo_lancamento=1<?= $fluxoView === 'receber' ? '&amp;tipo=ENTRADA' : '' ?>#form-lancamento">Novo lançamento</a>
    <a class="btn btn-secondary btn-sm" href="/admin/financeiro_exportar.php?<?= e(financeiroQuery($filters, ['base' => 'vencimento'])) ?>">Exportar Excel (.xlsx)</a>
  </div>
</div>
<?php if (!$quitadas && ($rows || $selection['quantidade'])): ?>
<section class="fin-selection fin-selection-compact<?= $selection['quantidade'] ? ' has-items' : '' ?>" aria-label="Total das contas selecionadas" data-fin-selection data-csrf="<?= e(csrfToken()) ?>">
  <div class="fin-selection-heading">
    <h2>Selecionadas <span data-selection-count><?= (int)$selection['quantidade'] ?></span></h2>
    <div class="fin-account-actions">
      <a class="btn btn-primary btn-sm" href="<?= e($contasUrl(['revisar_lote' => 1])) ?>#baixar-lote">Marcar selecionadas como pagas / recebidas</a>
      <button class="btn btn-ghost btn-sm" type="button" data-selection-clear>Limpar seleção</button>
    </div>
  </div>
  <div class="fin-selection-totals" aria-live="polite" aria-atomic="true">
    <div><span>Total a pagar</span><strong data-selection-pay><?= e(brl($selection['pagar'] / 100)) ?></strong></div>
    <div><span>Total a receber</span><strong data-selection-receive><?= e(brl($selection['receber'] / 100)) ?></strong></div>
  </div>
  <p class="fin-selection-message" data-selection-message role="status"></p>
  <details class="fin-selection-details"><summary>Conferir seleção completa</summary><ul data-selection-list>
    <?php foreach ($selection['items'] as $item): ?><li><span><?= e(($item['vencimento'] ? date('d/m/Y', strtotime($item['vencimento'])) : 'Sem vencimento') . ' · ' . ($item['tipo'] === 'SAIDA' ? 'A pagar' : 'A receber') . ' · ' . ($item['descricao'] ?: $item['cliente']) . ' · ' . brl($item['centavos'] / 100)) ?></span><button type="button" class="btn btn-ghost btn-sm" data-selection-remove="<?= (int)$item['id'] ?>">Remover</button></li><?php endforeach ?>
  </ul></details>
  <noscript><p>Ative o JavaScript para selecionar e somar contas.</p></noscript>
</section>
<?php endif ?>
<div class="card" style="overflow-x:auto">
  <?php if (!$rows): ?><p class="text-muted">Nenhuma conta encontrada para estes filtros.</p><?php else: ?>
  <div class="fin-table-toolbar">
    <?php if (!$quitadas): ?><label><input type="checkbox" data-selection-page> Selecionar contas em aberto desta página</label><?php endif ?>
    <span class="mono"><?= (int)$tot['qtd'] ?> contas
      <?php if ($fluxoView !== 'receber'): ?> · Saídas <strong><?= e(brl($tot['saidas'])) ?></strong><?php endif ?>
      <?php if ($fluxoView !== 'pagar'): ?> · Entradas <strong><?= e(brl($tot['entradas'])) ?></strong><?php endif ?>
    </span>
  </div>
  <table class="fin-accounts-table" id="lista"><thead><tr><?php if (!$quitadas): ?><th>Seleção</th><?php endif ?><th>Conta</th><th>Vencimento</th><th>Valor</th><th>Situação</th><th>Ações</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $paid = strtoupper(trim($r['situacao'] ?? '')) === 'OK'; ?>
    <tr id="conta-<?= (int)$r['id'] ?>" class="<?= in_array((int)$r['id'], $selectedIds, true) ? 'is-selected ' : '' ?><?= (int)$r['id'] === $destaque ? 'fin-account-highlight' : '' ?>">
      <?php if (!$quitadas): ?><td><input type="checkbox" class="fin-account-check" data-selection-id="<?= (int)$r['id'] ?>" aria-label="<?= e('Selecionar ' . ($r['descricao'] ?: $r['cliente_fornecedor']) . ' — ' . brl($r['tipo'] === 'ENTRADA' ? $r['valor_entrada'] : $r['valor_saida'])) ?>" <?= $paid ? 'disabled title="Conta já quitada"' : '' ?> <?= in_array((int)$r['id'], $selectedIds, true) ? 'checked' : '' ?>></td><?php endif ?>
      <td><strong><?= e($r['descricao'] ?: ($r['cliente_fornecedor'] ?: 'Sem descrição')) ?></strong>
        <?php if ($r['descricao'] && $r['cliente_fornecedor']): ?><div class="td-sub"><?= e($r['cliente_fornecedor']) ?></div><?php endif ?>
        <?php $dadosConta = array_filter([trim($r['nfe'], ' -') !== '' ? 'NF ' . $r['nfe'] : '', $r['parcela'] ? 'Parcela ' . $r['parcela'] : '', trim($r['os'], ' -') !== '' ? 'OS ' . $r['os'] : '']); ?>
        <?php if ($dadosConta): ?><div class="td-sub"><?= e(implode(' · ', $dadosConta)) ?></div><?php endif ?>
      </td>
      <td><?= e($r['vencimento'] ? date('d/m/Y', strtotime($r['vencimento'])) : 'Sem data') ?>
        <?php if ($r['data_lancamento']): ?><div class="td-sub">Emissão <?= e(date('d/m/Y', strtotime($r['data_lancamento']))) ?></div><?php endif ?>
      </td>
      <td class="mono"><?= e(brl($r['tipo'] === 'ENTRADA' ? $r['valor_entrada'] : $r['valor_saida'])) ?></td>
      <td><span class="badge <?= $paid ? 'b-concluido' : ($r['vencimento'] && $r['vencimento'] < $today ? 'b-cancelado' : 'b-andamento') ?>"><?= e(financeiroStatus($r)) ?></span></td>
      <td><div class="fin-account-actions">
        <form method="POST" action="<?= e($contasUrl()) ?>">
          <?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="<?= $paid ? 'reabrir' : 'quitar' ?>">
          <button class="btn <?= $paid ? 'btn-ghost' : 'btn-primary' ?> btn-sm" type="submit"><?= $paid ? 'Reabrir' : ($r['tipo'] === 'ENTRADA' ? 'Marcar recebido' : 'Marcar pago') ?></button>
        </form>
        <a class="btn btn-ghost btn-sm" href="/admin/financeiro_fluxo.php?edit=<?= (int)$r['id'] ?>">Editar</a>
      </div></td>
    </tr>
  <?php endforeach ?>
  </tbody></table>
  <div style="display:flex;gap:12px;margin-top:16px;align-items:center">
    <span>Página <?= $page ?> de <?= $pages ?> — <?= (int)$tot['qtd'] ?> contas</span>
    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($contasUrl(['page' => $page - 1])) ?>">Anterior</a><?php endif ?>
    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($contasUrl(['page' => $page + 1])) ?>">Próxima</a><?php endif ?>
  </div>
  <?php endif ?>
</div>
<script src="/js/financeiro-contas.js?v=20261207b" defer></script>
<?php layout_end(); ?>
