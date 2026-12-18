/* Axion — Rastreabilidade de material: linhas de materiais, colar do Excel e CNPJ automático. */
(function () {
  'use strict';
  var form = document.getElementById('rs-form');
  if (!form) return;
  var corpo = form.querySelector('[data-rs-linhas]');
  var contagem = form.querySelector('[data-rs-contagem]');
  var modelo = corpo.querySelector('tr').cloneNode(true);

  function limpar(linha) {
    linha.querySelectorAll('input').forEach(function (input) {
      var nome = input.getAttribute('name');
      if (nome === 'item_unidade[]') input.value = 'KG';
      else input.value = nome === 'item_id[]' ? '0' : '';
    });
    var codigo = linha.querySelector('.rs-codigo');
    codigo.textContent = 'novo';
    codigo.classList.add('is-novo');
    linha.classList.remove('is-saindo');
    return linha;
  }

  function renumerar() {
    var linhas = corpo.querySelectorAll('tr');
    var preenchidas = 0;
    linhas.forEach(function (linha, i) {
      linha.querySelector('[data-rs-num]').textContent = i + 1;
      if (linha.querySelector('[name="item_descricao[]"]').value.trim() !== '') preenchidas++;
    });
    if (contagem) contagem.textContent = preenchidas;
  }

  function adicionar(n, focar) {
    var primeira = null;
    for (var i = 0; i < n; i++) {
      var linha = limpar(modelo.cloneNode(true));
      linha.classList.add('is-entrando');
      corpo.appendChild(linha);
      primeira = primeira || linha;
    }
    atualizarHerdados();
    renumerar();
    if (focar && primeira) primeira.querySelector('[name="item_descricao[]"]').focus();
    return primeira;
  }

  form.querySelectorAll('[data-rs-add]').forEach(function (botao) {
    botao.addEventListener('click', function () { adicionar(parseInt(botao.getAttribute('data-rs-add'), 10) || 1, true); });
  });

  corpo.addEventListener('click', function (ev) {
    var botao = ev.target.closest('[data-rs-remover]');
    if (!botao) return;
    var linha = botao.closest('tr');
    if (corpo.querySelectorAll('tr').length === 1) { limpar(linha); renumerar(); return; }
    linha.classList.add('is-saindo');
    setTimeout(function () { linha.remove(); renumerar(); }, 180);
  });

  corpo.addEventListener('input', function (ev) {
    if (ev.target.name === 'item_descricao[]') renumerar();
  });

  // Enter na última linha cria outra, como numa planilha.
  corpo.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || ev.target.tagName !== 'INPUT') return;
    ev.preventDefault();
    var linha = ev.target.closest('tr');
    var col = ev.target.getAttribute('data-rs-col');
    var proxima = linha.nextElementSibling || adicionar(1, false);
    var alvo = proxima.querySelector('[data-rs-col="' + col + '"]') || proxima.querySelector('[name="item_descricao[]"]');
    alvo.focus();
  });

  // Colar várias linhas/colunas do Excel a partir da célula atual.
  corpo.addEventListener('paste', function (ev) {
    var alvo = ev.target;
    if (!alvo.hasAttribute || !alvo.hasAttribute('data-rs-col')) return;
    var texto = (ev.clipboardData || window.clipboardData).getData('text');
    if (!texto || (texto.indexOf('\t') < 0 && texto.indexOf('\n') < 0)) return;
    ev.preventDefault();
    var linhas = texto.replace(/\r/g, '').replace(/\n+$/, '').split('\n');
    var colInicio = parseInt(alvo.getAttribute('data-rs-col'), 10);
    var linha = alvo.closest('tr');
    linhas.forEach(function (conteudo, i) {
      if (i > 0) linha = linha.nextElementSibling || adicionar(1, false);
      conteudo.split('\t').forEach(function (valor, j) {
        var campo = linha.querySelector('[data-rs-col="' + (colInicio + j) + '"]');
        if (campo) campo.value = valor.trim();
      });
      linha.classList.add('is-colada');
    });
    setTimeout(function () { corpo.querySelectorAll('.is-colada').forEach(function (l) { l.classList.remove('is-colada'); }); }, 900);
    renumerar();
  });

  // OS/romaneio do item mostram o da nota quando estão vazios.
  function atualizarHerdados() {
    form.querySelectorAll('[data-rs-padrao]').forEach(function (cabeca) {
      var campo = cabeca.getAttribute('data-rs-padrao');
      corpo.querySelectorAll('[data-rs-herda="' + campo + '"]').forEach(function (input) {
        input.placeholder = cabeca.value.trim() || 'da nota';
      });
    });
  }
  form.querySelectorAll('[data-rs-padrao]').forEach(function (cabeca) { cabeca.addEventListener('input', atualizarHerdados); });

  // Fornecedor conhecido preenche o CNPJ.
  var fornecedor = form.querySelector('[data-rs-fornecedor]');
  var cnpj = form.querySelector('[data-rs-cnpj]');
  if (fornecedor && cnpj) {
    fornecedor.addEventListener('change', function () {
      var nome = fornecedor.value.trim().toUpperCase();
      document.querySelectorAll('#rs-fornecedores option').forEach(function (op) {
        if (op.value.toUpperCase() === nome && op.getAttribute('data-cnpj') && cnpj.value.trim() === '') {
          cnpj.value = op.getAttribute('data-cnpj');
          cnpj.classList.add('is-preenchido');
          setTimeout(function () { cnpj.classList.remove('is-preenchido'); }, 900);
        }
      });
    });
  }

  // Aviso ao sair com coisas digitadas sem salvar.
  var mexeu = false;
  form.addEventListener('input', function () { mexeu = true; });
  form.addEventListener('submit', function () { mexeu = false; });
  window.addEventListener('beforeunload', function (ev) { if (mexeu) { ev.preventDefault(); ev.returnValue = ''; } });

  atualizarHerdados();
  renumerar();
})();
