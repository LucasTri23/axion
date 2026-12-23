<?php
/**
 * Rastreabilidade de material de terceiros — notas de material que chegam dos clientes.
 * Lança a nota inteira de uma vez; cada nota aparece com uma cor diferente.
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_rastreabilidade.php';

$db = db();
rastSchema($db);
$userId = (int)($_SESSION['user_id'] ?? 0) ?: null;
$hoje = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$erro = '';
$formPost = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $acao = $_POST['acao'] ?? '';
    try {
        if ($acao === 'salvar') {
            $formPost = $_POST;
            [$nota, $itens] = rastNotaDoFormulario($_POST);
            $id = rastSalvarNota($db, (int)($_POST['id'] ?? 0), $nota, $itens, $userId);
            redirect(($_POST['depois'] ?? '') === 'outra'
                ? '/admin/rastreabilidade.php?nova=1&ok=salva'
                : '/admin/rastreabilidade.php?ok=salva&ver=' . $id . '#nota-' . $id);
        }
        if ($acao === 'excluir') {
            rastExcluirNota($db, (int)($_POST['id'] ?? 0));
            redirect('/admin/rastreabilidade.php?ok=excluida');
        }
        if ($acao === 'importar') {
            $arquivo = $_FILES['planilha'] ?? null;
            if (in_array($arquivo['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new InvalidArgumentException('A planilha passa do limite de envio do servidor (' . ini_get('upload_max_filesize') . '). Apague imagens/logos da planilha e salve de novo, ou aumente upload_max_filesize na hospedagem.');
            }
            if (!$arquivo || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
                throw new InvalidArgumentException('Escolha a planilha .xlsx para importar.');
            }
            if ($arquivo['size'] > 25 * 1024 * 1024) throw new InvalidArgumentException('Arquivo maior que 25 MB.');
            if (strtolower(pathinfo((string)$arquivo['name'], PATHINFO_EXTENSION)) !== 'xlsx') throw new InvalidArgumentException('Envie o arquivo no formato .xlsx (Excel).');
            $lido = rastLerPlanilha($arquivo['tmp_name']);
            $r = rastImportar($db, $lido, $userId);
            $_SESSION['rast_avisos'] = array_slice($lido['avisos'], 0, 50);
            redirect('/admin/rastreabilidade.php?ok=importada&n=' . $r['notas'] . '&i=' . $r['itens'] . '&pul=' . $r['pulados']);
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        error_log('[Axion rastreabilidade] ' . $e->getMessage());
        $erro = 'Não foi possível gravar agora. Tente de novo; se continuar, avise o suporte.';
    }
}

$filtros = rastFiltros($_GET);
[$where, $args] = rastWhere($filtros);

/* ── Exportar Excel colorido ── */
if (isset($_GET['exportar'])) {
    $s = $db->prepare("SELECT n.* FROM rastreabilidade_notas n $where ORDER BY n.data_entrada IS NULL, n.data_entrada, n.id");
    $s->execute($args);
    $notas = $s->fetchAll(PDO::FETCH_ASSOC);
    rastExcel('rastreabilidade-' . $hoje, $notas, rastItensDasNotas($db, $notas));
}

