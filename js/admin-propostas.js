document.getElementById('add-escopo')?.addEventListener('click', () => {
  const tpl = document.getElementById('tpl-escopo').content.cloneNode(true);
  document.getElementById('escopo-rows').appendChild(tpl);
  addBoldControls();
});
document.getElementById('add-valor')?.addEventListener('click', () => {
  const tpl = document.getElementById('tpl-valor').content.cloneNode(true);
  document.getElementById('valor-rows').appendChild(tpl);
  addBoldControls();
});

document.getElementById('add-secao')?.addEventListener('click', () => {
  const tpl = document.getElementById('tpl-secao').content.cloneNode(true);
  document.getElementById('secoes-rows').appendChild(tpl);
  addBoldControls();
});

document.getElementById('add-item')?.addEventListener('click', () => {
  const tpl = document.getElementById('tpl-item').content.cloneNode(true);
  document.getElementById('itens-rows').appendChild(tpl);
});
document.addEventListener('click', e => {
  if (e.target.classList.contains('remove-row')) {
    e.target.closest('.escopo-row, .item-row, .valor-row, .secao-row')?.remove();
  }
  const row = e.target.closest('.secao-row');
  if (row && e.target.classList.contains('move-up') && row.previousElementSibling) {
    row.parentNode.insertBefore(row, row.previousElementSibling);
  }
  if (row && e.target.classList.contains('move-down') && row.nextElementSibling) {
    row.parentNode.insertBefore(row.nextElementSibling, row);
  }
});

function toggleBold(textarea) {
  const start = textarea.selectionStart;
  const end = textarea.selectionEnd;
  const selected = textarea.value.slice(start, end);
  if (selected.startsWith('**') && selected.endsWith('**') && selected.length > 4) {
    textarea.setRangeText(selected.slice(2, -2), start, end, 'select');
  } else if (textarea.value.slice(start - 2, start) === '**' && textarea.value.slice(end, end + 2) === '**') {
    textarea.setRangeText(selected, start - 2, end + 2, 'select');
  } else {
    const text = selected || 'texto em negrito';
    textarea.setRangeText('**' + text + '**', start, end, 'select');
    textarea.setSelectionRange(start + 2, start + 2 + text.length);
  }
  textarea.focus();
  textarea.dispatchEvent(new Event('input', { bubbles: true }));
}

// Campo cresce com o texto (até um limite); acima disso, use a tela cheia.
const AUTOGROW_MAX = 560;
function autoGrow(textarea) {
  if (textarea.closest('.ta-full')) return;
  textarea.style.height = 'auto';
  textarea.style.height = Math.min(textarea.scrollHeight + 2, AUTOGROW_MAX) + 'px';
}
document.addEventListener('input', e => {
  if (e.target.matches('textarea.autogrow')) autoGrow(e.target);
});

function toggleFullscreen(textarea, button) {
  const box = textarea.closest('.fg') || textarea.parentElement;
  const open = !box.classList.contains('ta-full');
  document.querySelectorAll('.fg.ta-full').forEach(el => {
    el.classList.remove('ta-full');
    el.querySelector('.ta-full-btn').textContent = '⛶ Tela cheia';
    autoGrow(el.querySelector('textarea'));
  });
  document.body.classList.toggle('ta-full-open', open);
  if (open) {
    box.classList.add('ta-full');
    textarea.style.height = '';
    button.textContent = '✕ Fechar tela cheia (Esc)';
    textarea.focus();
  }
}
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  const open = document.querySelector('.fg.ta-full');
  if (open) toggleFullscreen(open.querySelector('textarea'), open.querySelector('.ta-full-btn'));
});

function addBoldControls() {
  document.querySelectorAll('textarea').forEach(textarea => {
    if (textarea.dataset.boldReady || textarea.disabled || textarea.readOnly) return;
    textarea.dataset.boldReady = '1';
    textarea.classList.add('autogrow');
    const tools = document.createElement('div');
    tools.className = 'text-format-tools';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-ghost btn-sm';
    button.textContent = 'Negrito';
    button.title = 'Selecione um trecho e clique para aplicar ou remover negrito';
    button.addEventListener('mousedown', event => event.preventDefault());
    button.addEventListener('click', () => toggleBold(textarea));
    const full = document.createElement('button');
    full.type = 'button';
    full.className = 'btn btn-ghost btn-sm ta-full-btn';
    full.textContent = '⛶ Tela cheia';
    full.title = 'Abrir o campo em tela cheia para ler e editar textos grandes';
    full.addEventListener('click', () => toggleFullscreen(textarea, full));
    const help = document.createElement('span');
    help.className = 'format-help';
    help.textContent = 'Selecione um trecho ou escreva **texto** para usar negrito na proposta.';
    tools.append(button, full, help);
    textarea.before(tools);
    autoGrow(textarea);
  });
}

// Proposta personalizada: cola um documento inteiro e divide por títulos "##".
function setSecaoRow(row, titulo, conteudo) {
  row.querySelector('[name="secao_titulo[]"]').value = titulo;
  row.querySelector('[name="secao_formato[]"]').value = 'texto';
  row.querySelector('[name="secao_conteudo[]"]').value = conteudo;
}
document.getElementById('import-doc-btn')?.addEventListener('click', () => {
  const raw = document.getElementById('import-doc').value;
  if (!raw.trim()) { alert('Cole o documento no campo antes de dividir.'); return; }
  const clean = t => t.replace(/\*\*/g, '').trim();
  const secoes = [];
  let atual = { titulo: '', linhas: [] };
  let tituloDoc = '';
  raw.split(/\r?\n/).forEach(linha => {
    const h1 = linha.match(/^#\s+(.+)$/);
    const h2 = linha.match(/^##\s+(.+)$/);
    if (h1 && !tituloDoc) { tituloDoc = clean(h1[1]); return; }
    if (h2) {
      secoes.push(atual);
      atual = { titulo: clean(h2[1]).replace(/^\d+(\.\d+)*[.)]?\s+[–—-]?\s*/, ''), linhas: [] };
      return;
    }
    atual.linhas.push(linha.replace(/\s+$/, ''));
  });
  secoes.push(atual);
  const validas = secoes
    .map(s => ({ titulo: s.titulo, conteudo: s.linhas.join('\n').trim() }))
    .filter(s => s.titulo || s.conteudo);
  if (!validas.length) return;

  const container = document.getElementById('secoes-rows');
  const temConteudo = [...container.querySelectorAll('textarea, input')].some(el => el.value.trim());
  if (temConteudo && !confirm(`Substituir as seções atuais por ${validas.length} seção(ões) do documento colado?`)) return;

  container.innerHTML = '';
  validas.forEach(sec => {
    container.appendChild(document.getElementById('tpl-secao').content.cloneNode(true));
    setSecaoRow(container.lastElementChild, sec.titulo, sec.conteudo);
  });
  if (tituloDoc) document.getElementById('titulo_documento').value = tituloDoc.slice(0, 120);
  document.getElementById('import-doc').value = '';
  addBoldControls();
  container.scrollIntoView({ behavior: 'smooth', block: 'start' });
});

addBoldControls();
