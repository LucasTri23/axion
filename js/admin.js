/* Axion — comportamento comum do painel (sem scripts inline: a CSP do site bloqueia). */
(function () {
  'use strict';
  var body = document.body;

  // Menu lateral no celular
  var toggle = document.querySelector('[data-nav-toggle]');
  function setNav(open) {
    body.classList.toggle('nav-open', open);
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (toggle) toggle.addEventListener('click', function () { setNav(!body.classList.contains('nav-open')); });
  document.querySelectorAll('[data-nav-close]').forEach(function (el) {
    el.addEventListener('click', function () { setNav(false); });
  });

  // Grupos do menu lateral: setinha abre/fecha e o navegador lembra a escolha.
  var sbNav = document.querySelector('.sb-nav');
  var sbChave = 'axion-menu-aberto';
  var sbSalvo = {};
  try { sbSalvo = JSON.parse(localStorage.getItem(sbChave) || '{}') || {}; } catch (e) { sbSalvo = {}; }
  function sbAbrir(grupo, aberto) {
    grupo.classList.toggle('is-open', aberto);
    var botao = grupo.querySelector('.sb-toggle');
    if (botao) botao.setAttribute('aria-expanded', aberto ? 'true' : 'false');
  }
  if (sbNav) {
    sbNav.classList.add('sb-sem-animacao');
    sbNav.querySelectorAll('[data-sb-group]').forEach(function (grupo) {
      var id = grupo.getAttribute('data-sb-group');
      // O grupo da página atual sempre começa aberto.
      if (!grupo.classList.contains('has-active') && Object.prototype.hasOwnProperty.call(sbSalvo, id)) sbAbrir(grupo, !!sbSalvo[id]);
      grupo.querySelector('.sb-toggle').addEventListener('click', function () {
        var aberto = !grupo.classList.contains('is-open');
        sbAbrir(grupo, aberto);
        sbSalvo[id] = aberto;
        try { localStorage.setItem(sbChave, JSON.stringify(sbSalvo)); } catch (e) { /* modo privado */ }
      });
    });
    requestAnimationFrame(function () { requestAnimationFrame(function () { sbNav.classList.remove('sb-sem-animacao'); }); });
  }

  // Menu "Novo": fecha ao clicar fora ou com Esc
  document.addEventListener('click', function (ev) {
    document.querySelectorAll('.tb-new[open]').forEach(function (d) { if (!d.contains(ev.target)) d.open = false; });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    setNav(false);
    document.querySelectorAll('.tb-new[open]').forEach(function (d) { d.open = false; });
  });

  // Confirmação antes de excluir/restaurar: <form data-confirm="…"> ou <button data-confirm="…">
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var submitter = ev.submitter;
    var message = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) ev.preventDefault();
  }, true);

  // Envia o formulário ao escolher um arquivo
  document.querySelectorAll('[data-autosubmit]').forEach(function (input) {
    input.addEventListener('change', function () { if (input.form) input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit(); });
  });

  // Linhas de tabela clicáveis: <tr data-href="…">
  document.querySelectorAll('tr[data-href]').forEach(function (row) {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (ev) {
      if (ev.target.closest('a,button,input,select,textarea,label,form')) return;
      window.location.href = row.getAttribute('data-href');
    });
  });

  // Abas da tela de textos do site
  var tabs = document.querySelectorAll('.tab-btn');
  tabs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      tabs.forEach(function (b) { b.className = b === btn ? 'btn btn-primary btn-sm tab-btn' : 'btn btn-ghost btn-sm tab-btn'; });
      document.querySelectorAll('.tab-panel').forEach(function (p) { p.style.display = p.id === 'tab-' + btn.dataset.tab ? '' : 'none'; });
    });
  });

  // Seleção em massa: <input type=checkbox data-check-all="grupo"> marca os itens data-check="grupo"
  document.querySelectorAll('[data-check-all]').forEach(function (master) {
    var group = master.getAttribute('data-check-all');
    var items = function () { return document.querySelectorAll('[data-check="' + group + '"]'); };
    master.addEventListener('change', function () {
      items().forEach(function (box) { box.checked = master.checked; box.dispatchEvent(new Event('change', { bubbles: true })); });
    });
  });
  document.addEventListener('change', function (ev) {
    var box = ev.target;
    if (!box.matches || !box.matches('[data-check]')) return;
    var row = box.closest('tr');
    if (row) row.classList.toggle('is-off', !box.checked);
    var counter = document.querySelector('[data-check-count="' + box.getAttribute('data-check') + '"]');
    if (counter) counter.textContent = document.querySelectorAll('[data-check="' + box.getAttribute('data-check') + '"]:checked').length;
  });

  // Área de soltar arquivo
  document.querySelectorAll('.drop').forEach(function (zone) {
    var input = zone.querySelector('input[type=file]');
    var label = zone.querySelector('[data-file-name]');
    if (!input) return;
    ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (ev) { ev.preventDefault(); zone.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.remove('is-over'); }); });
    zone.addEventListener('drop', function (ev) {
      ev.preventDefault();
      if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; input.dispatchEvent(new Event('change')); }
    });
    input.addEventListener('change', function () {
      if (label && input.files.length) label.textContent = input.files[0].name;
    });
  });

  // Voltar: usa o histórico quando a página anterior é do próprio painel; senão segue o link (seção do menu).
  document.querySelectorAll('[data-back]').forEach(function (link) {
    link.addEventListener('click', function (ev) {
      var ref = document.referrer;
      if (history.length > 1 && ref && ref.indexOf(location.origin + '/admin/') === 0 && ref !== location.href) {
        ev.preventDefault();
        history.back();
      }
    });
  });
})();
