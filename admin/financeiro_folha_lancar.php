<?php
/** Lançar os pagamentos do mês dos funcionários: cada valor vira uma conta a pagar no fluxo. */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/_financeiro_filtros.php';
require_once __DIR__ . '/_folha_lancamentos.php';

$db = db();
$error = '';
try {
    folhaLancamentosGarantir($db);
} catch (Throwable $e) {
    error_log('[Axion folha lançar] ' . $e->getMessage());
    $error = 'Não foi possível preparar o banco de dados para o lançamento. Rode o setup.php ou avise o suporte.';
}
$mes = folhaMes($_POST['mes'] ?? $_GET['mes'] ?? '');
$vencimento = is_string($_POST['vencimento'] ?? null) ? $_POST['vencimento'] : folhaDatasPrevistas($mes)['Fechamento'];
$valores = is_array($_POST['valor'] ?? null) ? $_POST['valor'] : [];
$observacoes = is_array($_POST['observacao'] ?? null) ? $_POST['observacao'] : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    csrfVerify();
    try {
        $itens = folhaLancamentoItens($valores, $observacoes);
        $criados = folhaLancarMes($db, $mes, $vencimento, $itens, financeiroHoje());
        redirect('/admin/financeiro_folha_lancar.php?' . http_build_query(['mes' => $mes, 'lancados' => count($criados)]));
    } catch (Throwable $e) {
        $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Não foi possível lançar. Nada foi gravado. Tente novamente.';
        if (!($e instanceof InvalidArgumentException)) error_log('[Axion folha lançar] ' . $e->getMessage());
    }
}

