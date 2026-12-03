<?php
$compraInput = $compraErro ? $_POST : [];
$compraValue = static fn(string $key): string => is_string($compraInput[$key] ?? null) ? $compraInput[$key] : '';
$compraFields = ['nfe' => ['Número da NF', 50], 'cliente_fornecedor' => ['Fornecedor', 255],
    'descricao' => ['Descrição da compra', 255], 'os' => ['Obra / OS', 20], 'centro' => ['Centro de custo', 100]];
$compraDates = is_array($compraInput['vencimentos'] ?? null) ? array_values($compraInput['vencimentos']) : [''];
$compraValues = is_array($compraInput['valores'] ?? null) ? array_values($compraInput['valores']) : [''];
?>
<form method="post" data-compra-form>
  <?= csrfField() ?>
  <input type="hidden" name="action" value="compra">
  <div class="frow">
    <?php foreach ($compraFields as $key => [$label, $limit]): ?>
      <label class="fg"><?= e($label) ?>
        <input name="<?= e($key) ?>" maxlength="<?= $limit ?>" value="<?= e($compraValue($key)) ?>" <?= in_array($key, ['nfe','cliente_fornecedor','descricao'], true) ? 'required' : '' ?>>
      </label>
    <?php endforeach ?>
    <label class="fg">Emissão <input type="date" name="emissao" value="<?= e($compraValue('emissao') ?: financeiroHoje()) ?>" required></label>
  </div>
  <fieldset class="fin-compra-parcelas">
    <legend>Parcelas</legend>
    <div data-compra-parcelas>
      <?php for ($index = 0; $index < max(1, min(60, count($compraDates))); $index++): ?>
      <div class="frow fin-compra-parcela" data-compra-parcela>
        <label class="fg">Vencimento <input name="vencimentos[]" type="date" required value="<?= e(is_string($compraDates[$index] ?? null) ? $compraDates[$index] : '') ?>"></label>
        <label class="fg">Valor (R$) <input name="valores[]" type="number" min="0.01" step="0.01" required value="<?= e(is_string($compraValues[$index] ?? null) ? $compraValues[$index] : '') ?>"></label>
        <button type="button" class="btn btn-ghost" data-compra-remover>Remover parcela</button>
      </div>
      <?php endfor ?>
    </div>
    <button type="button" class="btn btn-secondary" data-compra-adicionar>+ Parcela</button>
  </fieldset>
  <button type="submit" class="btn btn-primary">Salvar nota e parcelas</button>
</form>
