const purchaseForm = document.querySelector('[data-compra-form]');
const installments = purchaseForm.querySelector('[data-compra-parcelas]');
const addInstallment = purchaseForm.querySelector('[data-compra-adicionar]');

function updateInstallmentButtons() {
  addInstallment.disabled = installments.children.length >= 60;
  installments.querySelectorAll('[data-compra-remover]').forEach(button => {
    button.disabled = installments.children.length === 1;
  });
}

addInstallment.addEventListener('click', () => {
  const row = installments.firstElementChild.cloneNode(true);
  row.querySelectorAll('input').forEach(input => { input.value = ''; });
  installments.append(row);
  updateInstallmentButtons();
  row.querySelector('input').focus();
});

installments.addEventListener('click', event => {
  const button = event.target.closest('[data-compra-remover]');
  if (!button || installments.children.length <= 1) return;
  button.closest('[data-compra-parcela]').remove();
  updateInstallmentButtons();
  addInstallment.focus();
});

const entry = ['#form-compra', '#form-lancamento'].includes(location.hash)
  ? document.querySelector(location.hash) : null;
if (entry) entry.open = true;
updateInstallmentButtons();
