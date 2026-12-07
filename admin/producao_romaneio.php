<?php
/**
 * PCP — romaneio de expedição: gerar a partir das peças selecionadas, imprimir (PDF pelo navegador),
 * confirmar a saída (peças expedidas) ou cancelar (peças voltam a "fabricadas").
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_producao_painel.php';

$db = db();
if (!prodReady($db)) redirect('/admin/producao.php');
prodGarantirRomaneios($db);
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    prodRequireManager();
    $acao = $_POST['action'] ?? '';
    $osId = (int)($_POST['os_id'] ?? 0);
    try {
        if ($acao === 'criar') {
            $rid = prodCriarRomaneio($db, $osId, (array)($_POST['ids'] ?? []), $_POST);
            redirect('/admin/producao_romaneio.php?id=' . $rid . '&novo=1');
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($acao === 'confirmar') { prodConfirmarRomaneio($db, $id); redirect('/admin/producao_romaneio.php?id=' . $id . '&confirmado=1'); }
        if ($acao === 'cancelar') { prodCancelarRomaneio($db, $id); redirect('/admin/producao.php?os=' . $osId . '&romaneio_cancelado=1'); }
        throw new InvalidArgumentException('Ação inválida.');
    } catch (InvalidArgumentException $e) {
        if ($acao === 'criar') {
            $_SESSION['prod_flash_erro'] = $e->getMessage();
            redirect('/admin/producao.php?os=' . $osId);
        }
        $erro = $e->getMessage();
    }
}

$r = prodRomaneio($db, (int)($_GET['id'] ?? $_POST['id'] ?? 0));
if (!$r) { http_response_code(404); layout_start('Produção — Romaneio', 'producao'); echo '<div class="card">Romaneio não encontrado.</div>'; layout_end(); exit; }
$total = 0; $itens = 0;
foreach ($r['pecas'] as $p) { $total += prodGramas($p); $itens += (int)$p['quantidade']; }
$situacoes = ['aberto' => ['Aberto · aguardando saída', 'is-open'], 'expedido' => ['Expedido', 'is-done'], 'cancelado' => ['Cancelado', 'is-off']];
[$sitLabel, $sitClass] = $situacoes[$r['situacao']] ?? [$r['situacao'], ''];
layout_start('Produção — Romaneio ' . $r['numero'], 'producao');
?>
<link rel="stylesheet" href="/css/producao.css?v=20261207">
<?php if ($erro): ?><div class="alert alert-error"><?= e($erro) ?></div><?php endif ?>
<?php if (isset($_GET['novo'])): ?><div class="alert alert-success">Romaneio gerado. As peças ficaram "em romaneio" até você confirmar a saída.</div><?php endif ?>
<?php if (isset($_GET['confirmado'])): ?><div class="alert alert-success">Saída confirmada. As peças estão expedidas.</div><?php endif ?>

<div class="rm-actions no-print">
  <a class="btn btn-ghost" href="/admin/producao.php?os=<?= (int)$r['os_id'] ?>"><?= icon('back') ?>OS <?= e($r['os_numero']) ?></a>
  <span class="rm-sit <?= $sitClass ?>"><?= e($sitLabel) ?></span>
  <span style="flex:1"></span>
  <button type="button" class="btn btn-secondary" data-print><?= icon('file') ?>Imprimir / salvar PDF</button>
  <?php if ($r['situacao'] === 'aberto' && podeGerenciarProducao()): ?>
    <form method="POST" data-confirm="Cancelar o romaneio <?= e($r['numero']) ?>? As peças voltam para a lista como fabricadas.">
      <?= csrfField() ?><input type="hidden" name="action" value="cancelar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="os_id" value="<?= (int)$r['os_id'] ?>">
      <button class="btn btn-ghost" type="submit">Cancelar romaneio</button>
    </form>
    <form method="POST" data-confirm="Confirmar a saída das <?= count($r['pecas']) ?> peças do romaneio <?= e($r['numero']) ?>? Elas ficarão como expedidas.">
      <?= csrfField() ?><input type="hidden" name="action" value="confirmar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button class="btn btn-primary" type="submit"><?= icon('check') ?>Confirmar expedição</button>
    </form>
  <?php endif ?>
</div>

<article class="rm-doc">
  <header class="rm-head">
    <div class="rm-brand"><img src="/img/logo.png" alt=""><div><strong>AXION</strong><span>Caldeiraria e estruturas metálicas</span></div></div>
    <div class="rm-title"><span>ROMANEIO DE EXPEDIÇÃO</span><strong><?= e($r['numero']) ?></strong></div>
  </header>
  <dl class="rm-meta">
    <div><dt>OS</dt><dd><?= e($r['os_numero']) ?></dd></div>
    <div><dt>Cliente</dt><dd><?= e($r['cliente']) ?></dd></div>
    <div class="wide"><dt>Obra / serviço</dt><dd><?= e($r['titulo']) ?></dd></div>
    <div><dt>Data</dt><dd><?= e(prodFmtData($r['data'])) ?></dd></div>
    <div><dt>Transportador</dt><dd><?= e($r['transportador'] ?: '—') ?></dd></div>
    <div><dt>Placa</dt><dd><?= e($r['placa'] ?: '—') ?></dd></div>
    <div><dt>Emitido por</dt><dd><?= e($r['criado_por'] ?? '—') ?></dd></div>
  </dl>
  <table class="rm-table">
    <thead><tr><th>#</th><th>TAG</th><th>Descrição</th><th>Desenho / rev.</th><th class="num">Qtd.</th><th class="num">Peso unit. (kg)</th><th class="num">Peso total (kg)</th></tr></thead>
    <tbody>
    <?php foreach ($r['pecas'] as $i => $p): ?>
      <tr><td><?= $i + 1 ?></td><td><strong><?= e($p['tag'] ?: '#' . $p['id']) ?></strong></td><td><?= e($p['descricao']) ?></td>
        <td><?= e(trim($p['desenho'] . ' ' . $p['revisao']) ?: '—') ?></td><td class="num"><?= (int)$p['quantidade'] ?></td>
        <td class="num"><?= e(number_format((float)$p['peso_unitario'], 3, ',', '.')) ?></td><td class="num"><?= e(number_format(prodGramas($p) / 1000, 3, ',', '.')) ?></td></tr>
    <?php endforeach ?>
    </tbody>
    <tfoot><tr><td colspan="4">Total · <?= count($r['pecas']) ?> linhas</td><td class="num"><?= $itens ?></td><td></td><td class="num"><?= e(number_format($total / 1000, 3, ',', '.')) ?></td></tr></tfoot>
  </table>
  <?php if ($r['observacao']): ?><p class="rm-obs"><strong>Observação:</strong> <?= e($r['observacao']) ?></p><?php endif ?>
  <div class="rm-sign">
    <div><span></span>Expedido por (Axion)</div>
    <div><span></span>Transportador</div>
    <div><span></span>Recebido por (cliente) · data</div>
  </div>
  <?php if ($r['situacao'] === 'expedido'): ?><p class="rm-foot">Saída confirmada em <?= e(prodFmtDataHora($r['confirmado_em'])) ?>.</p><?php endif ?>
  <?php if ($r['situacao'] === 'cancelado'): ?><p class="rm-foot rm-cancel">ROMANEIO CANCELADO</p><?php endif ?>
</article>
<script src="/js/producao-os.js?v=20261207b" defer></script>
<?php layout_end(); ?>
