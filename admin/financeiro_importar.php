<?php
/**
 * Financeiro — Importar / atualizar pela planilha (.xlsx) — OWASP A01, A03, A04, A08, A09
 * Etapas: 1) enviar arquivo  2) conferir o que muda  3) aplicar.
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_financeiro_sincronizar.php';

$db = db();
$erro = '';
const SYNC_MAX_BYTES = 8 * 1024 * 1024;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $acao = $_POST['action'] ?? '';
    // Planilhas grandes: mais tempo e memória que o padrão da hospedagem, quando ela permitir.
    @set_time_limit(180);
    $mem = trim((string)ini_get('memory_limit'));
    $memMb = (int)$mem * (['G' => 1024, 'M' => 1, 'K' => 1 / 1024][strtoupper(substr($mem, -1))] ?? 1 / 1048576);
    if ($mem !== '-1' && $memMb < 256) @ini_set('memory_limit', '256M');
    try {
        if ($acao === 'ler') {
            $up = $_FILES['planilha'] ?? null;
            if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) {
                throw new InvalidArgumentException('Escolha o arquivo .xlsx da planilha de centros de custo.');
            }
            if ($up['size'] > SYNC_MAX_BYTES) throw new InvalidArgumentException('Arquivo maior que 8 MB.');
            if (strtolower(pathinfo((string)$up['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new InvalidArgumentException('Envie a planilha no formato .xlsx (Excel). Se estiver aberta, salve antes de enviar.');
            }
            foreach (['ZipArchive', 'XMLReader', 'SimpleXMLElement'] as $class) {
                if (!class_exists($class)) throw new InvalidArgumentException('A hospedagem precisa das extensões ZIP e XML do PHP para ler a planilha.');
            }
            $sha = hash_file('sha256', $up['tmp_name']);
            $faixa = !empty($_POST['so_area']) ? syncAreaImpressao($up['tmp_name']) : null;
            $plano = syncPlanejar(financeiroAbasCarga($up['tmp_name']), $faixa);
            if (!$plano['lancamentos'] && !$plano['folha']) throw new InvalidArgumentException('Nenhum lançamento encontrado na planilha.');
            $_SESSION['fin_sync'] = ['nome' => mb_substr(basename((string)$up['name']), 0, 120), 'sha' => $sha, 'plano' => $plano, 'em' => time()];
            redirect('/admin/financeiro_importar.php?etapa=conferir');
        }
        if ($acao === 'cancelar') {
            unset($_SESSION['fin_sync']);
            redirect('/admin/financeiro_importar.php');
        }
        if ($acao === 'aplicar') {
            $sync = $_SESSION['fin_sync'] ?? null;
            if (!$sync || !hash_equals($sync['sha'], (string)($_POST['sha'] ?? ''))) {
                throw new InvalidArgumentException('A prévia expirou. Envie a planilha novamente.');
            }
            $lista = fn($k) => array_values(array_filter((array)($_POST[$k] ?? []), 'is_numeric'));
            $feito = syncAplicar($db, $sync['plano'], [
                'novos' => $lista('sel_novos'), 'baixar' => $lista('sel_baixar'), 'conferir' => $lista('sel_conferir'),
                'folha' => $lista('sel_folha'), 'cadastro' => isset($_POST['sel_cadastro']),
            ], $sync['nome'], $sync['sha']);
            unset($_SESSION['fin_sync']);
            $_SESSION['fin_sync_feito'] = $feito + ['arquivo' => $sync['nome']];
            redirect('/admin/financeiro_importar.php?etapa=pronto');
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        $erro = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Axion importar planilha] ' . $e->getMessage());
        // Tela restrita a administradores: mostrar a causa técnica ajuda a resolver problemas da hospedagem.
        $erro = 'Não foi possível ler ou gravar a planilha. Nada foi alterado. Detalhe técnico: '
            . get_class($e) . ' — ' . mb_substr($e->getMessage(), 0, 300) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
            . ' · PHP ' . PHP_VERSION . ' · memória ' . ini_get('memory_limit');
    }
}

$etapa = $_GET['etapa'] ?? (($_POST['action'] ?? '') === 'aplicar' ? 'conferir' : '');
$sync = $_SESSION['fin_sync'] ?? null;
if ($sync && time() - $sync['em'] > 3600) { unset($_SESSION['fin_sync']); $sync = null; }
$feito = $etapa === 'pronto' ? ($_SESSION['fin_sync_feito'] ?? null) : null;
if ($etapa === 'pronto' && !$feito) $etapa = '';
if ($etapa === 'conferir' && !$sync) $etapa = '';
$cmp = $etapa === 'conferir' ? syncComparar($db, $sync['plano']) : null;
$pendAbertas = (int)$db->query('SELECT COUNT(*) FROM centro_import_pendencias WHERE resolvida = 0')->fetchColumn();

$valor = fn(array $it): float => (float)($it['tipo'] === 'ENTRADA' ? $it['entrada'] : $it['saida']);
$data = fn(?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';

/** Tabela de lançamentos da prévia. */
function syncTabela(array $itens, ?string $nome, callable $valor, callable $data, string $extra = '', string $grupo = ''): void {
    $grupo = $nome ? ($grupo ?: $nome) : null;
    if (!$itens) { echo '<p class="text-muted">Nada nesta categoria.</p>'; return; } ?>
    <?php if ($grupo): ?>
      <div class="sync-tools">
        <label><input type="checkbox" data-check-all="<?= e($grupo) ?>" checked> Selecionar todos</label>
        <span><strong data-check-count="<?= e($grupo) ?>"><?= count(array_filter($itens, fn($i) => empty($i['aviso']) && empty($i['parecido']))) ?></strong> de <?= count($itens) ?> selecionados</span>
      </div>
    <?php endif ?>
    <div class="table-wrap"><table class="sync-table">
      <thead><tr><?php if ($grupo): ?><th class="chk"><span class="sr-only">Incluir</span></th><?php endif ?><th>Linha</th><th>Vencimento</th><th>Fornecedor / cliente</th><th>Documento</th><th class="num">Valor</th><th>Observação</th></tr></thead>
      <tbody>
      <?php foreach ($itens as $it):
        $alerta = trim(($it['aviso'] ?? '') . (!empty($it['parecido']) ? ' Parecido com o lançamento ' . $it['parecido'] . ' já existente.' : ''));
        $marcado = $alerta === ''; ?>
        <tr class="<?= $grupo && !$marcado ? 'is-off' : '' ?>">
          <?php if ($grupo): ?><td class="chk"><input type="checkbox" name="<?= e($nome) ?>[]" value="<?= (int)($it['chave'] ?? $it['linha']) ?>" data-check="<?= e($grupo) ?>" <?= $marcado ? 'checked' : '' ?> aria-label="Incluir linha <?= (int)$it['linha'] ?>"></td><?php endif ?>
          <td class="mono text-muted"><?= (int)$it['linha'] ?></td>
          <td class="mono"><?= e($data($it['vencimento'])) ?><div class="td-sub">Emissão <?= e($data($it['emissao'])) ?></div></td>
          <td><strong><?= e($it['fornecedor'] ?: '—') ?></strong><div class="td-sub"><?= e($it['descricao']) ?></div></td>
          <td class="td-sub"><?= e(implode(' · ', array_filter([$it['nfe'] && $it['nfe'] !== '-' ? 'NF ' . $it['nfe'] : '', $it['parcela'] ? 'Parc. ' . $it['parcela'] : '', $it['os'] && $it['os'] !== '-' ? 'OS ' . $it['os'] : '']))) ?: '—' ?></td>
          <td class="num mono"><strong class="<?= $it['tipo'] === 'ENTRADA' ? 'money-in' : '' ?>"><?= e(brl($valor($it))) ?></strong></td>
          <td class="td-sub"><?php if ($alerta): ?><span class="warn-ico">!</span><span style="color:var(--yellow)"><?= e($alerta) ?></span><br><?php endif ?><?= e(trim(($it['obs'] ?? '') . ($extra && !empty($it[$extra]) ? ' ' . $it[$extra] : ''))) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
<?php }

