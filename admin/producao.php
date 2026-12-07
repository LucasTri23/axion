<?php
/**
 * Produção / PCP — lista de OS e acompanhamento da fabricação.
 * Atualizações rápidas (etapas, lote, painel lateral) vão por producao_acao.php; romaneio em producao_romaneio.php.
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_producao_painel.php';

$db = db();
$error = '';
$osId = (int)($_GET['os'] ?? $_POST['os_id'] ?? 0);
$ready = prodReady($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'instalar') {
            if (perfilAtual() !== 'admin') { http_response_code(403); exit('Acesso exclusivo do administrador.'); }
            foreach (require __DIR__ . '/_producao_schema.php' as $sql) $db->exec($sql);
            redirect('/admin/producao.php?saved=1');
        }
        if (!$ready) throw new InvalidArgumentException('Ative a estrutura de produção primeiro.');
        if ($action === 'criar_os') {
            prodRequireManager();
            $numero = prodTexto($_POST, 'numero', 50, true); $cliente = prodTexto($_POST, 'cliente', 255, true); $titulo = prodTexto($_POST, 'titulo', 255, true);
            $proposta = (int)($_POST['proposta_id'] ?? 0);
            if ($proposta) { $s = $db->prepare('SELECT id FROM propostas WHERE id=?'); $s->execute([$proposta]); if (!$s->fetch()) throw new InvalidArgumentException('Proposta não encontrada.'); }
            $s = $db->prepare('SELECT id FROM producao_os WHERE numero=?'); $s->execute([$numero]);
            if ($s->fetch()) throw new InvalidArgumentException('Já existe uma OS com o número ' . $numero . '.');
            $db->beginTransaction();
            $db->prepare('INSERT INTO producao_os(numero,cliente,titulo,proposta_id,aprovacao,prazo,created_by) VALUES(?,?,?,?,?,?,?)')
                ->execute([$numero, $cliente, $titulo, $proposta ?: null, prodData($_POST['aprovacao'] ?? '', true), prodData($_POST['prazo'] ?? ''), $_SESSION['user_id']]);
            $id = (int)$db->lastInsertId();
            prodAudit($db, 'abrir_os', $id, null, null, ['numero' => $numero, 'cliente' => $cliente, 'titulo' => $titulo, 'proposta_id' => $proposta]);
            $db->commit();
            redirect('/admin/producao.php?os=' . $id . '&saved=1');
        }
        $s = $db->prepare('SELECT * FROM producao_os WHERE id=?'); $s->execute([$osId]);
        $osAtual = $s->fetch();
        if (!$osAtual) throw new InvalidArgumentException('OS não encontrada.');
        if ($action === 'editar_os') {
            prodRequireManager();
            $numero = prodTexto($_POST, 'numero', 50, true);
            $s = $db->prepare('SELECT id FROM producao_os WHERE numero=? AND id<>?'); $s->execute([$numero, $osId]);
            if ($s->fetch()) throw new InvalidArgumentException('Já existe outra OS com o número ' . $numero . '.');
            $novo = ['numero' => $numero, 'cliente' => prodTexto($_POST, 'cliente', 255, true), 'titulo' => prodTexto($_POST, 'titulo', 255, true),
                'aprovacao' => prodData($_POST['aprovacao'] ?? '', true), 'prazo' => prodData($_POST['prazo'] ?? '')];
            $db->beginTransaction();
            $db->prepare('UPDATE producao_os SET numero=?, cliente=?, titulo=?, aprovacao=?, prazo=? WHERE id=?')->execute([...array_values($novo), $osId]);
            prodAudit($db, 'editar_os', $osId, null, array_intersect_key($osAtual, $novo), $novo, false);
            $db->commit();
        } elseif ($action === 'adicionar_peca') {
            prodRequireManager();
            $dados = prodPecaDados($db, $_POST);
            $db->beginTransaction();
            $id = prodInserirPeca($db, $osId, $dados, 'pendente', prodEtapas([]));
            prodAudit($db, 'adicionar_peca', $osId, $id, null, ['dados' => $dados, 'status' => 'pendente']);
            $db->commit();
        } elseif ($action === 'salvar_peca') {
            prodSalvarPeca($db, $_POST, $osId); // compatibilidade com o formulário antigo
        } else {
            throw new InvalidArgumentException('Ação inválida.');
        }
        redirect('/admin/producao.php?os=' . $osId . '&saved=1');
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Não foi possível concluir. Tente novamente.';
        error_log('[Axion produção] ' . $e->getMessage());
    }
}
if (!empty($_SESSION['prod_flash_erro'])) { $error = $_SESSION['prod_flash_erro']; unset($_SESSION['prod_flash_erro']); }

$manager = podeGerenciarProducao();
$csrf = csrfToken();
layout_start('Produção / PCP', 'producao');
?>
<link rel="stylesheet" href="/css/producao.css?v=20261207">
<?php if ($error): ?><div data-toast-inline><div class="alert alert-error"><?= e($error) ?></div></div><?php endif ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Salvo. A alteração ficou registrada no histórico.</div><?php endif ?>
<?php if (isset($_GET['romaneio_cancelado'])): ?><div class="alert alert-success">Romaneio cancelado. As peças voltaram para a lista como fabricadas.</div><?php endif ?>

<?php if (!$ready): ?>
<div class="card"><div class="card-title">Ativar módulo de produção</div><p>A estrutura será acrescentada ao banco sem apagar dados existentes. Os usuários atuais continuam como administradores.</p>
<?php if (perfilAtual() === 'admin'): ?><form method="POST" style="margin-top:16px"><?= csrfField() ?><input type="hidden" name="action" value="instalar"><button class="btn btn-primary" type="submit">Criar estrutura de produção</button></form><?php else: ?><p>Solicite a ativação ao administrador.</p><?php endif ?></div>
<?php layout_end(); exit; endif ?>

<?php
// ════════════════════════════════════════════════════════════════════
// Lista de OS
// ════════════════════════════════════════════════════════════════════
if (!$osId):
    $orders = $db->query('SELECT * FROM producao_os ORDER BY id DESC')->fetchAll();
    $resumos = prodResumoOs($db);
    $vazio = ['pecas' => 0, 'expedidas' => 0, 'gramas' => 0, 'gramas_exp' => 0, 'avanco' => 0, 'concluida' => false, 'status' => array_fill_keys(array_keys(PROD_STATUS), 0)];
    $andamento = 0; $atrasadas = 0; $aExpedir = 0; $somaAvanco = 0;
    foreach ($orders as &$o) {
        $o['r'] = $resumos[(int)$o['id']] ?? $vazio;
        [$o['prazo_cls'], $o['prazo_txt']] = prodPrazo($o['prazo'], $o['r']['concluida']);
        $o['grupo'] = $o['r']['concluida'] ? 'concluidas' : ($o['prazo_cls'] === 'late' ? 'atrasadas' : 'andamento');
        if (!$o['r']['concluida']) { $andamento++; $aExpedir += $o['r']['gramas'] - $o['r']['gramas_exp']; $somaAvanco += $o['r']['avanco']; }
        if ($o['grupo'] === 'atrasadas') $atrasadas++;
    }
    unset($o);
    $propostas = $manager ? $db->query('SELECT id,numero,cliente_nome,objeto FROM propostas ORDER BY id DESC LIMIT 300')->fetchAll() : [];
    $pre = ['numero' => '', 'cliente' => '', 'titulo' => '', 'proposta_id' => 0];
    if ($manager && ($pid = (int)($_GET['proposta'] ?? 0))) {
        foreach ($propostas as $p) if ((int)$p['id'] === $pid) $pre = ['numero' => '', 'cliente' => $p['cliente_nome'], 'titulo' => $p['objeto'], 'proposta_id' => $pid];
    }
    $maxNum = 0;
    foreach ($orders as $o) if (preg_match('/(\d+)/', $o['numero'], $m)) $maxNum = max($maxNum, (int)$m[1]);
    $sugestao = $maxNum ? (string)($maxNum + 1) : '';
?>
<div class="pg-head">
  <div><span class="eyebrow">Produção</span><h1 class="pg-title">Ordens de serviço</h1></div>
  <?php if ($manager): ?><button type="button" class="btn btn-primary" data-dialog-open="dlg-nova-os"><?= icon('plus') ?>Nova OS</button><?php endif ?>
</div>

<div class="os-stats">
  <div class="stat is-blue"><span class="stat-top">Em andamento</span><strong><?= $andamento ?></strong><small>ordens de serviço abertas</small></div>
  <div class="stat <?= $atrasadas ? 'is-red' : 'is-green' ?>"><span class="stat-top">Atrasadas</span><strong><?= $atrasadas ?></strong><small><?= $atrasadas ? 'passaram do prazo de entrega' : 'nenhuma fora do prazo' ?></small></div>
  <div class="stat is-orange"><span class="stat-top">Avanço médio</span><strong><?= e(prodFmtPct($andamento ? $somaAvanco / $andamento : 0)) ?></strong><small>das OS em andamento</small></div>
  <div class="stat is-yellow"><span class="stat-top">A expedir</span><strong><?= e(prodFmtPeso($aExpedir)) ?></strong><small>peso ainda não expedido</small></div>
</div>

<div class="os-toolbar">
  <div class="seg-tabs" role="tablist" data-os-tabs>
    <button type="button" class="is-on" data-grupo="ativas">Em andamento <b><?= $andamento ?></b></button>
    <button type="button" data-grupo="atrasadas">Atrasadas <b><?= $atrasadas ?></b></button>
    <button type="button" data-grupo="concluidas">Concluídas <b><?= count($orders) - $andamento ?></b></button>
    <button type="button" data-grupo="todas">Todas <b><?= count($orders) ?></b></button>
  </div>
  <label class="search-box"><?= icon('list') ?><input type="search" placeholder="Buscar OS, cliente ou serviço" data-os-busca aria-label="Buscar OS"></label>
</div>

<?php if (!$orders): ?>
  <div class="card empty-state"><p>Nenhuma OS cadastrada ainda.</p><?php if ($manager): ?><button type="button" class="btn btn-primary" data-dialog-open="dlg-nova-os">Abrir a primeira OS</button><?php endif ?></div>
<?php else: ?>
<div class="os-grid" data-os-grid>
  <?php foreach ($orders as $o): $r = $o['r']; ?>
  <a class="os-card" href="?os=<?= (int)$o['id'] ?>" data-grupo="<?= $o['grupo'] ?>" data-busca="<?= e(mb_strtolower($o['numero'] . ' ' . $o['cliente'] . ' ' . $o['titulo'], 'UTF-8')) ?>">
    <div class="os-card-top"><span class="os-num">OS <?= e($o['numero']) ?></span><span class="chip-prazo is-<?= $o['prazo_cls'] ?>"><?= e($o['prazo_txt']) ?></span></div>
    <strong class="os-cli"><?= e($o['cliente']) ?></strong>
    <span class="os-tit"><?= e($o['titulo']) ?></span>
    <div class="os-prog"><div class="os-prog-bar"><i style="width:<?= round($r['avanco'], 1) ?>%"></i></div><b><?= e(prodFmtPct($r['avanco'])) ?></b></div>
    <?php if ($r['pecas']): ?>
    <div class="os-mix" aria-hidden="true"><?php foreach ($r['status'] as $st => $n): if ($n): ?><i class="mix-<?= $st ?>" style="flex:<?= $n ?>"></i><?php endif; endforeach ?></div>
    <?php endif ?>
    <div class="os-meta">
      <span><?= (int)$r['expedidas'] ?>/<?= (int)$r['pecas'] ?> peças expedidas</span>
      <span><?= e(prodFmtPeso($r['gramas'])) ?></span>
      <span>Prazo <?= e(prodFmtData($o['prazo'])) ?></span>
    </div>
  </a>
  <?php endforeach ?>
</div>
<p class="text-muted os-none" data-os-none hidden>Nenhuma OS neste filtro.</p>
<?php endif ?>

<?php if ($manager): ?>
<dialog class="drawer" id="dlg-nova-os" <?= $pre['proposta_id'] ? 'data-auto-open' : '' ?>>
  <form method="POST" class="drawer-body">
    <header class="drawer-head"><div><span class="eyebrow">Nova OS</span><h2>Abrir OS após a aprovação</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <?= csrfField() ?><input type="hidden" name="action" value="criar_os">
    <div class="fg"><label>Orçamento / proposta de origem</label>
      <select name="proposta_id" data-proposta-select>
        <option value="">Sem vínculo</option>
        <?php foreach ($propostas as $p): ?><option value="<?= (int)$p['id'] ?>" data-cliente="<?= e($p['cliente_nome']) ?>" data-objeto="<?= e($p['objeto']) ?>" <?= (int)$p['id'] === $pre['proposta_id'] ? 'selected' : '' ?>><?= e(($p['numero'] ?: '#' . $p['id']) . ' — ' . $p['cliente_nome']) ?></option><?php endforeach ?>
      </select>
      <small class="text-muted">Escolhendo a proposta, cliente e serviço são preenchidos.</small></div>
    <div class="frow">
      <div class="fg"><label>Número da OS</label><input name="numero" required maxlength="50" value="<?= e($pre['numero'] ?: $sugestao) ?>"></div>
      <div class="fg"><label>Prazo de entrega</label><input type="date" name="prazo"></div>
    </div>
    <div class="fg"><label>Cliente</label><input name="cliente" required maxlength="255" value="<?= e($pre['cliente']) ?>"></div>
    <div class="fg"><label>Descrição da obra / serviço</label><input name="titulo" required maxlength="255" value="<?= e($pre['titulo']) ?>"></div>
    <div class="fg"><label>Data da aprovação do cliente</label><input type="date" name="aprovacao" required value="<?= e(date('Y-m-d')) ?>"></div>
    <footer class="drawer-foot"><button type="button" class="btn btn-ghost" data-dialog-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?>Abrir OS</button></footer>
  </form>
</dialog>
<?php endif ?>

<?php
// ════════════════════════════════════════════════════════════════════
// Uma OS
// ════════════════════════════════════════════════════════════════════
else:
    $s = $db->prepare('SELECT o.*, p.numero AS proposta_numero FROM producao_os o LEFT JOIN propostas p ON p.id=o.proposta_id WHERE o.id=?');
    $s->execute([$osId]);
    $os = $s->fetch();
    if (!$os) { echo '<div class="card">OS não encontrada.</div>'; layout_end(); exit; }
    prodGarantirRomaneios($db);
    $rows = prodFiltros($db, $osId, []);
    $r = prodResumoOs($db, $osId)[$osId] ?? ['pecas' => 0, 'expedidas' => 0, 'gramas' => 0, 'gramas_exp' => 0, 'avanco' => 0, 'concluida' => false, 'status' => array_fill_keys(array_keys(PROD_STATUS), 0)];
    [$prazoCls, $prazoTxt] = prodPrazo($os['prazo'], $r['concluida']);
    $people = prodPessoas($db);
    $nomes = array_column($people, 'username', 'id');
    $s = $db->prepare('SELECT * FROM producao_arquivos WHERE os_id=? ORDER BY id DESC'); $s->execute([$osId]); $files = $s->fetchAll();
    $s = $db->prepare("SELECT r.*, COUNT(rp.peca_id) AS pecas FROM producao_romaneios r LEFT JOIN producao_romaneio_pecas rp ON rp.romaneio_id=r.id WHERE r.os_id=? GROUP BY r.id ORDER BY r.id DESC");
    $s->execute([$osId]); $romaneios = $s->fetchAll();
    $visao = in_array($_GET['visao'] ?? '', ['quadro', 'galpao'], true) ? $_GET['visao'] : 'lista';
?>
<div class="os-page<?= $visao === 'galpao' ? ' is-galpao' : '' ?>" data-os-page data-os-id="<?= $osId ?>" data-csrf="<?= e($csrf) ?>" data-manager="<?= $manager ? 1 : 0 ?>">

<section class="os-head card">
  <div class="os-head-main">
    <div class="os-head-txt">
      <span class="eyebrow">OS <?= e($os['numero']) ?><?= $os['proposta_numero'] ? ' · Proposta ' . e($os['proposta_numero']) : '' ?></span>
      <h1 class="pg-title"><?= e($os['titulo']) ?></h1>
      <p class="os-head-sub"><strong><?= e($os['cliente']) ?></strong> · aprovada em <?= e(prodFmtData($os['aprovacao'])) ?> · entrega <?= e(prodFmtData($os['prazo'])) ?> <span class="chip-prazo is-<?= $prazoCls ?>"><?= e($prazoTxt) ?></span></p>
    </div>
    <div class="os-head-prog">
      <div class="ring" style="--p:<?= round($r['avanco'], 1) ?>" data-resumo-ring><span data-resumo="avanco_txt"><?= e(prodFmtPct($r['avanco'])) ?></span></div>
      <div class="os-head-nums">
        <div><b data-resumo="expedidas"><?= (int)$r['expedidas'] ?></b>/<b data-resumo="pecas"><?= (int)$r['pecas'] ?></b><span>peças expedidas</span></div>
        <div><b data-resumo="peso"><?= e(prodFmtPeso($r['gramas'])) ?></b><span>peso total</span></div>
      </div>
    </div>
  </div>
  <div class="os-head-actions">
    <?php if ($manager): ?>
      <a class="btn btn-primary btn-sm" href="/admin/producao_importar.php?os=<?= $osId ?>"><?= icon('upload') ?>Importar lista</a>
      <button type="button" class="btn btn-secondary btn-sm" data-dialog-open="dlg-peca-nova"><?= icon('plus') ?>Peça</button>
    <?php endif ?>
    <button type="button" class="btn btn-secondary btn-sm" data-dialog-open="dlg-docs"><?= icon('file') ?>Documentos <b class="cnt"><?= count($files) ?></b></button>
    <a class="btn btn-secondary btn-sm" href="#romaneios"><?= icon('receipt') ?>Romaneios <b class="cnt"><?= count($romaneios) ?></b></a>
    <?php if ($manager): ?><a class="btn btn-ghost btn-sm" href="#historico"><?= icon('clock') ?>Histórico</a><button type="button" class="btn btn-ghost btn-sm" data-dialog-open="dlg-editar-os"><?= icon('settings') ?>Editar OS</button><?php endif ?>
    <span class="flex1"></span>
    <nav class="seg-tabs seg-sm" aria-label="Visualização">
      <a href="?os=<?= $osId ?>" class="<?= $visao === 'lista' ? 'is-on' : '' ?>">Lista</a>
      <a href="?os=<?= $osId ?>&amp;visao=quadro" class="<?= $visao === 'quadro' ? 'is-on' : '' ?>">Quadro</a>
      <a href="?os=<?= $osId ?>&amp;visao=galpao" class="<?= $visao === 'galpao' ? 'is-on' : '' ?>">Modo galpão</a>
    </nav>
  </div>
</section>

<section class="pc-filters">
  <div class="st-chips" data-st-chips>
    <button type="button" class="st-chip is-on" data-st="">Todas <b data-st-count=""><?= (int)$r['pecas'] ?></b></button>
    <?php foreach (PROD_STATUS as $k => $label): ?>
      <button type="button" class="st-chip st-<?= $k ?>" data-st="<?= $k ?>"><?= e($label) ?> <b data-st-count="<?= $k ?>"><?= (int)$r['status'][$k] ?></b></button>
    <?php endforeach ?>
  </div>
  <div class="pc-search">
    <label class="search-box big"><?= icon('list') ?><input type="search" placeholder="Buscar TAG, material, desenho ou romaneio" data-pc-busca aria-label="Buscar peça" <?= $visao === 'galpao' ? 'autofocus' : '' ?>></label>
    <select data-pc-resp aria-label="Responsável"><option value="">Todos os responsáveis</option><option value="0">Sem responsável</option><?php foreach ($people as $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= e($pp['username']) ?></option><?php endforeach ?></select>
  </div>
</section>

<?php if (!$rows): ?>
  <div class="card empty-state"><p>Esta OS ainda não tem peças.</p><?php if ($manager): ?><div class="form-actions" style="justify-content:center"><a class="btn btn-primary" href="/admin/producao_importar.php?os=<?= $osId ?>">Importar lista de fabricação (.xlsx)</a><button type="button" class="btn btn-secondary" data-dialog-open="dlg-peca-nova">Cadastrar peça</button></div><?php endif ?></div>
<?php elseif ($visao === 'quadro'): ?>
  <div class="kanban" data-kanban>
    <?php foreach (PROD_STATUS as $k => $label): ?>
      <section class="kb-col kb-<?= $k ?>"><header><span class="prod-stage prod-stage-<?= $k ?>"><?= e($label) ?></span><b data-st-count="<?= $k ?>"><?= (int)$r['status'][$k] ?></b></header>
        <div class="kb-list">
        <?php foreach ($rows as $p): $e = prodEtapasDe($p); if (prodStatusDeEtapas($e) !== $k) continue; $av = prodAvanco($e); ?>
          <button type="button" class="kb-card" data-abrir data-busca="<?= e(mb_strtolower($p['tag'] . ' ' . $p['descricao'] . ' ' . $p['desenho'] . ' ' . $p['romaneio'], 'UTF-8')) ?>" data-resp="<?= (int)$p['responsavel_id'] ?>"
            data-peca="<?= e(json_encode(['id' => (int)$p['id'], 'versao' => (int)$p['versao'], 'data' => $p['data'], 'avulsas' => $p['avulsas'], 'descricao' => $p['descricao'], 'tag' => $p['tag'], 'desenho' => $p['desenho'], 'revisao' => $p['revisao'], 'quantidade' => (int)$p['quantidade'], 'peso_unitario' => (string)(float)$p['peso_unitario'], 'responsavel_id' => (int)$p['responsavel_id'], 'responsavel' => $p['responsavel'] ?? '', 'romaneio' => $p['romaneio'], 'etapas' => $e, 'status' => $k], JSON_UNESCAPED_UNICODE)) ?>">
            <strong><?= e($p['tag'] ?: 'Peça #' . $p['id']) ?></strong><span><?= e($p['descricao']) ?></span>
            <div class="pc-bar"><i style="width:<?= round($av, 1) ?>%"></i></div>
            <small><?= (int)$p['quantidade'] ?> pç · <?= e(prodFmtPeso(prodGramas($p))) ?><?= $p['responsavel'] ? ' · ' . e($p['responsavel']) : '' ?></small>
          </button>
        <?php endforeach ?>
        </div>
      </section>
    <?php endforeach ?>
  </div>
  <p class="text-muted kb-hint">Toque num cartão para atualizar as etapas. A lista mostra as etapas uma a uma.</p>
<?php else: ?>
  <div class="card pc-card">
    <div class="pc-scroll">
      <table class="pc-table" data-pc-table>
        <thead><tr><th class="pc-sel"><input type="checkbox" data-sel-all aria-label="Selecionar todas as peças visíveis"></th><th>Peça</th><th class="pc-num">Qtd.</th><th>Peso</th><th>Responsável</th><th>Etapas <small>toque para avançar</small></th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $p) echo prodLinhaHtml($p, $manager); ?>
        </tbody>
      </table>
    </div>
    <div class="pc-foot"><span data-pc-info></span><button type="button" class="btn btn-ghost btn-sm" data-pc-mais hidden>Mostrar mais</button></div>
  </div>

  <div class="bulk" data-bulk hidden>
    <span class="bulk-info"><b data-bulk-n>0</b> selecionadas · <b data-bulk-peso>0 kg</b></span>
    <div class="bulk-acts">
      <select data-bulk-etapa aria-label="Etapa"><option value="">Concluir etapa…</option><?php foreach (PROD_FABRICACAO as $k): ?><option value="<?= $k ?>"><?= e(PROD_ETAPAS[$k][0]) ?> 100%</option><?php endforeach ?></select>
      <?php if ($manager): ?>
        <select data-bulk-resp aria-label="Responsável"><option value="">Atribuir responsável…</option><option value="0">Ninguém</option><?php foreach ($people as $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= e($pp['username']) ?></option><?php endforeach ?></select>
        <button type="button" class="btn btn-primary btn-sm" data-bulk-romaneio><?= icon('receipt') ?>Gerar romaneio</button>
      <?php endif ?>
      <button type="button" class="btn btn-ghost btn-sm" data-bulk-limpar>Limpar</button>
    </div>
  </div>
<?php endif ?>

<section class="card" id="romaneios">
  <div class="sec-head"><h2 class="card-title">Romaneios de expedição</h2><?php if ($manager && $visao !== 'quadro' && $rows): ?><span class="text-muted">Selecione peças fabricadas na lista e clique em <b>Gerar romaneio</b>.</span><?php endif ?></div>
  <?php if (!$romaneios): ?><p class="text-muted">Nenhum romaneio ainda.</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>Romaneio</th><th>Data</th><th>Peças</th><th>Transportador</th><th>Situação</th><th></th></tr></thead><tbody>
    <?php foreach ($romaneios as $rm): ?>
      <tr data-href="/admin/producao_romaneio.php?id=<?= (int)$rm['id'] ?>"><td><strong><?= e($rm['numero']) ?></strong></td><td><?= e(prodFmtData($rm['data'])) ?></td><td><?= (int)$rm['pecas'] ?></td><td><?= e($rm['transportador'] ?: '—') ?></td>
        <td><span class="rm-sit is-<?= ['aberto' => 'open', 'expedido' => 'done', 'cancelado' => 'off'][$rm['situacao']] ?? '' ?>"><?= e(['aberto' => 'Aberto', 'expedido' => 'Expedido', 'cancelado' => 'Cancelado'][$rm['situacao']] ?? $rm['situacao']) ?></span></td>
        <td><a class="btn btn-ghost btn-sm" href="/admin/producao_romaneio.php?id=<?= (int)$rm['id'] ?>">Abrir</a></td></tr>
    <?php endforeach ?>
  </tbody></table></div><?php endif ?>
</section>

<?php if ($manager):
    $s = $db->prepare('SELECT COUNT(*) FROM producao_auditoria WHERE os_id=? AND acao NOT IN (\'importar_peca\',\'romaneio_peca\')'); $s->execute([$osId]);
    $auditPages = max(1, (int)ceil((int)$s->fetchColumn() / 40)); $auditPage = min($auditPages, max(1, (int)($_GET['audit_page'] ?? 1)));
    $s = $db->prepare('SELECT * FROM producao_auditoria WHERE os_id=? AND acao NOT IN (\'importar_peca\',\'romaneio_peca\') ORDER BY id DESC LIMIT 40 OFFSET ' . (($auditPage - 1) * 40));
    $s->execute([$osId]); $history = $s->fetchAll();
?>
<section class="card" id="historico">
  <h2 class="card-title">Histórico</h2>
  <?php if (!$history): ?><p class="text-muted">Nada registrado ainda.</p><?php endif ?>
  <ol class="timeline">
  <?php foreach ($history as $h): $peca = prodHistoricoPeca($h); ?>
    <li>
      <div class="tl-when"><?= e(prodFmtDataHora($h['created_at'])) ?></div>
      <div class="tl-what"><b><?= e($h['login']) ?></b><?= $peca !== '' ? ' · <span class="tl-tag">' . e($peca) . '</span>' : '' ?>
        <ul><?php foreach (prodHistoricoFrases($h, $nomes) as $fr): ?><li><?= e($fr) ?></li><?php endforeach ?></ul>
      </div>
    </li>
  <?php endforeach ?>
  </ol>
  <?php if ($auditPages > 1): ?><div class="form-actions" style="margin-top:12px"><span class="text-muted">Página <?= $auditPage ?> de <?= $auditPages ?></span>
    <?php if ($auditPage > 1): ?><a class="btn btn-ghost btn-sm" href="?os=<?= $osId ?>&amp;audit_page=<?= $auditPage - 1 ?>#historico">Mais recentes</a><?php endif ?>
    <?php if ($auditPage < $auditPages): ?><a class="btn btn-ghost btn-sm" href="?os=<?= $osId ?>&amp;audit_page=<?= $auditPage + 1 ?>#historico">Mais antigas</a><?php endif ?></div><?php endif ?>
</section>
<?php endif ?>

<!-- Painel lateral da peça -->
<dialog class="drawer" id="dlg-peca" data-peca-drawer>
  <form class="drawer-body" data-peca-form>
    <header class="drawer-head"><div><span class="eyebrow" data-pf="status-label">Peça</span><h2 data-pf="titulo">Peça</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <input type="hidden" name="id"><input type="hidden" name="versao">
    <div class="pf-etapas">
      <?php foreach (PROD_ETAPAS as $k => [$label, $peso]): $bloq = $k === 'exd' && !$manager; ?>
        <div class="pf-etapa"><span><?= e($label) ?> <small><?= $peso ?>%</small></span>
          <div class="seg seg-pct" role="radiogroup" aria-label="<?= e($label) ?>">
            <?php foreach ([0, 25, 50, 75, 100] as $v): ?><label><input type="radio" name="etapas[<?= $k ?>]" value="<?= $v ?>" <?= $bloq ? 'disabled' : '' ?>><span><?= $v ?></span></label><?php endforeach ?>
          </div></div>
      <?php endforeach ?>
      <p class="text-muted pf-nota"><?= $manager ? 'Expedição 100% conclui todas as etapas. O normal é expedir pelo romaneio.' : 'A expedição muda pelo romaneio.' ?></p>
    </div>
    <?php if ($manager): ?>
    <fieldset class="pf-dados"><legend>Dados da peça</legend>
      <div class="frow"><div class="fg"><label>TAG</label><input name="tag" maxlength="150"></div><div class="fg"><label>Data</label><input type="date" name="data"></div></div>
      <div class="fg"><label>Descrição do material</label><input name="descricao" maxlength="255" required></div>
      <div class="frow"><div class="fg"><label>Nº desenho</label><input name="desenho" maxlength="255"></div><div class="fg"><label>Revisão</label><input name="revisao" maxlength="30"></div></div>
      <div class="frow"><div class="fg"><label>Quantidade</label><input type="number" name="quantidade" min="1" max="1000000" step="1" required></div><div class="fg"><label>Peso de cada peça (kg)</label><input type="number" name="peso_unitario" min="0" max="9999999.999" step="0.001" required></div></div>
      <div class="frow"><div class="fg"><label>Responsável</label><select name="responsavel_id"><option value="">Não definido</option><?php foreach ($people as $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= e($pp['username']) ?></option><?php endforeach ?></select></div><div class="fg"><label>Avulsas</label><input name="avulsas" maxlength="100"></div></div>
      <div class="fg"><label>Nº romaneio</label><input name="romaneio" maxlength="100"></div>
    </fieldset>
    <?php else: ?>
    <dl class="pf-ro" data-pf-ro></dl>
    <?php endif ?>
    <p class="pf-msg" data-pf-msg role="status"></p>
    <footer class="drawer-foot"><button type="button" class="btn btn-ghost" data-dialog-close>Fechar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?>Salvar</button></footer>
  </form>
</dialog>

<?php if ($manager): ?>
<dialog class="drawer" id="dlg-peca-nova">
  <form method="POST" class="drawer-body">
    <header class="drawer-head"><div><span class="eyebrow">OS <?= e($os['numero']) ?></span><h2>Cadastrar peça</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <?= csrfField() ?><input type="hidden" name="action" value="adicionar_peca"><input type="hidden" name="os_id" value="<?= $osId ?>">
    <div class="frow"><div class="fg"><label>TAG</label><input name="tag" maxlength="150"></div><div class="fg"><label>Data</label><input type="date" name="data"></div></div>
    <div class="fg"><label>Descrição do material</label><input name="descricao" maxlength="255" required></div>
    <div class="frow"><div class="fg"><label>Nº desenho</label><input name="desenho" maxlength="255"></div><div class="fg"><label>Revisão</label><input name="revisao" maxlength="30"></div></div>
    <div class="frow"><div class="fg"><label>Quantidade</label><input type="number" name="quantidade" value="1" min="1" max="1000000" step="1" required></div><div class="fg"><label>Peso de cada peça (kg)</label><input type="number" name="peso_unitario" value="0" min="0" max="9999999.999" step="0.001" required></div></div>
    <div class="frow"><div class="fg"><label>Responsável</label><select name="responsavel_id"><option value="">Não definido</option><?php foreach ($people as $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= e($pp['username']) ?></option><?php endforeach ?></select></div><div class="fg"><label>Avulsas</label><input name="avulsas" maxlength="100"></div></div>
    <input type="hidden" name="romaneio" value="">
    <footer class="drawer-foot"><button type="button" class="btn btn-ghost" data-dialog-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?>Salvar peça</button></footer>
  </form>
</dialog>

<dialog class="drawer" id="dlg-editar-os">
  <form method="POST" class="drawer-body">
    <header class="drawer-head"><div><span class="eyebrow">OS <?= e($os['numero']) ?></span><h2>Editar OS</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <?= csrfField() ?><input type="hidden" name="action" value="editar_os"><input type="hidden" name="os_id" value="<?= $osId ?>">
    <div class="frow"><div class="fg"><label>Número da OS</label><input name="numero" required maxlength="50" value="<?= e($os['numero']) ?>"></div><div class="fg"><label>Prazo de entrega</label><input type="date" name="prazo" value="<?= e((string)$os['prazo']) ?>"></div></div>
    <div class="fg"><label>Cliente</label><input name="cliente" required maxlength="255" value="<?= e($os['cliente']) ?>"></div>
    <div class="fg"><label>Descrição da obra / serviço</label><input name="titulo" required maxlength="255" value="<?= e($os['titulo']) ?>"></div>
    <div class="fg"><label>Data da aprovação</label><input type="date" name="aprovacao" required value="<?= e($os['aprovacao']) ?>"></div>
    <footer class="drawer-foot"><button type="button" class="btn btn-ghost" data-dialog-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?>Salvar</button></footer>
  </form>
</dialog>

<dialog class="drawer" id="dlg-romaneio">
  <form method="POST" action="/admin/producao_romaneio.php" class="drawer-body" data-romaneio-form>
    <header class="drawer-head"><div><span class="eyebrow">OS <?= e($os['numero']) ?></span><h2>Gerar romaneio</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <?= csrfField() ?><input type="hidden" name="action" value="criar"><input type="hidden" name="os_id" value="<?= $osId ?>">
    <p class="rm-resumo" data-rm-resumo></p>
    <div data-rm-ids></div>
    <div class="frow"><div class="fg"><label>Data de saída</label><input type="date" name="data" value="<?= e(date('Y-m-d')) ?>"></div><div class="fg"><label>Placa</label><input name="placa" maxlength="20"></div></div>
    <div class="fg"><label>Transportador / motorista</label><input name="transportador" maxlength="150"></div>
    <div class="fg"><label>Observação</label><input name="observacao" maxlength="255"></div>
    <p class="text-muted">As peças ficam "em romaneio" até você confirmar a saída na tela do romaneio. Só entram peças com preparação, montagem, solda e acabamento concluídos; a pintura é opcional.</p>
    <footer class="drawer-foot"><button type="button" class="btn btn-ghost" data-dialog-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('receipt') ?>Gerar romaneio</button></footer>
  </form>
</dialog>
<?php endif ?>

<dialog class="drawer" id="dlg-docs">
  <div class="drawer-body">
    <header class="drawer-head"><div><span class="eyebrow">OS <?= e($os['numero']) ?></span><h2>Documentos e desenhos</h2></div><button type="button" class="tb-icon" data-dialog-close aria-label="Fechar">✕</button></header>
    <?php if (!$files): ?><p class="text-muted">Nenhum documento anexado.</p><?php else: ?>
    <ul class="doc-list"><?php foreach ($files as $file): ?><li><a href="/admin/producao_arquivo.php?id=<?= (int)$file['id'] ?>"><?= icon('file') ?><?= e($file['nome']) ?></a><small><?= e(prodFmtDataHora($file['created_at'])) ?></small></li><?php endforeach ?></ul>
    <?php endif ?>
    <?php if ($manager): ?>
    <form method="POST" enctype="multipart/form-data" action="/admin/producao_arquivo.php" class="doc-up">
      <?= csrfField() ?><input type="hidden" name="os_id" value="<?= $osId ?>">
      <label class="drop" style="position:relative"><?= icon('upload') ?><strong data-file-name>Escolher arquivo</strong><span>PDF, imagem, DWG, DXF, XLSX, XLS ou CSV · até 20 MB</span>
        <input type="file" name="arquivo" accept=".xlsx,.xls,.csv,.pdf,.png,.jpg,.jpeg,.dwg,.dxf" required></label>
      <button class="btn btn-primary" type="submit"><?= icon('upload') ?>Anexar</button>
    </form>
    <?php endif ?>
  </div>
</dialog>

</div>
<?php endif ?>
<script src="/js/producao-os.js?v=20261207b" defer></script>
<?php layout_end(); ?>
