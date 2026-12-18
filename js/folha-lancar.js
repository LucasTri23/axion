/* Lançar pagamentos do mês: total ao vivo, repetir último valor, copiar PIX. */
(function () {
  'use strict';
  var form = document.querySelector('[data-fl-form]');
  if (!form) return;
  var campos = Array.prototype.slice.call(form.querySelectorAll('[data-fl-valor]'));
  var soma = form.querySelector('[data-fl-soma]');
  var qtd = form.querySelector('[data-fl-qtd]');
  var barra = form.querySelector('[data-fl-barra]');
  var enviar = form.querySelector('[data-fl-enviar]');
  var brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  var ultimoTotal = -1;

  function centavos(v) {
    v = String(v || '').trim().replace(',', '.');
    if (!/^\d+(\.\d{1,2})?$/.test(v)) return 0;
    var p = v.split('.');
    return parseInt(p[0], 10) * 100 + parseInt(((p[1] || '') + '00').slice(0, 2), 10);
  }

  function atualizar() {
    var total = 0, n = 0;
    campos.forEach(function (c) {
      var cents = centavos(c.value);
      c.closest('[data-fl-pessoa]').classList.toggle('is-preenchido', cents > 0);
      if (cents > 0) { total += cents; n++; }
    });
    if (!soma) return;
    soma.textContent = brl.format(total / 100);
    qtd.textContent = n === 0 ? 'Nenhum valor preenchido' : (n === 1 ? '1 pessoa' : n + ' pessoas') + ' para lançar';
    barra.classList.toggle('is-ativa', n > 0);
    enviar.disabled = n === 0;
    enviar.lastChild.textContent = n > 1 ? 'Lançar ' + n + ' no fluxo' : 'Lançar no fluxo';
    if (total !== ultimoTotal && ultimoTotal !== -1) {
      soma.classList.remove('is-bump'); void soma.offsetWidth; soma.classList.add('is-bump');
    }
    ultimoTotal = total;
  }

  function preencher(campo, valor) {
    campo.value = valor;
    campo.classList.remove('is-pulse'); void campo.offsetWidth; campo.classList.add('is-pulse');
  }

  form.addEventListener('input', function (ev) { if (ev.target.matches('[data-fl-valor]')) atualizar(); });

  form.addEventListener('click', function (ev) {
    var rep = ev.target.closest('[data-fl-repetir]');
    if (rep) {
      var campo = rep.closest('[data-fl-pessoa]').querySelector('[data-fl-valor]');
      preencher(campo, rep.getAttribute('data-fl-repetir'));
      atualizar();
      campo.focus();
      return;
    }
    if (ev.target.closest('[data-fl-repetir-todos]')) {
      form.querySelectorAll('[data-fl-repetir]').forEach(function (b, i) {
        var campo = b.closest('[data-fl-pessoa]').querySelector('[data-fl-valor]');
        if (campo.value === '') setTimeout(function () { preencher(campo, b.getAttribute('data-fl-repetir')); atualizar(); }, i * 45);
      });
      return;
    }
    if (ev.target.closest('[data-fl-limpar]')) {
      if (campos.some(function (c) { return c.value !== ''; }) && !confirm('Apagar todos os valores e observações preenchidos?')) return;
      form.querySelectorAll('[data-fl-pessoa] input').forEach(function (i) { i.value = ''; });
      atualizar();
      return;
    }
    var pix = ev.target.closest('[data-fl-copiar]');
    if (pix && navigator.clipboard) {
      navigator.clipboard.writeText(pix.getAttribute('data-fl-copiar')).then(function () {
        var txt = pix.textContent;
        pix.classList.add('is-copiado'); pix.textContent = 'PIX copiado ✓';
        setTimeout(function () { pix.classList.remove('is-copiado'); pix.textContent = txt; }, 1400);
      });
    }
  });

  form.addEventListener('submit', function (ev) {
    var n = campos.filter(function (c) { return centavos(c.value) > 0; }).length;
    if (n === 0) { ev.preventDefault(); return; }
    if (!confirm('Lançar ' + n + (n === 1 ? ' pagamento' : ' pagamentos') + ' de ' + soma.textContent + ' como contas a pagar?')) { ev.preventDefault(); return; }
    enviar.disabled = true;
    enviar.lastChild.textContent = 'Lançando…';
  });

  // Trocar o mês pelo seletor já recarrega a página.
  var mes = document.querySelector('[data-fl-mes]');
  if (mes) mes.addEventListener('change', function () { if (mes.value) mes.form.submit(); });

  atualizar();
})();