layout_start('Financeiro — Importar planilha', 'financeiro');
?>
<div class="page-head">
  <div>
    <span class="eyebrow">Atualizar pelo Excel</span>
    <h2>Importar planilha de centros de custo</h2>
    <p>Envie o .xlsx com as abas <strong>Fluxo de Caixa</strong> e <strong>Custos Fixos</strong>. Antes de gravar, o sistema mostra o que é novo, o que vai ser marcado como pago e o que já está lançado.</p>
  </div>
  <?php if ($pendAbertas): ?><a class="btn btn-ghost" href="/admin/financeiro_pendencias.php"><?= icon('alert') ?>Linhas a conferir (<?= $pendAbertas ?>)</a><?php endif ?>
</div>

<ol class="steps" aria-label="Etapas">
  <li class="<?= $etapa === '' ? 'is-on' : 'is-done' ?>"><b><?= $etapa === '' ? '1' : '✓' ?></b>Enviar planilha</li>
  <li class="<?= $etapa === 'conferir' ? 'is-on' : ($etapa === 'pronto' ? 'is-done' : '') ?>"><b><?= $etapa === 'pronto' ? '✓' : '2' ?></b>Conferir mudanças</li>
  <li class="<?= $etapa === 'pronto' ? 'is-on' : '' ?>"><b>3</b>Pronto</li>
