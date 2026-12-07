<?php
/**
 * Formulário único de "Novo lançamento": conta a pagar ou a receber, à vista ou parcelada.
 * Espera $compraErro, $obrasFiltro, $centros e (opcional) $novoTipo / $novoForma.
 */
$compraInput = $compraErro ? $_POST : [];
$compraValue = static fn(string $key): string => is_string($compraInput[$key] ?? null) ? $compraInput[$key] : '';
$novoTipo = $compraValue('tipo') ?: ($novoTipo ?? 'SAIDA');
$novoTipo = $novoTipo === 'ENTRADA' ? 'ENTRADA' : 'SAIDA';
$novoForma = $compraValue('forma') ?: ($novoForma ?? 'avista');
$novoForma = $novoForma === 'parcelado' ? 'parcelado' : 'avista';
$compraDates = is_array($compraInput['vencimentos'] ?? null) ? array_values($compraInput['vencimentos']) : ['', ''];
$compraValues = is_array($compraInput['valores'] ?? null) ? array_values($compraInput['valores']) : ['', ''];
$parte = $novoTipo === 'ENTRADA' ? 'Cliente' : 'Fornecedor';
?>
<form method="post" class="fin-novo" data-compra-form data-tipo="<?= e($novoTipo) ?>" data-forma="<?= e($novoForma) ?>">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="novo">

  <div class="fin-novo-escolhas">
    <div class="fin-novo-grupo">
      <span class="fin-novo-rotulo">Tipo</span>
      <div class="seg" role="radiogroup" aria-label="Tipo">
        <label><input type="radio" name="tipo" value="SAIDA" <?= $novoTipo === 'SAIDA' ? 'checked' : '' ?>><span><?= icon('out') ?>Conta a pagar</span></label>
        <label><input type="radio" name="tipo" value="ENTRADA" <?= $novoTipo === 'ENTRADA' ? 'checked' : '' ?>><span><?= icon('in') ?>Conta a receber</span></label>
      </div>
    </div>
    <div class="fin-novo-grupo">
      <span class="fin-novo-rotulo">Pagamento</span>
      <div class="seg" role="radiogroup" aria-label="Forma de pagamento">
        <label><input type="radio" name="forma" value="avista" <?= $novoForma === 'avista' ? 'checked' : '' ?>><span>À vista / parcela única</span></label>
        <label><input type="radio" name="forma" value="parcelado" <?= $novoForma === 'parcelado' ? 'checked' : '' ?>><span>Parcelado</span></label>
      </div>
    </div>
  </div>

  <div class="fin-novo-campos">
    <label class="fg fin-span-2"><span data-label-parte><?= $parte ?></span>
      <input name="cliente_fornecedor" maxlength="255" required value="<?= e($compraValue('cliente_fornecedor')) ?>" autocomplete="off">
    </label>
    <label class="fg fin-span-2">Descrição
      <input name="descricao" maxlength="255" required value="<?= e($compraValue('descricao')) ?>" placeholder="Ex.: MATÉRIA-PRIMA, GASES, LOCAÇÃO…">
    </label>
    <label class="fg">Nº da NF
      <input name="nfe" maxlength="50" placeholder="Opcional" value="<?= e($compraValue('nfe')) ?>">
    </label>
    <label class="fg">Obra / OS
      <input name="os" maxlength="20" list="obraListNovo" value="<?= e($compraValue('os')) ?>" placeholder="Ex.: 2608">
      <datalist id="obraListNovo"><?php foreach ($obrasFiltro as $obra): ?><option value="<?= e($obra['os']) ?>"><?= e($obra['nome']) ?></option><?php endforeach ?></datalist>
    </label>
    <label class="fg">Centro de custo
      <input name="centro" maxlength="100" list="centroListNovo" placeholder="GERAL" value="<?= e($compraValue('centro')) ?>">
      <datalist id="centroListNovo"><?php foreach ($centros as $c): ?><option value="<?= e($c) ?>"><?php endforeach ?></datalist>
    </label>
    <label class="fg">Emissão
      <input type="date" name="emissao" value="<?= e($compraValue('emissao') ?: financeiroHoje()) ?>" required>
    </label>
  </div>

  <div class="fin-novo-bloco" data-bloco="avista">
    <div class="fin-novo-campos">
      <label class="fg">Vencimento
        <input type="date" name="vencimento" value="<?= e($compraValue('vencimento')) ?>">
      </label>
      <label class="fg">Valor (R$)
        <input name="valor" inputmode="decimal" required value="<?= e($compraValue('valor')) ?>" placeholder="0,00">
      </label>
      <label class="fin-novo-check fin-span-2">
        <input type="checkbox" name="pago" value="1" <?= $compraValue('pago') ? 'checked' : '' ?>>
        <span data-label-pago><?= $novoTipo === 'ENTRADA' ? 'Já foi recebido' : 'Já foi pago' ?></span>
      </label>
    </div>
  </div>

  <div class="fin-novo-bloco" data-bloco="parcelado">
    <div class="fin-novo-gerar">
      <label class="fg">Valor total (R$) <input inputmode="decimal" data-gerar-total placeholder="0,00"></label>
      <label class="fg">Nº de parcelas <input type="number" min="2" max="60" value="3" data-gerar-qtd></label>
      <label class="fg">1º vencimento <input type="date" data-gerar-inicio></label>
      <label class="fg">Intervalo
        <select data-gerar-intervalo><option value="mes">Todo mês</option><option value="30">A cada 30 dias</option><option value="28">A cada 28 dias</option><option value="15">A cada 15 dias</option></select>
      </label>
      <button type="button" class="btn btn-secondary" data-gerar>Gerar parcelas</button>
    </div>
    <fieldset class="fin-compra-parcelas">
      <legend>Parcelas <span class="text-muted" data-parcelas-soma></span></legend>
      <div data-compra-parcelas>
        <?php for ($index = 0; $index < max(1, min(60, count($compraDates))); $index++): ?>
        <div class="frow fin-compra-parcela" data-compra-parcela>
          <span class="fin-parcela-num" data-parcela-num><?= $index + 1 ?>ª</span>
          <label class="fg">Vencimento <input name="vencimentos[]" type="date" required value="<?= e(is_string($compraDates[$index] ?? null) ? $compraDates[$index] : '') ?>"></label>
          <label class="fg">Valor (R$) <input name="valores[]" inputmode="decimal" required value="<?= e(is_string($compraValues[$index] ?? null) ? $compraValues[$index] : '') ?>" placeholder="0,00"></label>
          <button type="button" class="btn btn-ghost btn-sm" data-compra-remover aria-label="Remover parcela">Remover</button>
        </div>
        <?php endfor ?>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" data-compra-adicionar>+ Parcela</button>
    </fieldset>
  </div>

  <label class="fg">Observação
    <input name="observacao" maxlength="255" placeholder="Opcional" value="<?= e($compraValue('observacao')) ?>">
  </label>

  <div class="form-actions" style="margin-top:16px">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?>Salvar lançamento</button>
  </div>
</form>