/* ── Formulário (nova nota / editar) ── */
$editando = isset($_GET['nova']) || isset($_GET['nota']) || $formPost !== null;
$form = null;
if ($editando) {
    $ultima = $db->query('SELECT responsavel, aplicacao FROM rastreabilidade_notas ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $form = [
        'id' => 0,
        'nota' => ['data_entrada' => $hoje, 'fornecedor' => '', 'cnpj' => '', 'nota_fiscal' => '', 'os' => '', 'romaneio' => '',
                   'responsavel' => (string)($ultima['responsavel'] ?? ''), 'aplicacao' => ($ultima['aplicacao'] ?? '') ?: 'INDUSTRIALIZAÇÃO'],
        'itens' => [],
    ];
    if ($formPost !== null) {
        // Volta com o que foi digitado quando algo deu errado.
        $form['id'] = (int)($formPost['id'] ?? 0);
        $form['nota']['data_entrada'] = is_string($formPost['data_entrada'] ?? null) ? $formPost['data_entrada'] : '';
        foreach (RAST_CAMPOS_NOTA as $campo) $form['nota'][$campo] = is_string($formPost[$campo] ?? null) ? $formPost[$campo] : '';
        $colunas = ['id' => 'item_id', 'codigo' => 'item_codigo', 'quantidade' => 'item_quantidade'];
        foreach (RAST_CAMPOS_ITEM as $campo) $colunas[$campo] = 'item_' . $campo;
        foreach (array_keys(is_array($formPost['item_descricao'] ?? null) ? $formPost['item_descricao'] : []) as $i) {
            $item = [];
            foreach ($colunas as $campo => $nome) $item[$campo] = is_scalar($formPost[$nome][$i] ?? null) ? (string)$formPost[$nome][$i] : '';
            $form['itens'][] = $item;
        }
    } elseif (isset($_GET['nota'])) {
        $s = $db->prepare('SELECT * FROM rastreabilidade_notas WHERE id = ?');
        $s->execute([(int)$_GET['nota']]);
        $nota = $s->fetch(PDO::FETCH_ASSOC);
        if (!$nota) redirect('/admin/rastreabilidade.php?ok=sumiu');
        $form['id'] = (int)$nota['id'];
        foreach ($form['nota'] as $campo => $_) $form['nota'][$campo] = (string)($nota[$campo] ?? '');
        $s = $db->prepare('SELECT * FROM rastreabilidade_itens WHERE nota_id = ? ORDER BY ordem, id');
        $s->execute([$form['id']]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $i) {
            $i['quantidade'] = rastNumeroTela($i['quantidade']);
            $form['itens'][] = $i;
        }
    }
    while (count($form['itens']) < ($form['id'] ? 1 : 5)) $form['itens'][] = [];

    $fornecedores = $db->query('SELECT fornecedor, cnpj, MAX(id) AS ult FROM rastreabilidade_notas WHERE fornecedor <> \'\' GROUP BY fornecedor, cnpj ORDER BY (cnpj = \'\') , ult DESC')->fetchAll(PDO::FETCH_ASSOC);
    $sugestoes = fn(string $sql, array $padrao) => array_values(array_unique(array_merge($padrao, array_filter(array_map('strval', $db->query($sql)->fetchAll(PDO::FETCH_COLUMN))))));
    $responsaveis = $sugestoes("SELECT DISTINCT TRIM(responsavel) FROM rastreabilidade_notas WHERE responsavel <> ''", []);
    $aplicacoes = $sugestoes("SELECT DISTINCT TRIM(aplicacao) FROM rastreabilidade_notas WHERE aplicacao <> ''", ['INDUSTRIALIZAÇÃO', 'FABRICAÇÃO', 'LOCAÇÃO']);
    $unidades = $sugestoes("SELECT DISTINCT TRIM(unidade) FROM rastreabilidade_itens WHERE unidade <> ''", ['KG', 'PC', 'UNID.', 'GL', 'L', 'MT', 'M²', 'CILINDRO', 'TAMBOR']);
}

/* ── Lista ── */
$porPagina = 25;
$pagina = max(1, (int)($_GET['p'] ?? 1));
$visao = ($_GET['visao'] ?? '') === 'planilha' ? 'planilha' : 'notas';
if (!$editando) {
    $s = $db->prepare("SELECT COUNT(*) FROM rastreabilidade_notas n $where");
    $s->execute($args);
    $totalNotas = (int)$s->fetchColumn();
    $s = $db->prepare("SELECT COUNT(*) AS itens,
            SUM(CASE WHEN UPPER(TRIM(i.unidade)) = 'KG' THEN i.quantidade ELSE 0 END) AS kg
        FROM rastreabilidade_itens i JOIN rastreabilidade_notas n ON n.id = i.nota_id $where");
    $s->execute($args);
    $resumo = $s->fetch(PDO::FETCH_ASSOC) ?: ['itens' => 0, 'kg' => 0];
    $mesInicio = substr($hoje, 0, 8) . '01';
    $s = $db->prepare('SELECT COUNT(*) FROM rastreabilidade_notas WHERE data_entrada >= ?');
    $s->execute([$mesInicio]);
    $notasMes = (int)$s->fetchColumn();

    $paginas = max(1, (int)ceil($totalNotas / $porPagina));
    $pagina = min($pagina, $paginas);
    $s = $db->prepare("SELECT n.* FROM rastreabilidade_notas n $where ORDER BY n.data_entrada IS NULL, n.data_entrada DESC, n.id DESC LIMIT " . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina));
    $s->execute($args);
    $notas = $s->fetchAll(PDO::FETCH_ASSOC);
    $itensPorNota = rastItensDasNotas($db, $notas);
    $listaFornecedores = $db->query("SELECT DISTINCT fornecedor FROM rastreabilidade_notas WHERE fornecedor <> '' ORDER BY fornecedor")->fetchAll(PDO::FETCH_COLUMN);
}

