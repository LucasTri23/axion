// PCP — lista de OS, tela da OS (filtros instantâneos, toque nas etapas, lote, painel lateral) e romaneio.
(() => {
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const norm = s => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const peso = g => {
    const kg = g / 1000;
    if (kg >= 1000) return (kg / 1000).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' t';
    return kg.toLocaleString('pt-BR', { minimumFractionDigits: kg < 10 ? 2 : 1, maximumFractionDigits: kg < 10 ? 2 : 1 }) + ' kg';
  };

  // ── Avisos rápidos ──
  let toastBox;
  function toast(msg, ok = true) {
    if (!toastBox) { toastBox = document.createElement('div'); toastBox.className = 'pc-toasts'; document.body.append(toastBox); }
    const el = document.createElement('div');
    el.className = 'pc-toast ' + (ok ? 'is-ok' : 'is-err');
    el.setAttribute('role', ok ? 'status' : 'alert');
    el.textContent = msg;
    toastBox.append(el);
    setTimeout(() => el.classList.add('is-out'), ok ? 2600 : 6000);
    setTimeout(() => el.remove(), ok ? 3000 : 6400);
  }

  // ── Diálogos / painéis laterais ──
  document.addEventListener('click', ev => {
    const open = ev.target.closest('[data-dialog-open]');
    if (open) { const d = document.getElementById(open.dataset.dialogOpen); if (d) { ev.preventDefault(); d.showModal(); } return; }
    const close = ev.target.closest('[data-dialog-close]');
    if (close) { close.closest('dialog')?.close(); return; }
    if (ev.target instanceof HTMLDialogElement) ev.target.close(); // clique no fundo
    if (ev.target.closest('[data-print]')) window.print();
  });
  $$('dialog[data-auto-open]').forEach(d => d.showModal());

  // ── Lista de OS ──
  const grid = $('[data-os-grid]');
  if (grid) {
    const cards = $$('.os-card', grid);
    const busca = $('[data-os-busca]');
    let grupo = 'ativas';
    const aplicar = () => {
      const q = norm(busca.value);
      let n = 0;
      cards.forEach(c => {
        const g = c.dataset.grupo;
        const okG = grupo === 'todas' || (grupo === 'ativas' ? g !== 'concluidas' : g === grupo);
        const show = okG && (!q || norm(c.dataset.busca).includes(q));
        c.hidden = !show; if (show) n++;
      });
      $('[data-os-none]').hidden = n > 0;
    };
    $$('[data-os-tabs] button').forEach(b => b.addEventListener('click', () => {
      $$('[data-os-tabs] button').forEach(x => x.classList.toggle('is-on', x === b));
      grupo = b.dataset.grupo; aplicar();
    }));
    busca.addEventListener('input', aplicar);
    aplicar();
  }
  const propSel = $('[data-proposta-select]');
  if (propSel) propSel.addEventListener('change', () => {
    const opt = propSel.selectedOptions[0]; const f = propSel.form;
    if (opt?.dataset.cliente) f.cliente.value = opt.dataset.cliente;
    if (opt?.dataset.objeto) f.titulo.value = opt.dataset.objeto;
  });

  // ── Tela da OS ──
  const page = $('[data-os-page]');
  if (!page) return;
  const osId = page.dataset.osId;
  const csrf = page.dataset.csrf;
  const manager = page.dataset.manager === '1';
  const tbody = $('[data-pc-table] tbody');
  const busca = $('[data-pc-busca]');
  const resp = $('[data-pc-resp]');
  const info = $('[data-pc-info]');
  const mais = $('[data-pc-mais]');
  const PAGINA = 60;
  let limite = PAGINA;
  let status = '';
  const selecionadas = new Set();

  async function enviar(dados) {
    const body = new FormData();
    body.append('csrf_token', csrf);
    body.append('os_id', osId);
    for (const [k, v] of Object.entries(dados)) {
      if (Array.isArray(v)) v.forEach(x => body.append(k + '[]', x)); else body.append(k, v);
    }
    let res;
    try {
      res = await fetch('/admin/producao_acao.php', { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    } catch (e) { throw new Error('Sem conexão. Confira a internet e tente de novo.'); }
    let json = null;
    try { json = await res.json(); } catch (e) { /* resposta não JSON */ }
    if (!json) throw new Error(res.status === 403 ? 'Sessão expirada. Atualize a página.' : 'Erro ao salvar. Atualize a página.');
    if (json.linhas) trocarLinhas(json.linhas);
    if (json.resumo) atualizarResumo(json.resumo);
    if (!json.ok) throw new Error(json.erro || 'Não foi possível salvar.');
    return json;
  }

  function linhas() { return tbody ? $$('tr[data-peca-id]', tbody) : []; }

  function trocarLinhas(mapa) {
    if (!tbody) return;
    for (const [id, html] of Object.entries(mapa)) {
      const atual = $(`tr[data-peca-id="${id}"]`, tbody);
      if (!atual) continue;
      const tpl = document.createElement('tbody');
      tpl.innerHTML = html.trim();
      const nova = tpl.firstElementChild;
      if (!nova) continue;
      if (selecionadas.has(id)) { $('[data-sel]', nova).checked = true; nova.classList.add('is-sel'); }
      atual.replaceWith(nova);
      nova.classList.add('is-flash');
      setTimeout(() => nova.classList.remove('is-flash'), 900);
    }
    filtrar(false);
  }

  function atualizarResumo(r) {
    $$('[data-resumo]').forEach(el => { const k = el.dataset.resumo; if (k in r) el.textContent = r[k]; });
    const ring = $('[data-resumo-ring]'); if (ring) ring.style.setProperty('--p', r.avanco);
    $$('[data-st-count]').forEach(el => {
      const k = el.dataset.stCount;
      el.textContent = k === '' ? r.pecas : (r.status[k] ?? 0);
    });
  }

  // Filtros instantâneos (lista e quadro)
  function filtrar(resetLimite = true) {
    if (resetLimite) limite = PAGINA;
    const q = norm(busca?.value);
    const rv = resp?.value ?? '';
    const passa = el => (!q || norm(el.dataset.busca).includes(q)) && (rv === '' || el.dataset.resp === rv);
    if (tbody) {
      let n = 0, total = 0;
      linhas().forEach(tr => {
        const ok = passa(tr) && (!status || tr.dataset.status === status);
        if (ok) total++;
        const show = ok && n < limite;
        if (show) n++;
        tr.hidden = !show;
      });
      info.textContent = total ? `Mostrando ${n} de ${total} peça(s)` : 'Nenhuma peça neste filtro.';
      mais.hidden = n >= total;
    }
    $$('.kb-card').forEach(c => { c.hidden = !passa(c); });
    $$('.kb-col').forEach(col => { col.hidden = !!status && !col.classList.contains('kb-' + status); });
    atualizarSelecao();
  }
  busca?.addEventListener('input', () => filtrar());
  resp?.addEventListener('change', () => filtrar());
  mais?.addEventListener('click', () => { limite += PAGINA; filtrar(false); });
  $$('[data-st-chips] .st-chip').forEach(chip => chip.addEventListener('click', () => {
    $$('[data-st-chips] .st-chip').forEach(c => c.classList.toggle('is-on', c === chip));
    status = chip.dataset.st; filtrar();
  }));

  // Seleção e barra de ações em lote
  const bulk = $('[data-bulk]');
  function atualizarSelecao() {
    if (!bulk) return;
    let g = 0;
    linhas().forEach(tr => { if (selecionadas.has(tr.dataset.pecaId)) g += Number(tr.dataset.grams); });
    bulk.hidden = selecionadas.size === 0;
    $('[data-bulk-n]').textContent = selecionadas.size;
    $('[data-bulk-peso]').textContent = peso(g);
    const all = $('[data-sel-all]');
    const vis = linhas().filter(tr => !tr.hidden);
    const marc = vis.filter(tr => selecionadas.has(tr.dataset.pecaId)).length;
    if (all) { all.checked = vis.length > 0 && marc === vis.length; all.indeterminate = marc > 0 && marc < vis.length; }
  }
  tbody?.addEventListener('change', ev => {
    const cb = ev.target.closest('[data-sel]'); if (!cb) return;
    const tr = cb.closest('tr'); const id = tr.dataset.pecaId;
    if (cb.checked) selecionadas.add(id); else selecionadas.delete(id);
    tr.classList.toggle('is-sel', cb.checked);
    atualizarSelecao();
  });
  $('[data-sel-all]')?.addEventListener('change', ev => {
    linhas().filter(tr => !tr.hidden).forEach(tr => {
      const id = tr.dataset.pecaId;
      if (ev.target.checked) selecionadas.add(id); else selecionadas.delete(id);
      $('[data-sel]', tr).checked = ev.target.checked; tr.classList.toggle('is-sel', ev.target.checked);
    });
    atualizarSelecao();
  });
  function limparSelecao() {
    selecionadas.clear();
    linhas().forEach(tr => { $('[data-sel]', tr).checked = false; tr.classList.remove('is-sel'); });
    atualizarSelecao();
  }
  $('[data-bulk-limpar]')?.addEventListener('click', limparSelecao);

  const bulkEtapa = $('[data-bulk-etapa]');
  bulkEtapa?.addEventListener('change', async () => {
    const etapa = bulkEtapa.value; if (!etapa) return;
    const nome = bulkEtapa.selectedOptions[0].textContent;
    if (!confirm(`Marcar ${nome} em ${selecionadas.size} peça(s)?`)) { bulkEtapa.value = ''; return; }
    try { const r = await enviar({ acao: 'lote', tipo: 'etapa', etapa, valor: 100, ids: [...selecionadas] }); toast(r.mensagem); }
    catch (e) { toast(e.message, false); }
    bulkEtapa.value = '';
  });
  const bulkResp = $('[data-bulk-resp]');
  bulkResp?.addEventListener('change', async () => {
    if (bulkResp.value === '') return;
    try { const r = await enviar({ acao: 'lote', tipo: 'responsavel', responsavel_id: bulkResp.value, ids: [...selecionadas] }); toast(r.mensagem); }
    catch (e) { toast(e.message, false); }
    bulkResp.value = '';
  });

  // Romaneio a partir da seleção
  $('[data-bulk-romaneio]')?.addEventListener('click', () => {
    const sel = linhas().filter(tr => selecionadas.has(tr.dataset.pecaId));
    const faltam = sel.filter(tr => tr.dataset.fab !== '1' || tr.dataset.status === 'romaneio' || tr.dataset.status === 'expedido');
    if (faltam.length) {
      const tags = faltam.slice(0, 6).map(tr => JSON.parse(tr.dataset.peca).tag || '#' + tr.dataset.pecaId).join(', ');
      toast(`Só entram no romaneio peças com preparação, montagem, solda e acabamento em 100% (a pintura é opcional) e que ainda não estão em outro romaneio. Confira: ${tags}${faltam.length > 6 ? '…' : ''}`, false);
      return;
    }
    const dlg = document.getElementById('dlg-romaneio');
    const box = $('[data-rm-ids]', dlg); box.innerHTML = '';
    let g = 0;
    sel.forEach(tr => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = tr.dataset.pecaId; box.append(i); g += Number(tr.dataset.grams); });
    $('[data-rm-resumo]', dlg).textContent = `${sel.length} peça(s) · ${peso(g)}`;
    dlg.showModal();
  });

  // Toque na etapa: +25% (a partir de 100% pergunta se quer zerar)
  tbody?.addEventListener('click', async ev => {
    const btn = ev.target.closest('.stg'); if (!btn || btn.disabled) return;
    const tr = btn.closest('tr');
    const dados = JSON.parse(tr.dataset.peca);
    const atual = Number(btn.dataset.valor);
    let valor = atual + 25;
    if (atual >= 100) {
      if (!confirm(`Zerar ${btn.title.split(' ')[0]} da peça ${dados.tag || '#' + dados.id}?`)) return;
      valor = 0;
    }
    btn.classList.add('is-saving');
    $$('.stg', tr).forEach(b => { b.disabled = true; });
    try { await enviar({ acao: 'etapa', id: dados.id, versao: dados.versao, etapa: btn.dataset.etapa, valor }); }
    catch (e) { toast(e.message, false); $$('.stg', tr).forEach(b => { if (b.dataset.etapa !== 'exd') b.disabled = false; }); btn.classList.remove('is-saving'); }
  });

  // Painel lateral da peça
  const drawer = $('[data-peca-drawer]');
  const form = $('[data-peca-form]');
  const STATUS = { pendente: 'Pendente', preparacao: 'Preparação', pintura: 'Pintura', romaneio: 'Romaneio', expedido: 'Expedido' };
  document.addEventListener('click', ev => {
    const alvo = ev.target.closest('[data-abrir]'); if (!alvo || !drawer) return;
    const host = alvo.closest('[data-peca]'); if (!host) return;
    abrirPeca(JSON.parse(host.dataset.peca));
  });
  function abrirPeca(p) {
    form.reset();
    form.id.value = p.id; form.versao.value = p.versao;
    $('[data-pf="titulo"]', form).textContent = (p.tag || 'Peça #' + p.id) + ' — ' + p.descricao;
    $('[data-pf="status-label"]', form).textContent = STATUS[p.status] || 'Peça';
    for (const [k, v] of Object.entries(p.etapas)) {
      const r = form.querySelector(`input[name="etapas[${k}]"][value="${v}"]`); if (r) r.checked = true;
    }
    if (manager) {
      for (const k of ['tag', 'data', 'descricao', 'desenho', 'revisao', 'quantidade', 'peso_unitario', 'avulsas', 'romaneio']) if (form[k]) form[k].value = p[k] ?? '';
      form.responsavel_id.value = p.responsavel_id || '';
    } else {
      const dl = $('[data-pf-ro]', form);
      dl.innerHTML = '';
      [['Material', p.descricao], ['Desenho', [p.desenho, p.revisao].filter(Boolean).join(' ') || '—'], ['Quantidade', p.quantidade],
        ['Peso unitário', Number(p.peso_unitario).toLocaleString('pt-BR') + ' kg'], ['Responsável', p.responsavel || '—'], ['Romaneio', p.romaneio || '—']]
        .forEach(([k, v]) => { const dt = document.createElement('dt'); dt.textContent = k; const dd = document.createElement('dd'); dd.textContent = v; dl.append(dt, dd); });
    }
    $('[data-pf-msg]', form).textContent = '';
    drawer.showModal();
  }
  form?.addEventListener('submit', async ev => {
    ev.preventDefault();
    const btn = form.querySelector('[type=submit]'); btn.disabled = true;
    const dados = { acao: 'salvar' };
    new FormData(form).forEach((v, k) => { dados[k] = v; });
    try {
      const r = await enviar(dados);
      drawer.close(); toast(r.mensagem || 'Salvo.');
      if (!tbody) location.reload(); // quadro: redesenha as colunas
    } catch (e) { $('[data-pf-msg]', form).textContent = e.message; }
    btn.disabled = false;
  });

  filtrar();
})();