</ol>

<?php if ($erro): ?><div data-toast-inline><div class="alert alert-error" role="alert"><?= icon('alert') ?><span><?= e($erro) ?></span></div></div><?php endif ?>

<?php if ($etapa === ''): ?>
  <div class="dash-grid">
    <form class="card" method="POST" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="ler">
      <label class="drop" style="position:relative">
        <?= icon('sheet') ?>
        <strong data-file-name>Arraste a planilha aqui ou clique para escolher</strong>
        <span>Arquivo .xlsx de até 8 MB · nada é gravado nesta etapa</span>
        <input type="file" name="planilha" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
      </label>
      <label class="check-line" style="display:flex;gap:10px;align-items:flex-start;margin-top:14px;cursor:pointer">
        <input type="checkbox" name="so_area" value="1" checked style="margin-top:3px">
        <span><strong>Usar só a área de impressão do Fluxo de Caixa</strong><span class="td-sub" style="display:block">As mesmas linhas que saem no PDF. Desmarque para ler a aba inteira.</span></span>
      </label>
      <div class="form-actions" style="margin-top:16px;justify-content:flex-end">
        <button class="btn btn-primary" type="submit"><?= icon('upload') ?>Ler planilha e conferir</button>
      </div>
    </form>
    <div class="card">
      <h2 class="card-title">Como a planilha é lida</h2>
      <div class="mini-list">
        <div class="mini-item"><div><strong>Saída com fundo verde</strong><span>Entra como <b>paga</b>. Se já existir em aberto no sistema, é marcada como paga.</span></div></div>
        <div class="mini-item"><div><strong>Saída sem verde</strong><span>Entra em aberto, em Contas a pagar.</span></div></div>
        <div class="mini-item"><div><strong>Entradas</strong><span>Entram <b>em aberto</b> para você conferir uma a uma em Contas a receber.</span></div></div>
        <div class="mini-item"><div><strong>Já lançado no sistema</strong><span>Não duplica. Nada é apagado, reaberto ou tem valor alterado.</span></div></div>
        <div class="mini-item"><div><strong>Custos Fixos</strong><span>Cadastra funcionários novos, completa função e PIX vazios e lança a folha que falta como “a confirmar”.</span></div></div>
      </div>
    </div>
  </div>

<?php elseif ($etapa === 'conferir'):
  $novos = $cmp['novos'];
  $nPagas = array_values(array_filter($novos, fn($i) => $i['tipo'] === 'SAIDA' && $i['paga']));
  $nAbertas = array_values(array_filter($novos, fn($i) => $i['tipo'] === 'SAIDA' && !$i['paga']));
  $nEntradas = array_values(array_filter($novos, fn($i) => $i['tipo'] === 'ENTRADA'));
  $soma = fn(array $l) => array_sum(array_map($valor, $l));
  $folhaNovos = $cmp['folha_novos'];
  $usaFunc = array_flip(array_column($folhaNovos, 'chave'));
  $funcNovos = array_filter($cmp['func_novos'], fn($k) => isset($usaFunc[$k]), ARRAY_FILTER_USE_KEY);
  $porPeriodo = [];
  foreach ($folhaNovos as $pg) $porPeriodo[$pg['periodo']['data'] . '|' . $pg['periodo']['rotulo']][] = $pg;
  krsort($porPeriodo);
