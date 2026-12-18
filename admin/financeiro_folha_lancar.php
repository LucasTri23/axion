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

layout_start('Lançar pagamentos do mês', 'financeiro');
$finTab = 'funcionarios';
require __DIR__ . '/_financeiro_nav.php';
?>
<link rel="stylesheet" href="/css/funcionarios.css?v=20261022">
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif ?>
<?php if ($lancados): ?>
  <div class="alert alert-success" role="status">
    <?= $lancados === 1 ? '1 pagamento lançado' : $lancados . ' pagamentos lançados' ?> no fluxo como contas a pagar.
    <a class="btn btn-secondary btn-sm" href="<?= e($contasUrl) ?>">Ver nas contas a pagar</a>
  </div>
<?php endif ?>

<div class="card staff-heading">
  <div>
    <h2>Lançar pagamentos do mês</h2>
    <p class="text-muted">Preencha o valor de quem vai receber neste mês e deixe em branco quem não vai.
      Cada valor vira uma conta a pagar no fluxo e fica no histórico do funcionário.
      Ao marcar a conta como paga no fluxo, a folha é atualizada também.</p>
  </div>
  <form method="GET" class="staff-month">
    <label>Competência<input type="month" name="mes" value="<?= e($mes) ?>" required></label>
    <button class="btn btn-secondary">Trocar mês</button>
  </form>
</div>
<a class="btn btn-ghost btn-sm" href="/admin/financeiro_funcionarios.php?mes=<?= e($mes) ?>">← Funcionários</a>

<form method="POST" class="card" style="margin-top:16px">
  <?= csrfField() ?>
  <input type="hidden" name="mes" value="<?= e($mes) ?>">
  <div class="frow staff-form">
    <div class="fg"><label for="folha-venc">Data de pagamento (vencimento no fluxo)</label>
      <input id="folha-venc" type="date" name="vencimento" value="<?= e($vencimento) ?>" required></div>
  </div>
  <?php if (!$pessoas): ?>
    <p>Nenhum funcionário ativo. <a href="/admin/financeiro_funcionarios.php?novo=1#editar-cadastro">Cadastre um funcionário</a>.</p>
  <?php else: ?>
  <div class="staff-scroll">
    <table>
      <thead><tr><th>Funcionário</th><th>Chave PIX</th><th>Último valor</th><th>Valor deste mês (R$)</th><th>Observação</th></tr></thead>
      <tbody>
      <?php foreach ($pessoas as $f): $fid = (int)$f['id']; ?>
        <tr>
          <td><a href="/admin/financeiro_funcionarios.php?id=<?= $fid ?>&amp;mes=<?= e($mes) ?>#historico"><strong><?= e($f['nome']) ?></strong></a>
            <?php if (($f['funcao'] ?? '') !== ''): ?><div class="td-sub"><?= e($f['funcao']) ?></div><?php endif ?>
            <?php if ((int)$f['no_mes']['qtd'] > 0): ?>
              <div class="td-sub"><strong>Já lançado neste mês: <?= e(brl($f['no_mes']['total'])) ?></strong></div>
            <?php endif ?>
          </td>
          <td class="staff-pix"><?= e($f['pix_chave'] ?: 'Não informado') ?></td>
          <td class="mono"><?php if ($f['ultimo']): ?><?= e(brl((float)$f['ultimo']['valor'] + (float)$f['ultimo']['vale_transporte'])) ?><div class="td-sub"><?= e(folhaMesBr($f['ultimo']['competencia'])) ?></div><?php else: ?>—<?php endif ?></td>
          <td><input type="number" name="valor[<?= $fid ?>]" step="0.01" min="0" max="9999999999.99" inputmode="decimal"
                value="<?= e(is_string($valores[$fid] ?? null) ? $valores[$fid] : '') ?>" aria-label="<?= e('Valor deste mês para ' . $f['nome']) ?>" style="width:9em"></td>
          <td><input type="text" name="observacao[<?= $fid ?>]" maxlength="255" placeholder="Ex.: descontei R$ 200 do empréstimo"
                value="<?= e(is_string($observacoes[$fid] ?? null) ? $observacoes[$fid] : '') ?>" aria-label="<?= e('Observação para ' . $f['nome']) ?>" style="min-width:16em"></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="staff-actions" style="margin-top:16px">
    <button class="btn btn-primary" type="submit">Lançar no fluxo</button>
  </div>
  <?php endif ?>
</form>
<?php layout_end(); ?>