$meses = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$link = function (array $mudar) use ($filtros, $visao): string {
    $q = array_filter(array_merge($filtros, ['visao' => $visao === 'planilha' ? 'planilha' : ''], $mudar), fn($v) => $v !== '' && $v !== null);
    return '/admin/rastreabilidade.php' . ($q ? '?' . http_build_query($q) : '');
};
$filtrando = (bool)array_filter($filtros);
$ok = $_GET['ok'] ?? '';
$avisos = $_SESSION['rast_avisos'] ?? [];
unset($_SESSION['rast_avisos']);

layout_start('Produção — Rastreabilidade de material', 'rastreabilidade');
?>
<div class="rs-page">
<?php if ($erro !== ''): ?>
  <div class="alert alert-error rs-pop"><?= icon('alert') ?><span><?= e($erro) ?></span></div>
<?php endif ?>
<?php if ($ok === 'salva'): ?>
  <div class="alert alert-success rs-pop"><?= icon('check') ?><span>Nota salva. Os materiais novos já ganharam o código AX.</span></div>
<?php elseif ($ok === 'excluida'): ?>
  <div class="alert alert-success rs-pop"><?= icon('check') ?><span>Nota excluída.</span></div>
<?php elseif ($ok === 'sumiu'): ?>
  <div class="alert alert-warn rs-pop"><?= icon('alert') ?><span>Essa nota não existe mais.</span></div>
<?php elseif ($ok === 'importada'): ?>
  <div class="alert alert-success rs-pop"><?= icon('check') ?><span>Planilha importada: <?= (int)($_GET['n'] ?? 0) ?> notas e <?= (int)($_GET['i'] ?? 0) ?> materiais novos<?= (int)($_GET['pul'] ?? 0) ? ' · ' . (int)$_GET['pul'] . ' já existiam e foram pulados' : '' ?>.</span></div>
<?php endif ?>
<?php if ($avisos): ?>
  <details class="alert alert-warn rs-pop"><summary><?= count($avisos) ?> linha(s) da planilha precisaram de ajuste — ver</summary>
    <ul class="rs-avisos"><?php foreach ($avisos as $a): ?><li><?= e($a) ?></li><?php endforeach ?></ul>
  </details>
<?php endif ?>