?>
  <div class="card" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:14px 20px">
    <div style="display:flex;align-items:center;gap:12px"><?= icon('sheet') ?><div><strong><?= e($sync['nome']) ?></strong><div class="td-sub"><?= count($sync['plano']['lancamentos']) ?> movimentos no Fluxo de Caixa<?= !empty($sync['plano']['faixa']) ? ' (linhas ' . (int)$sync['plano']['faixa'][0] . '–' . (int)$sync['plano']['faixa'][1] . ', área de impressão)' : ' (aba inteira)' ?> · <?= count($sync['plano']['folha']) ?> pagamentos em Custos Fixos</div></div></div>
    <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="cancelar"><button class="btn btn-ghost btn-sm" type="submit">Trocar arquivo</button></form>
  </div>

  <div class="sync-sum">
    <div class="stat is-orange"><span class="stat-top">Novos lançamentos<?= icon('plus') ?></span><strong><?= count($novos) ?></strong><small><?= count($nPagas) ?> pagos · <?= count($nAbertas) ?> a pagar · <?= count($nEntradas) ?> entradas</small></div>
    <div class="stat is-green"><span class="stat-top">Marcar como pagas<?= icon('check') ?></span><strong><?= count($cmp['baixar']) + count(array_filter($cmp['conferir'], fn($i) => $i['aviso'] === '')) ?></strong><small><?= e(brl($soma($cmp['baixar']) + $soma(array_filter($cmp['conferir'], fn($i) => $i['aviso'] === '')))) ?> que estavam em aberto</small></div>
    <div class="stat is-blue"><span class="stat-top">Já no sistema<?= icon('list') ?></span><strong><?= count($cmp['iguais']) + count($cmp['pagos_no_sistema']) ?></strong><small>Ficam como estão</small></div>
    <div class="stat is-yellow"><span class="stat-top">Folha<?= icon('users') ?></span><strong><?= count($folhaNovos) ?></strong><small>pagamentos · <?= count($funcNovos) ?> funcionário(s) novo(s)</small></div>
  </div>

  <form method="POST" id="sync-form">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="aplicar">
    <input type="hidden" name="sha" value="<?= e($sync['sha']) ?>">

    <details class="card sync-sec">
      <summary><span class="dot" style="background:var(--green)"></span>Saídas verdes que ainda não estão no sistema · entram como pagas<span class="count"><?= count($nPagas) ?> · <?= e(brl($soma($nPagas))) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body"><?php syncTabela($nPagas, 'sel_novos', $valor, $data, '', 'g-pagas'); ?></div>
    </details>

    <details class="card sync-sec" open>
      <summary><span class="dot" style="background:var(--red)"></span>Contas a pagar novas · entram em aberto<span class="count"><?= count($nAbertas) ?> · <?= e(brl($soma($nAbertas))) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body"><?php syncTabela($nAbertas, 'sel_novos', $valor, $data, '', 'g-abertas'); ?></div>
    </details>

    <details class="card sync-sec" open>
      <summary><span class="dot" style="background:var(--blue)"></span>Entradas · entram em aberto para você conferir<span class="count"><?= count($nEntradas) ?> · <?= e(brl($soma($nEntradas))) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body"><?php syncTabela($nEntradas, 'sel_novos', $valor, $data, '', 'g-entradas'); ?></div>
    </details>

    <details class="card sync-sec" open>
      <summary><span class="dot" style="background:var(--orange)"></span>Contas em aberto no sistema que ficaram verdes · serão marcadas como pagas<span class="count"><?= count($cmp['baixar']) ?> · <?= e(brl($soma($cmp['baixar']))) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body"><?php syncTabela($cmp['baixar'], 'sel_baixar', $valor, $data, 'diferenca'); ?></div>
    </details>

    <?php if ($cmp['conferir']): ?>
    <details class="card sync-sec" open>
      <summary><span class="dot" style="background:var(--yellow)"></span>Em aberto no sistema, mas pagas na planilha (escritas de outro jeito) · confira e marque como pagas<span class="count"><?= count($cmp['conferir']) ?> · <?= e(brl($soma($cmp['conferir']))) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body"><p class="text-muted" style="margin-bottom:10px">Mesmo valor e mesmo fornecedor ou NF de uma saída verde, mas com parcela, vencimento ou nome diferentes. Marcadas = a linha verde não corresponde a nenhuma outra conta. Desmarcadas = podem ser lançamentos duplicados no sistema.</p><?php syncTabela($cmp['conferir'], 'sel_conferir', $valor, $data, 'planilha'); ?></div>
    </details>
    <?php endif ?>

    <details class="card sync-sec">
      <summary><span class="dot" style="background:var(--muted)"></span>Já lançadas no sistema · nada muda<span class="count"><?= count($cmp['iguais']) + count($cmp['pagos_no_sistema']) ?><?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body">
        <?php if ($cmp['pagos_no_sistema']): ?><p class="alert alert-info" data-toast-inline><?= count($cmp['pagos_no_sistema']) ?> conta(s) estão pagas no sistema mas sem verde na planilha. O sistema mantém como pagas.</p><?php endif ?>
        <?php syncTabela(array_merge($cmp['pagos_no_sistema'], $cmp['iguais']), null, $valor, $data, 'diferenca'); ?>
      </div>
    </details>

    <details class="card sync-sec">
      <summary><span class="dot" style="background:var(--yellow)"></span>Funcionários e folha (aba Custos Fixos)<span class="count"><?= count($folhaNovos) ?> pagamento(s)<?= icon('chevron', 'ico chev') ?></span></summary>
      <div class="sync-body">
        <?php if ($funcNovos): ?>
          <h3 class="card-title" style="margin-top:4px">Funcionários que serão cadastrados (<?= count($funcNovos) ?>)</h3>
          <div class="table-wrap"><table class="sync-table"><thead><tr><th>Nome</th><th>Função</th><th>PIX</th><th>Banco</th></tr></thead><tbody>
            <?php foreach ($funcNovos as $f): ?><tr><td><strong><?= e($f['nome']) ?></strong></td><td><?= e($f['funcao'] ?: '—') ?></td><td class="staff-pix"><?= e($f['pix'] ?: '—') ?></td><td class="td-sub"><?= e($f['banco'] ?: '—') ?></td></tr><?php endforeach ?>
          </tbody></table></div>
          <p class="text-muted" style="margin:8px 0 18px">O vínculo (CLT / empreiteiro) fica “a classificar”. Confira o titular do PIX antes do primeiro pagamento.</p>
        <?php endif ?>
        <?php if ($cmp['cadastro']): ?>
          <h3 class="card-title">Cadastros que serão completados (<?= count($cmp['cadastro']) ?>)</h3>
          <label class="sync-tools" style="justify-content:flex-start"><input type="checkbox" name="sel_cadastro" value="1" checked> Preencher apenas campos que estão vazios no sistema</label>
          <div class="table-wrap"><table class="sync-table"><thead><tr><th>Funcionário</th><th>O que será preenchido</th></tr></thead><tbody>
            <?php foreach ($cmp['cadastro'] as $c): ?><tr><td><strong><?= e($c['nome']) ?></strong></td><td class="td-sub"><?= e(implode(' · ', array_map(fn($k, $v) => ['funcao' => 'Função', 'pix_chave' => 'PIX', 'banco_info' => 'Banco'][$k] . ': ' . $v, array_keys($c['muda']), $c['muda']))) ?></td></tr><?php endforeach ?>
          </tbody></table></div>
        <?php endif ?>
        <?php if (!$folhaNovos): ?><p class="text-muted">Todos os pagamentos da aba Custos Fixos já estão na folha (<?= (int)$cmp['folha_iguais'] ?>).</p><?php endif ?>
        <?php foreach ($porPeriodo as $chave => $lista): [$dia, $rotulo] = explode('|', $chave, 2); $grupo = 'sel_folha'; ?>
          <h3 class="card-title" style="margin-top:18px"><?= e($rotulo . ' de ' . date('d/m/Y', strtotime($dia))) ?> · competência <?= e($lista[0]['periodo']['competencia']) ?><span class="text-muted" style="margin-left:auto"><?= e(brl(array_sum(array_map(fn($p) => (float)$p['valor'] + (float)$p['transporte'], $lista)))) ?></span></h3>
          <div class="table-wrap"><table class="sync-table"><thead><tr><th class="chk"></th><th>Linha</th><th>Funcionário</th><th class="num">Valor</th><th class="num">Transporte</th><th>Observação</th></tr></thead><tbody>
            <?php foreach ($lista as $pg): ?>
              <tr class="<?= $pg['aviso'] ? 'is-off' : '' ?>"><td class="chk"><input type="checkbox" name="sel_folha[]" value="<?= (int)$pg['linha'] ?>" data-check="sel_folha" <?= $pg['aviso'] ? '' : 'checked' ?>></td>
                <td class="mono text-muted"><?= (int)$pg['linha'] ?></td>
                <td><strong><?= e($pg['nome']) ?></strong><?= $pg['funcionario_novo'] ? ' <span class="badge b-novo">novo</span>' : '' ?></td>
                <td class="num mono"><?= e(brl($pg['valor'])) ?></td><td class="num mono"><?= (float)$pg['transporte'] ? e(brl($pg['transporte'])) : '—' ?></td>
                <td class="td-sub"><?php if ($pg['aviso']): ?><span class="warn-ico">!</span><span style="color:var(--yellow)"><?= e($pg['aviso']) ?></span> <?php endif ?><?= e($pg['obs']) ?></td></tr>
            <?php endforeach ?>
          </tbody></table></div>
        <?php endforeach ?>
      </div>
    </details>

    <?php if ($cmp['pendencias']): ?>
      <details class="card sync-sec">
        <summary><span class="dot" style="background:var(--red)"></span>Linhas que não puderam ser lidas · vão para “Conferir planilha”<span class="count"><?= count($cmp['pendencias']) ?><?= icon('chevron', 'ico chev') ?></span></summary>
        <div class="sync-body"><div class="table-wrap"><table class="sync-table"><thead><tr><th>Aba</th><th>Linha</th><th>Motivo</th><th>Conteúdo</th></tr></thead><tbody>
          <?php foreach ($cmp['pendencias'] as $p): ?><tr><td><?= e($p['aba']) ?></td><td class="mono"><?= (int)$p['linha'] ?></td><td><?= e($p['motivo']) ?></td><td class="td-sub"><?= e((string)($p['original'] ?? '')) ?></td></tr><?php endforeach ?>
        </tbody></table></div></div>
      </details>
    <?php endif ?>

    <div class="sync-foot">
      <p>Linhas com <span class="warn-ico">!</span> começam desmarcadas — confira antes de incluir. Nada é apagado, reaberto ou alterado de valor.</p>
      <div class="form-actions">
        <a class="btn btn-ghost" href="/admin/financeiro.php">Sair sem gravar</a>
        <button class="btn btn-primary" type="submit" data-confirm="Gravar as linhas selecionadas no financeiro?"><?= icon('check') ?>Aplicar no financeiro</button>
      </div>
    </div>
  </form>