$pessoas = $error && !folhaLancamentosDisponivel($db) ? [] : folhaLancamentoPrevia($db, $mes);
$lancados = filter_var($_GET['lancados'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$contasUrl = '/admin/financeiro_fluxo.php?' . http_build_query([
    'visao' => 'contas', 'tipo' => 'SAIDA', 'status' => 'pendente', 'q' => 'Salário ' . folhaMesBr($mes),
]);
$meses = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$mesNome = $meses[(int)substr($mes, 5, 2)] . ' de ' . substr($mes, 0, 4);
$base = new DateTimeImmutable($mes . '-01');
$mesAnterior = $base->modify('-1 month')->format('Y-m');
$mesSeguinte = $base->modify('+1 month')->format('Y-m');
$iniciais = static function (string $nome): string {
    $partes = preg_split('/\s+/u', trim($nome)) ?: [''];
    $primeira = mb_substr($partes[0], 0, 1);
    $ultima = count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '';
    return mb_strtoupper($primeira . $ultima);
};

layout_start('Lançar pagamentos do mês', 'financeiro');
$finTab = 'funcionarios';
require __DIR__ . '/_financeiro_nav.php';
?>
<link rel="stylesheet" href="/css/folha-lancar.css?v=20261218">
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif ?>
<?php if ($lancados): ?>
  <div class="fl-sucesso" role="status">
    <span class="fl-sucesso-ico" aria-hidden="true"><?= icon('check') ?></span>
    <div><strong><?= $lancados === 1 ? '1 pagamento lançado' : $lancados . ' pagamentos lançados' ?></strong>
      <p>Já estão nas contas a pagar e no histórico de cada funcionário.</p></div>
    <a class="btn btn-secondary btn-sm" href="<?= e($contasUrl) ?>">Ver nas contas a pagar</a>
  </div>
<?php endif ?>

<section class="fl-hero">
  <div class="fl-hero-txt">
    <a class="fl-voltar" href="/admin/financeiro_funcionarios.php?mes=<?= e($mes) ?>"><?= icon('back') ?>Funcionários</a>
    <h1>Pagamentos do mês</h1>
    <p>Preencha o valor de quem vai receber. Quem ficar em branco não é lançado.</p>
  </div>
  <nav class="fl-mes" aria-label="Trocar mês">
    <a href="?mes=<?= e($mesAnterior) ?>" aria-label="Mês anterior">‹</a>
    <form method="GET"><label><span class="sr-only">Competência</span><input type="month" name="mes" value="<?= e($mes) ?>" required data-fl-mes></label></form>
    <a href="?mes=<?= e($mesSeguinte) ?>" aria-label="Próximo mês">›</a>
  </nav>
</section>

<form method="POST" class="fl-form" data-fl-form>
  <?= csrfField() ?>
  <input type="hidden" name="mes" value="<?= e($mes) ?>">

  <div class="fl-topo">
    <div class="fl-competencia"><?= icon('calendar') ?><span>Competência</span><strong><?= e($mesNome) ?></strong></div>
    <label class="fl-data"><span>Pagar em</span><input type="date" name="vencimento" value="<?= e($vencimento) ?>" required></label>
    <?php if ($pessoas): ?>
      <div class="fl-atalhos">
        <button type="button" class="btn btn-ghost btn-sm" data-fl-repetir-todos><?= icon('repeat') ?>Repetir último valor de todos</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fl-limpar>Limpar</button>
      </div>
    <?php endif ?>
  </div>

  <?php if (!$pessoas): ?>
    <div class="fl-vazio"><?= icon('users') ?><p>Nenhum funcionário ativo.</p>
      <a class="btn btn-primary" href="/admin/financeiro_funcionarios.php?novo=1#editar-cadastro">Cadastrar funcionário</a></div>
  <?php else: ?>
  <ul class="fl-lista">
    <?php foreach ($pessoas as $i => $f):
      $fid = (int)$f['id'];
      $ultimo = $f['ultimo'] ? folhaDecimal(folhaCentavos($f['ultimo']['valor']) + folhaCentavos($f['ultimo']['vale_transporte'])) : '';
      $valor = is_string($valores[$fid] ?? null) ? $valores[$fid] : '';
      $obs = is_string($observacoes[$fid] ?? null) ? $observacoes[$fid] : '';
    ?>
    <li class="fl-pessoa<?= $valor !== '' ? ' is-preenchido' : '' ?>" style="--i:<?= min($i, 20) ?>" data-fl-pessoa>
      <div class="fl-quem">
        <span class="fl-avatar" aria-hidden="true"><?= e($iniciais($f['nome'])) ?></span>
        <div>
          <a class="fl-nome" href="/admin/financeiro_funcionarios.php?id=<?= $fid ?>&amp;mes=<?= e($mes) ?>#historico"><?= e($f['nome']) ?></a>
          <div class="fl-meta">
            <?php if (($f['funcao'] ?? '') !== ''): ?><span><?= e($f['funcao']) ?></span><?php endif ?>
            <?php if ($f['pix_chave']): ?>
              <button type="button" class="fl-pix" data-fl-copiar="<?= e($f['pix_chave']) ?>" title="Copiar chave PIX">PIX · <?= e($f['pix_chave']) ?></button>
            <?php else: ?><span class="fl-sem-pix">Sem PIX</span><?php endif ?>
          </div>
          <?php if ((int)$f['no_mes']['qtd'] > 0): ?>
            <span class="fl-ja">Já lançado neste mês: <?= e(brl($f['no_mes']['total'])) ?></span>
          <?php endif ?>
        </div>
      </div>
      <div class="fl-ultimo">
        <?php if ($f['ultimo']): ?>
          <span>Último · <?= e(folhaMesBr($f['ultimo']['competencia'])) ?></span>
          <button type="button" class="fl-repetir" data-fl-repetir="<?= e($ultimo) ?>" title="Usar este valor"><?= e(brl((float)$ultimo)) ?> <?= icon('repeat') ?></button>
        <?php else: ?><span>Primeiro pagamento</span><?php endif ?>
      </div>
      <label class="fl-valor">
        <span class="sr-only">Valor deste mês para <?= e($f['nome']) ?></span>
        <span class="fl-rs" aria-hidden="true">R$</span>
        <input type="number" name="valor[<?= $fid ?>]" step="0.01" min="0" max="9999999999.99" inputmode="decimal" placeholder="0,00" value="<?= e($valor) ?>" data-fl-valor>
      </label>
      <label class="fl-obs">
        <span class="sr-only">Observação para <?= e($f['nome']) ?></span>
        <input type="text" name="observacao[<?= $fid ?>]" maxlength="255" placeholder="Observação (ex.: descontei R$ 200 do empréstimo)" value="<?= e($obs) ?>">
      </label>
    </li>
    <?php endforeach ?>
  </ul>

  <div class="fl-barra" data-fl-barra>
    <div class="fl-total">
      <span data-fl-qtd>Nenhum valor preenchido</span>
      <strong data-fl-soma>R$ 0,00</strong>
    </div>
    <button class="btn btn-primary fl-enviar" type="submit" data-fl-enviar><?= icon('check') ?>Lançar no fluxo</button>
  </div>
  <?php endif ?>
</form>
<script src="/js/folha-lancar.js?v=20261218" defer></script>
<?php layout_end(); ?>