<?php if ($editando): ?>
  <!-- ══ Lançar / editar nota ══ -->
  <div class="page-head rs-in">
    <div>
      <span class="eyebrow">Entrada de material de terceiro</span>
      <h2><?= $form['id'] ? 'Editar nota' : 'Lançar nota' ?></h2>
      <p>Preencha os dados da nota uma vez e liste os materiais embaixo. O código <strong>AX</strong> de cada material é gerado sozinho ao salvar.</p>
    </div>
    <div class="page-actions"><a class="btn btn-ghost" href="/admin/rastreabilidade.php"><?= icon('back') ?>Voltar para a lista</a></div>
  </div>

  <form method="POST" class="rs-form" id="rs-form" autocomplete="off">
    <?= csrfField() ?>
    <input type="hidden" name="acao" value="salvar">
    <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

    <section class="card rs-in" style="--i:1">
      <h3 class="card-title"><?= icon('receipt') ?>Dados da nota</h3>
      <div class="rs-grid-nota">
        <div class="fg"><label for="rs-data">Data de entrada *</label><input id="rs-data" type="date" name="data_entrada" required value="<?= e($form['nota']['data_entrada']) ?>"></div>
        <div class="fg rs-span2"><label for="rs-forn">Fornecedor (quem mandou) *</label><input id="rs-forn" name="fornecedor" required list="rs-fornecedores" maxlength="150" value="<?= e($form['nota']['fornecedor']) ?>" placeholder="Ex.: TCM, IMIC…" data-rs-fornecedor></div>
        <div class="fg"><label for="rs-cnpj">CNPJ/CPF</label><input id="rs-cnpj" name="cnpj" maxlength="30" value="<?= e($form['nota']['cnpj']) ?>" placeholder="00.000.000/0000-00" data-rs-cnpj></div>
        <div class="fg"><label for="rs-nf">Nota fiscal</label><input id="rs-nf" name="nota_fiscal" maxlength="50" inputmode="numeric" value="<?= e($form['nota']['nota_fiscal']) ?>" placeholder="Nº da NF"></div>
        <div class="fg"><label for="rs-os">OS</label><input id="rs-os" name="os" maxlength="50" value="<?= e($form['nota']['os']) ?>" placeholder="Ex.: OS 2601" data-rs-padrao="os"></div>
        <div class="fg"><label for="rs-rom">Romaneio / pedido</label><input id="rs-rom" name="romaneio" maxlength="80" value="<?= e($form['nota']['romaneio']) ?>" placeholder="Ex.: ROM. 589/26" data-rs-padrao="romaneio"></div>
        <div class="fg"><label for="rs-resp">Responsável pelo recebimento</label><input id="rs-resp" name="responsavel" list="rs-responsaveis" maxlength="80" value="<?= e($form['nota']['responsavel']) ?>"></div>
        <div class="fg"><label for="rs-apl">Aplicação</label><input id="rs-apl" name="aplicacao" list="rs-aplicacoes" maxlength="80" value="<?= e($form['nota']['aplicacao']) ?>"></div>
        <div class="fg rs-span2"><label for="rs-obs-nota">Observações da nota</label><input id="rs-obs-nota" name="obs_nota" maxlength="255" value="<?= e($form['nota']['obs_nota'] ?? '') ?>"></div>
      </div>
    </section>

    <section class="card rs-in" style="--i:2">
      <div class="card-head">
        <h3 class="card-title"><?= icon('list') ?>Materiais da nota <span class="badge b-neutro" data-rs-contagem>0</span></h3>
        <span class="text-muted">Dica: copie as linhas do Excel e cole no campo <b>Descrição</b>, que ele preenche tudo.</span>
      </div>
      <div class="table-wrap rs-itens-wrap">
        <table class="rs-itens-form">
          <thead><tr>
            <th class="rs-col-n">#</th><th>Código</th><th class="rs-col-desc">Descrição do material *</th><th>Qtd. receb.</th><th>Quantidade</th><th>Un.</th>
            <th>Certificado</th><th>Lote</th><th>Corrida</th><th>OS</th><th>Romaneio</th><th>Observações</th><th></th>
          </tr></thead>
          <tbody data-rs-linhas>
          <?php foreach ($form['itens'] as $item): ?>
            <tr class="rs-linha">
              <td class="rs-col-n" data-rs-num></td>
              <td><input type="hidden" name="item_id[]" value="<?= (int)($item['id'] ?? 0) ?>"><input type="hidden" name="item_codigo[]" value="<?= e((string)($item['codigo'] ?? '')) ?>"><span class="rs-codigo<?= ($item['codigo'] ?? '') === '' ? ' is-novo' : '' ?>"><?= ($item['codigo'] ?? '') !== '' ? e($item['codigo']) : 'novo' ?></span></td>
              <td><input name="item_descricao[]" maxlength="255" value="<?= e((string)($item['descricao'] ?? '')) ?>" placeholder="Ex.: CHAPA 3/8'' X 2500 X 6000" data-rs-col="0"></td>
              <td><input name="item_qtd_recebida[]" maxlength="30" class="rs-num" inputmode="decimal" value="<?= e((string)($item['qtd_recebida'] ?? '')) ?>" data-rs-col="1"></td>
              <td><input name="item_quantidade[]" maxlength="20" class="rs-num" inputmode="decimal" value="<?= e((string)($item['quantidade'] ?? '')) ?>" placeholder="0,000" data-rs-col="2"></td>
              <td><input name="item_unidade[]" maxlength="20" class="rs-un" list="rs-unidades" value="<?= e((string)($item['unidade'] ?? 'KG')) ?>" data-rs-col="3"></td>
              <td><input name="item_certificado[]" maxlength="100" value="<?= e((string)($item['certificado'] ?? '')) ?>" placeholder="N/A" data-rs-col="4"></td>
              <td><input name="item_lote[]" maxlength="100" value="<?= e((string)($item['lote'] ?? '')) ?>" placeholder="N/A" data-rs-col="5"></td>
              <td><input name="item_corrida[]" maxlength="100" value="<?= e((string)($item['corrida'] ?? '')) ?>" placeholder="N/A" data-rs-col="6"></td>
              <td><input name="item_os[]" maxlength="50" value="<?= e((string)($item['os'] ?? '')) ?>" placeholder="<?= e($form['nota']['os'] ?: 'da nota') ?>" data-rs-col="7" data-rs-herda="os"></td>
              <td><input name="item_romaneio[]" maxlength="80" value="<?= e((string)($item['romaneio'] ?? '')) ?>" placeholder="<?= e($form['nota']['romaneio'] ?: 'da nota') ?>" data-rs-col="8" data-rs-herda="romaneio"></td>
              <td><input name="item_observacoes[]" maxlength="255" value="<?= e((string)($item['observacoes'] ?? '')) ?>" data-rs-col="9"></td>
              <td><button type="button" class="rs-remover" title="Tirar esta linha" aria-label="Tirar esta linha" data-rs-remover>×</button></td>
            </tr>
          <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <div class="rs-add-bar">
        <button type="button" class="btn btn-secondary btn-sm" data-rs-add="1"><?= icon('plus') ?>Adicionar material</button>
        <button type="button" class="btn btn-ghost btn-sm" data-rs-add="5">+5 linhas</button>
        <span class="text-muted">OS e romaneio em branco = os mesmos da nota.</span>
      </div>
    </section>

    <div class="rs-salvar rs-in" style="--i:3">
      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?>Salvar nota</button>
        <?php if (!$form['id']): ?><button type="submit" class="btn btn-secondary" name="depois" value="outra">Salvar e lançar outra</button><?php endif ?>
        <a class="btn btn-ghost" href="/admin/rastreabilidade.php">Cancelar</a>
      </div>
    </div>
  </form>

  <?php if ($form['id']): ?>
    <form method="POST" class="rs-excluir" data-confirm="Excluir esta nota e todos os materiais dela? Não dá para desfazer.">
      <?= csrfField() ?>
      <input type="hidden" name="acao" value="excluir">
      <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
      <button type="submit" class="btn btn-danger btn-sm">Excluir nota</button>
    </form>
  <?php endif ?>

  <datalist id="rs-fornecedores"><?php $vistos = []; foreach ($fornecedores as $f): if (isset($vistos[$f['fornecedor']])) continue; $vistos[$f['fornecedor']] = 1; ?><option value="<?= e($f['fornecedor']) ?>" data-cnpj="<?= e($f['cnpj']) ?>"></option><?php endforeach ?></datalist>
  <datalist id="rs-responsaveis"><?php foreach ($responsaveis as $v): ?><option value="<?= e($v) ?>"></option><?php endforeach ?></datalist>
  <datalist id="rs-aplicacoes"><?php foreach ($aplicacoes as $v): ?><option value="<?= e($v) ?>"></option><?php endforeach ?></datalist>
  <datalist id="rs-unidades"><?php foreach ($unidades as $v): ?><option value="<?= e($v) ?>"></option><?php endforeach ?></datalist>