<?php else: /* pronto */ ?>
  <div class="card" style="text-align:center;padding:40px 24px">
    <div style="display:inline-grid;place-items:center;width:58px;height:58px;border-radius:50%;background:var(--green-soft);color:var(--green);margin-bottom:14px"><?= icon('check') ?></div>
    <h2 style="font:800 24px Montserrat,Inter,sans-serif">Financeiro atualizado</h2>
    <p class="text-muted" style="margin-top:6px"><?= e($feito['arquivo']) ?></p>
  </div>
  <div class="sync-sum">
    <div class="stat is-orange"><span class="stat-top">Lançamentos criados</span><strong><?= (int)$feito['novos'] ?></strong><small><?= (int)$feito['pagos'] ?> já pagos · <?= (int)$feito['entradas'] ?> entradas</small></div>
    <div class="stat is-green"><span class="stat-top">Marcados como pagos</span><strong><?= (int)$feito['baixas'] ?></strong><small>contas que estavam em aberto</small></div>
    <div class="stat is-yellow"><span class="stat-top">Folha</span><strong><?= (int)$feito['folha'] ?></strong><small><?= (int)$feito['funcionarios'] ?> funcionário(s) novo(s) · <?= (int)$feito['cadastros'] ?> cadastro(s) completado(s)</small></div>
    <div class="stat is-blue"><span class="stat-top">Para conferir</span><strong><?= (int)$feito['pendencias'] ?></strong><small>linhas que não puderam ser lidas</small></div>
  </div>
  <div class="card">
    <h2 class="card-title">Próximos passos</h2>
    <div class="quick-grid">
      <a class="quick" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=ENTRADA&amp;status=pendente"><?= icon('in') ?>Conferir as entradas, uma a uma</a>
      <a class="quick" href="/admin/financeiro_fluxo.php?visao=contas&amp;tipo=SAIDA&amp;status=pendente"><?= icon('out') ?>Ver contas a pagar em aberto</a>
      <a class="quick" href="/admin/financeiro_funcionarios.php?vinculo=a_classificar"><?= icon('users') ?>Classificar funcionários novos</a>
      <a class="quick" href="/admin/financeiro_pendencias.php"><?= icon('alert') ?>Linhas a conferir</a>
    </div>
  </div>
<?php unset($_SESSION['fin_sync_feito']); endif ?>

<?php layout_end(); ?>
