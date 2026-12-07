// Formulário único de "Novo lançamento": à vista ou parcelado, a pagar ou a receber.
const form = document.querySelector('[data-compra-form]');
if (form) {
  const list = form.querySelector('[data-compra-parcelas]');
  const addBtn = form.querySelector('[data-compra-adicionar]');
  const sumOut = form.querySelector('[data-parcelas-soma]');
  const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

  const parse = text => {
    let v = String(text || '').trim();
    if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
  };
  const fmt = cents => (cents / 100).toFixed(2).replace('.', ',');
  const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

  function addMonths(start, months) {
    const d = new Date(start.getFullYear(), start.getMonth() + months, 1);
    const last = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
    d.setDate(Math.min(start.getDate(), last));
    return d;
  }

  function refresh() {
    const rows = [...list.children];
    rows.forEach((row, i) => { row.querySelector('[data-parcela-num]').textContent = `${i + 1}ª`; });
    addBtn.disabled = rows.length >= 60;
    list.querySelectorAll('[data-compra-remover]').forEach(b => { b.disabled = rows.length === 1; });
    const total = rows.reduce((s, r) => s + Math.round(parse(r.querySelector('[name="valores[]"]').value) * 100), 0);
    sumOut.textContent = total ? `· ${rows.length}x · total ${brl.format(total / 100)}` : '';
  }

  function setMode() {
    const forma = form.querySelector('[name=forma]:checked').value;
    const tipo = form.querySelector('[name=tipo]:checked').value;
    form.dataset.forma = forma;
    form.dataset.tipo = tipo;
    form.querySelectorAll('[data-bloco]').forEach(block => {
      const on = block.dataset.bloco === forma;
      block.hidden = !on;
      block.querySelectorAll('input, select, button').forEach(el => { el.disabled = !on; });
    });
    form.querySelector('[data-label-parte]').textContent = tipo === 'ENTRADA' ? 'Cliente' : 'Fornecedor';
    form.querySelector('[data-label-pago]').textContent = tipo === 'ENTRADA' ? 'Já foi recebido' : 'Já foi pago';
    if (forma === 'parcelado') refresh();
  }

  function newRow() {
    const row = list.firstElementChild.cloneNode(true);
    row.querySelectorAll('input').forEach(input => { input.value = ''; });
    list.append(row);
    return row;
  }

  addBtn.addEventListener('click', () => { const row = newRow(); refresh(); row.querySelector('input').focus(); });
  list.addEventListener('click', event => {
    const button = event.target.closest('[data-compra-remover]');
    if (!button || list.children.length <= 1) return;
    button.closest('[data-compra-parcela]').remove();
    refresh();
  });
  list.addEventListener('input', refresh);
  form.querySelectorAll('[name=forma], [name=tipo]').forEach(r => r.addEventListener('change', setMode));

  // Gera N parcelas iguais (os centavos que sobram vão para a última).
  form.querySelector('[data-gerar]').addEventListener('click', () => {
    const total = Math.round(parse(form.querySelector('[data-gerar-total]').value) * 100);
    const qtd = Math.min(60, Math.max(1, parseInt(form.querySelector('[data-gerar-qtd]').value, 10) || 1));
    const startValue = form.querySelector('[data-gerar-inicio]').value;
    const step = form.querySelector('[data-gerar-intervalo]').value;
    if (!total || !startValue) {
      alert('Informe o valor total e o 1º vencimento.');
      return;
    }
    const [y, m, d] = startValue.split('-').map(Number);
    const start = new Date(y, m - 1, d);
    const each = Math.floor(total / qtd);
    while (list.children.length > 1) list.lastElementChild.remove();
    for (let i = 0; i < qtd; i++) {
      const row = i === 0 ? list.firstElementChild : newRow();
      const due = step === 'mes' ? addMonths(start, i) : new Date(y, m - 1, d + i * Number(step));
      row.querySelector('[name="vencimentos[]"]').value = iso(due);
      row.querySelector('[name="valores[]"]').value = fmt(i === qtd - 1 ? total - each * (qtd - 1) : each);
    }
    refresh();
  });

  // Sugere o 1º vencimento a partir da emissão (+30 dias), se ainda estiver vazio.
  const inicio = form.querySelector('[data-gerar-inicio]');
  const emissao = form.querySelector('[name=emissao]');
  const sugerir = () => {
    if (inicio.value || !emissao.value) return;
    const [y, m, d] = emissao.value.split('-').map(Number);
    inicio.value = iso(new Date(y, m - 1, d + 30));
  };
  emissao.addEventListener('change', sugerir);
  sugerir();

  setMode();
}

const entry = ['#form-compra', '#form-lancamento'].includes(location.hash) ? document.querySelector('#form-lancamento') : null;
if (entry) entry.open = true;