<?php else: ?>
  <!-- ══ Lista ══ -->
  <div class="page-head rs-in">
    <div>
      <span class="eyebrow">Material de terceiro</span>
      <h2>Rastreabilidade de material</h2>
      <p>Tudo o que chega dos clientes, nota por nota. Cada nota tem uma cor diferente para não misturar, igual à planilha do Robert.</p>
    </div>
    <div class="page-actions">
      <a class="btn btn-ghost" href="<?= e($link(['exportar' => '1'])) ?>"><?= icon('sheet') ?>Baixar Excel</a>
      <a class="btn btn-primary" href="/admin/rastreabilidade.php?nova=1"><?= icon('plus') ?>Lançar nota</a>
    </div>
  </div>

  <div class="kpi-grid">
    <div class="kpi rs-in" style="--i:1"><div class="kpi-label">Notas<?= $filtrando ? ' (filtro)' : '' ?></div><div class="kpi-val o"><?= number_format($totalNotas, 0, ',', '.') ?></div><span class="kpi-sub"><?= $notasMes ?> neste mês</span></div>
    <div class="kpi rs-in" style="--i:2"><div class="kpi-label">Materiais</div><div class="kpi-val s"><?= number_format((int)$resumo['itens'], 0, ',', '.') ?></div><span class="kpi-sub">itens com código AX</span></div>
    <div class="kpi rs-in" style="--i:3"><div class="kpi-label">Peso recebido</div><div class="kpi-val g"><?= rastNumeroTela(round((float)$resumo['kg'])) ?: '0' ?> <small>kg</small></div><span class="kpi-sub">só itens em KG</span></div>
    <div class="kpi rs-in" style="--i:4"><div class="kpi-label">Próximo código</div><div class="kpi-val y"><?= e(rastCodigo(rastProximoCodigo($db))) ?></div><span class="kpi-sub">sai sozinho ao salvar</span></div>
  </div>

  <form class="card rs-filtros rs-in" style="--i:5" method="GET">
    <?php if ($visao === 'planilha'): ?><input type="hidden" name="visao" value="planilha"><?php endif ?>
    <div class="fg rs-busca"><label for="rs-q">Buscar</label><input id="rs-q" name="q" value="<?= e($filtros['q']) ?>" placeholder="Material, código AX, NF, lote, corrida…"></div>
    <div class="fg"><label for="rs-f">Fornecedor</label>
      <select id="rs-f" name="fornecedor"><option value="">Todos</option><?php foreach ($listaFornecedores as $f): ?><option <?= $filtros['fornecedor'] === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach ?></select></div>
    <div class="fg"><label for="rs-fos">OS</label><input id="rs-fos" name="os" value="<?= e($filtros['os']) ?>" placeholder="2601"></div>
    <div class="fg"><label for="rs-de">De</label><input id="rs-de" type="date" name="de" value="<?= e($filtros['de']) ?>"></div>
    <div class="fg"><label for="rs-ate">Até</label><input id="rs-ate" type="date" name="ate" value="<?= e($filtros['ate']) ?>"></div>
    <div class="rs-filtro-acoes">
      <button class="btn btn-secondary" type="submit">Filtrar</button>
      <?php if ($filtrando): ?><a class="btn btn-ghost" href="<?= e($visao === 'planilha' ? '/admin/rastreabilidade.php?visao=planilha' : '/admin/rastreabilidade.php') ?>">Limpar</a><?php endif ?>
    </div>
  </form>

  <div class="rs-barra rs-in" style="--i:6">
    <div class="filter-pills">
      <a class="fpill<?= $visao === 'notas' ? ' active' : '' ?>" href="<?= e($link(['visao' => ''])) ?>">Por nota</a>
      <a class="fpill<?= $visao === 'planilha' ? ' active' : '' ?>" href="<?= e($link(['visao' => 'planilha'])) ?>">Como planilha</a>
    </div>
    <details class="rs-importar" data-modal data-modal-title="Importar planilha antiga">
      <summary class="btn btn-ghost btn-sm"><?= icon('upload') ?>Importar planilha antiga</summary>
      <form method="POST" enctype="multipart/form-data" class="rs-importar-box">
        <?= csrfField() ?>
        <input type="hidden" name="acao" value="importar">
        <p>Envie a <b>Controle_Rastreabilidade_Material_Terceiro.xlsx</b>. Materiais que já estão aqui (mesmo código e descrição) são pulados, então pode mandar de novo sem duplicar.</p>
        <label class="drop"><input type="file" name="planilha" accept=".xlsx" required><span data-file-name>Escolher arquivo .xlsx</span></label>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('upload') ?>Importar</button>
      </form>
    </details>
  </div>

  <?php if (!$notas): ?>
    <div class="card empty rs-in" style="--i:7">
      <div class="empty-icon">📦</div>
      <?php if ($filtrando): ?>
        <p>Nenhuma nota com esse filtro.</p>
      <?php else: ?>
        <p><b>Nenhuma nota lançada ainda.</b><br>Lance a primeira ou importe a planilha antiga do Robert.</p>
        <p style="margin-top:14px"><a class="btn btn-primary" href="/admin/rastreabilidade.php?nova=1"><?= icon('plus') ?>Lançar nota</a></p>
      <?php endif ?>
    </div>
  <?php elseif ($visao === 'planilha'): ?>
    <div class="card rs-planilha rs-in" style="--i:7">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Data</th><th>Fornecedor</th><th>CNPJ/CPF</th><th>NF</th><th>Descrição do material</th><th>Código</th><th class="num">Qtd. rec.</th><th class="num">Quantidade</th><th>Un.</th><th>OS</th><th>Romaneio</th><th>Responsável</th><th>Aplicação</th><th>Certificado</th><th>Lote</th><th>Corrida</th><th>Obs.</th></tr></thead>
          <tbody>
          <?php foreach ($notas as $pos => $n): $cor = RAST_CORES[$pos % count(RAST_CORES)]; foreach ($itensPorNota[(int)$n['id']] ?? [] as $k => $i): ?>
            <tr class="rs-tinta<?= $k === 0 ? ' rs-primeira' : '' ?>" style="--rs-cor:#<?= $cor ?>" data-href="/admin/rastreabilidade.php?nota=<?= (int)$n['id'] ?>">
              <td class="mono"><?= $n['data_entrada'] ? e(date('d/m/Y', strtotime($n['data_entrada']))) : '—' ?></td>
              <td><?= e($n['fornecedor']) ?></td><td class="mono"><?= e($n['cnpj']) ?></td><td class="mono"><?= e($n['nota_fiscal']) ?></td>
              <td class="td-name"><?= e($i['descricao']) ?></td><td class="mono rs-ax"><?= e($i['codigo']) ?></td>
              <td class="num"><?= e($i['qtd_recebida']) ?></td><td class="num"><?= rastNumeroTela($i['quantidade']) ?></td><td><?= e($i['unidade']) ?></td>
              <td><?= e($i['os_efetiva']) ?></td><td><?= e($i['romaneio_efetivo']) ?></td><td><?= e($n['responsavel']) ?></td><td><?= e($n['aplicacao']) ?></td>
              <td><?= e($i['certificado']) ?></td><td><?= e($i['lote']) ?></td><td><?= e($i['corrida']) ?></td><td><?= e($i['observacoes']) ?></td>
            </tr>
          <?php endforeach; endforeach ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php else: ?>
    <div class="rs-notas">
    <?php foreach ($notas as $pos => $n):
        $itens = $itensPorNota[(int)$n['id']] ?? [];
        $kg = 0.0; foreach ($itens as $i) if (strtoupper(trim($i['unidade'])) === 'KG') $kg += (float)$i['quantidade'];
        $data = $n['data_entrada'] ? strtotime($n['data_entrada']) : null; ?>
      <article class="rs-nota rs-in<?= (int)($_GET['ver'] ?? 0) === (int)$n['id'] ? ' is-nova' : '' ?>" id="nota-<?= (int)$n['id'] ?>" style="--rs-cor:#<?= RAST_CORES[$pos % count(RAST_CORES)] ?>;--i:<?= min($pos, 12) + 7 ?>">
        <header class="rs-nota-head">
          <div class="rs-data"><?php if ($data): ?><b><?= date('d', $data) ?></b><span><?= $meses[(int)date('n', $data)] ?> <?= date('Y', $data) ?></span><?php else: ?><b>—</b><span>sem data</span><?php endif ?></div>
          <div class="rs-nota-info">
            <strong><?= e($n['fornecedor'] ?: 'Sem fornecedor') ?></strong>
            <span>
              <?php if ($n['nota_fiscal'] !== ''): ?><b>NF <?= e($n['nota_fiscal']) ?></b><?php else: ?><b class="rs-sem-nf">sem NF</b><?php endif ?>
              <?php if ($n['cnpj'] !== ''): ?> · <?= e($n['cnpj']) ?><?php endif ?>
              <?php if ($n['os'] !== ''): ?> · <?= e($n['os']) ?><?php endif ?>
              <?php if ($n['romaneio'] !== ''): ?> · <?= e($n['romaneio']) ?><?php endif ?>
            </span>
            <?php if ($n['aplicacao'] !== ''): ?><span class="rs-detalhe"><b>Aplicação:</b> <?= e($n['aplicacao']) ?></span><?php endif ?>
            <?php if ($n['obs_nota'] !== ''): ?><span class="rs-detalhe"><b>Obs.:</b> <?= e($n['obs_nota']) ?></span><?php endif ?>
          </div>
          <div class="rs-nota-meta">
            <span><b><?= count($itens) ?></b> <?= count($itens) === 1 ? 'material' : 'materiais' ?></span>
            <?php if ($kg > 0): ?><span><b><?= rastNumeroTela(round($kg, 1)) ?></b> kg</span><?php endif ?>
            <?php if ($n['responsavel'] !== ''): ?><span class="rs-resp">recebido por <?= e(mb_convert_case(mb_strtolower($n['responsavel']), MB_CASE_TITLE)) ?></span><?php endif ?>
          </div>
          <a class="btn btn-ghost btn-sm" href="/admin/rastreabilidade.php?nota=<?= (int)$n['id'] ?>">Editar</a>
        </header>
        <div class="table-wrap">
          <table class="rs-tab">
            <thead><tr><th>Código</th><th>Descrição do material</th><th class="num">Qtd. rec.</th><th class="num">Quantidade</th><th>Un.</th><th>OS</th><th>Romaneio</th><th>Certificado</th><th>Lote</th><th>Corrida</th><th>Obs.</th></tr></thead>
            <tbody>
            <?php foreach ($itens as $i): ?>
              <tr>
                <td class="mono rs-ax"><?= e($i['codigo']) ?></td>
                <td class="td-name"><?= e($i['descricao']) ?></td>
                <td class="num"><?= e($i['qtd_recebida']) ?></td>
                <td class="num"><?= rastNumeroTela($i['quantidade']) ?></td>
                <td><?= e($i['unidade']) ?></td>
                <td<?= $i['os'] !== '' ? ' class="rs-dif" title="Diferente da nota"' : '' ?>><?= e($i['os_efetiva']) ?></td>
                <td<?= $i['romaneio'] !== '' ? ' class="rs-dif" title="Diferente da nota"' : '' ?>><?= e($i['romaneio_efetivo']) ?></td>
                <td><?= e($i['certificado']) ?></td><td><?= e($i['lote']) ?></td><td><?= e($i['corrida']) ?></td>
                <td class="rs-obs"><?= e($i['observacoes']) ?></td>
              </tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </article>
    <?php endforeach ?>
    </div>
  <?php endif ?>

  <?php if ($notas && $paginas > 1): ?>
    <nav class="rs-paginas" aria-label="Páginas">
      <?php if ($pagina > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($link(['p' => $pagina - 1])) ?>">← Anteriores</a><?php endif ?>
      <span class="text-muted">Página <?= $pagina ?> de <?= $paginas ?> · <?= $totalNotas ?> notas</span>
      <?php if ($pagina < $paginas): ?><a class="btn btn-ghost btn-sm" href="<?= e($link(['p' => $pagina + 1])) ?>">Mais antigas →</a><?php endif ?>
    </nav>
  <?php endif ?>
<?php endif ?>
</div>
<script src="/js/admin-rastreabilidade.js?v=20261214" defer></script>
<?php layout_end();
