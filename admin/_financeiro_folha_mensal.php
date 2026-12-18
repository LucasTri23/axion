<?php
$datasPrevistas = folhaDatasPrevistas($mesFolha);
$linhasFolha = folhaPagamentosCompetencia($db, $mesFolha);
$emAberto = array_filter($linhasFolha, static fn(array $pg): bool => folhaSaldoPagamento($pg) > 0);
$saldoFolha = array_sum(array_map('folhaSaldoPagamento', $emAberto));
$pagasFolha = array_sum(array_map(static fn(array $pg): int => folhaCentavos($pg['valor_pago'] ?? '0'), $linhasFolha));
$hojeFolha = financeiroHoje();
$formatarFolha = static fn(string $data): string => date('d/m/Y', strtotime($data));
?>
<section id="folha-mensal" aria-labelledby="folha-mensal-titulo">
  <div class="fin-overview-header">
    <h2 id="folha-mensal-titulo">Folha mensal</h2>
    <form method="get" class="fin-filter-bar">
      <label class="fg">Competência <input type="month" name="mes" value="<?= e($mesFolha) ?>" required></label>
      <button class="btn btn-secondary" type="submit">Consultar</button>
    </form>
  </div>
  <p><a class="btn btn-primary" href="/admin/financeiro_folha_lancar.php?mes=<?= e($mesFolha) ?>">Lançar pagamentos do mês (vai para o fluxo)</a></p>
  <?php if (isset($_GET['quitados'])): ?>
    <p class="alert alert-success" role="status"><?= (int)$_GET['quitados'] ?> lançamento(s) quitado(s).</p>
  <?php endif ?>
  <?php if (($_GET['err'] ?? '') === 'conferir_baixa'): ?>
    <p class="alert alert-error" role="alert">A baixa não foi registrada. Confira os valores, a data e a confirmação do lote.</p>
  <?php endif ?>
  <div class="fin-analysis">
    <?php foreach ($datasPrevistas as $tipo => $data): ?>
      <?php $periodosTipo = array_filter($periodos, static fn(array $p): bool => $p['tipo'] === $tipo); ?>
      <div class="card">
        <h3 class="card-title"><?= e($tipo) ?></h3>
        <p>Data prevista <strong><?= e($formatarFolha($data)) ?></strong></p>
        <div class="fin-actions folha-periodo-actions">
          <?php foreach ($periodosTipo as $periodo): ?>
            <a class="btn btn-secondary btn-sm" href="/admin/financeiro_folha.php?periodo_id=<?= (int)$periodo['id'] ?>">Lançar valores · <?= e($formatarFolha($periodo['data_periodo'])) ?></a>
          <?php endforeach ?>
          <?php if (!$periodosTipo): ?>
          <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="criar_periodo_previsto">
            <input type="hidden" name="competencia" value="<?= e($mesFolha) ?>">
            <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
            <button class="btn btn-secondary btn-sm" type="submit">Criar período e lançar valores</button>
          </form>
          <?php endif ?>
        </div>
      </div>
    <?php endforeach ?>
  </div>

  <div class="card">
    <div class="fin-overview-header">
      <h3 class="card-title">Pagamentos do mês</h3>
      <div class="fin-actions">
        <span>A pagar <strong class="mono"><?= e(brl($saldoFolha / 100)) ?></strong></span>
        <span>· Pago <strong class="mono"><?= e(brl($pagasFolha / 100)) ?></strong></span>
      </div>
    </div>
    <?php if (!$linhasFolha): ?><p class="text-muted">Nenhum pagamento nesta competência. Abra um período acima para informar os valores.</p><?php endif ?>
    <?php if ($emAberto): ?>
      <details class="folha-baixa-lote">
        <summary>Marcar todos como pagos</summary>
        <form method="post" class="fin-filter-bar">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="quitar_competencia">
          <input type="hidden" name="competencia" value="<?= e($mesFolha) ?>">
          <input type="hidden" name="conferencia" value="<?= e(folhaConferenciaLote($emAberto)) ?>">
          <label class="fg">Data do pagamento<input type="date" name="data_pagamento" value="<?= e($hojeFolha) ?>" required></label>
          <label><input type="checkbox" name="confirmar_lote" value="1" required> Confirmo <?= count($emAberto) ?> baixas de <?= e(brl($saldoFolha / 100)) ?></label>
          <button type="submit" class="btn btn-primary">Confirmar pagamentos</button>
        </form>
      </details>
    <?php endif ?>
    <?php if ($linhasFolha): ?>
      <div class="fin-table-scroll"><table>
        <thead><tr><th>Funcionário</th><th>Período</th><th>Previsto</th><th>Pago</th><th>Saldo</th><th>Situação</th><th>Ação</th></tr></thead>
        <tbody>
        <?php foreach ($linhasFolha as $pg): ?>
          <?php $saldo = folhaSaldoPagamento($pg); ?>
          <tr>
            <td><a href="/admin/financeiro_funcionarios.php?id=<?= (int)$pg['funcionario_id'] ?>&amp;mes=<?= e($mesFolha) ?>"><?= e($pg['funcionario_nome']) ?></a></td>
            <td><?= e($pg['tipo']) ?><div class="td-sub"><?= e($formatarFolha($pg['data_periodo'])) ?></div></td>
            <td class="mono"><?= e(brl((folhaCentavos($pg['valor']) + folhaCentavos($pg['vale_transporte'])) / 100)) ?></td>
            <td class="mono"><?= $pg['valor_pago'] === null ? '—' : e(brl($pg['valor_pago'])) ?></td>
            <td class="mono"><?= e(brl($saldo / 100)) ?></td>
            <td><span class="badge <?= $pg['situacao_pagamento'] === 'pago' ? 'b-concluido' : 'b-andamento' ?>"><?= e(FOLHA_SITUACOES[$pg['situacao_pagamento']] ?? 'A confirmar') ?></span>
              <?php if ($pg['data_pagamento']): ?><div class="td-sub"><?= e($formatarFolha($pg['data_pagamento'])) ?></div><?php endif ?>
            </td>
            <td>
              <?php if ($saldo > 0): ?>
                <form method="post">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="quitar_individual">
                  <input type="hidden" name="pagamento_id" value="<?= (int)$pg['id'] ?>">
                  <input type="hidden" name="competencia" value="<?= e($mesFolha) ?>">
                  <input type="hidden" name="data_pagamento" value="<?= e($hojeFolha) ?>">
                  <button type="submit" class="btn btn-primary btn-sm">Marcar pago hoje</button>
                </form>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
    <?php endif ?>
  </div>
</section>
