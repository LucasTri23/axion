/* ── AXION — site público ──────────────────────────────────────────
   1) Núcleo (sempre ativo): menu, âncoras, galeria, lightbox,
      conteúdo do painel (api/get-content.php) e formulário
      (api/submit-quote.php). Não depende de GSAP.
   2) Movimento (html.mx-on + GSAP/ScrollTrigger + Lenis): preloader,
      shader WebGL no hero, rolagem horizontal dos serviços, reveals,
      contadores e partículas. Cursor do sistema é mantido.
────────────────────────────────────────────────────────────────── */
(() => {
'use strict';

const html = document.documentElement;
html.classList.remove('no-js');
const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => [...c.querySelectorAll(s)];
const REDUCED = matchMedia('(prefers-reduced-motion: reduce)').matches;
const FINE = matchMedia('(hover: hover) and (pointer: fine)').matches;

let MOTION = html.classList.contains('mx-on') && !!window.gsap && !!window.ScrollTrigger;
if (!MOTION) html.classList.remove('mx-on');

const hooks = { gallery: null, scrollTo: null };

/* =========================================================
   GALERIA — dados
========================================================= */
const SITE = 'img/ax-';
const OLD = 'img/WhatsApp%20Image%202026-05-19%20at%20';
const IMGS = [
  [SITE + 'trelica-guindaste.jpg',       'montagem',   'Içamento de estrutura treliçada'],
  [SITE + 'estrutura-transporte.jpg',    'estruturas', 'Estrutura fabricada em transporte'],
  [SITE + 'plataforma-pantografica.jpg', 'calderaria', 'Plataforma pantográfica'],
  [SITE + 'estrutura-pintada.jpg',       'pintura',    'Estrutura jateada e pintada'],
  [SITE + 'montagem-guindaste.jpg',      'montagem',   'Montagem de estrutura com guindaste'],
  [SITE + 'carreta-equipamento.jpg',     'montagem',   'Equipamento industrial em transporte'],
  [SITE + 'peca-caldeirada.jpg',         'calderaria', 'Peça caldeirada'],
  [SITE + 'equipamento-pintado.jpg',     'pintura',    'Equipamento pintado'],
  [SITE + 'estruturas-metalicas.jpg',    'estruturas', 'Estruturas metálicas para expedição'],
  [SITE + 'conjunto-fabricacao.jpg',     'calderaria', 'Conjunto em fabricação'],
  [SITE + 'pecas-pintadas.jpg',          'pintura',    'Guarda-corpos pintados'],
  [SITE + 'conteiner.jpg',               'montagem',   'Contêiner industrial'],
  [OLD + '21.31.28.jpeg',           'pintura',    'Mesa elevatória — pintura industrial'],
  [OLD + '21.31.28%20%281%29.jpeg', 'estruturas', 'Treliça metálica em fabricação'],
  [OLD + '21.31.29.jpeg',           'calderaria', 'Içamento de silo industrial'],
  [OLD + '21.31.29%20%281%29.jpeg', 'calderaria', 'Silo cônico — montagem'],
  [OLD + '21.31.29%20%282%29.jpeg', 'pintura',    'Plataforma elevatória pintada'],
  [OLD + '21.31.29%20%283%29.jpeg', 'pintura',    'Mesa elevatória industrial'],
  [OLD + '21.31.29%20%284%29.jpeg', 'calderaria', 'Componentes em chapa metálica'],
  [OLD + '21.31.30.jpeg',           'calderaria', 'Duto industrial em chapa'],
  [OLD + '21.31.31.jpeg',           'estruturas', 'Estrutura metálica industrial'],
  [OLD + '21.31.31%20%281%29.jpeg', 'pintura',    'Suportes — pintura anticorrosiva'],
  [OLD + '21.31.32.jpeg',           'pintura',    'Berços de correia transportadora'],
  [OLD + '21.31.32%20%281%29.jpeg', 'pintura',    'Estrutura de correia pintada'],
  [OLD + '21.31.34.jpeg',           'calderaria', 'Caixa de transferência'],
  [OLD + '21.31.34%20%281%29.jpeg', 'estruturas', 'Estruturas pintadas'],
  [OLD + '21.31.34%20%282%29.jpeg', 'pintura',    'Tubulações — pintura epóxi'],
  [OLD + '21.31.34%20%283%29.jpeg', 'estruturas', 'Suportes estruturais pintados'],
  [OLD + '21.31.35.jpeg',           'calderaria', 'Elevador de canecas'],
  [OLD + '21.31.35%20%281%29.jpeg', 'calderaria', 'Grande estrutura em fabricação'],
  [OLD + '21.31.35%20%282%29.jpeg', 'pintura',    'Estrutura industrial pintada'],
  [OLD + '21.31.35%20%283%29.jpeg', 'pintura',    'Tubulações industriais'],
  [OLD + '21.31.35%20%284%29.jpeg', 'calderaria', 'Calha industrial'],
  [OLD + '21.31.36.jpeg',           'calderaria', 'Anel de silo — caldeiraria'],
  [OLD + '21.31.36%20%281%29.jpeg', 'calderaria', 'Flange industrial'],
  [OLD + '21.31.36%20%282%29.jpeg', 'calderaria', 'Tambor industrial'],
  [OLD + '21.31.36%20%283%29.jpeg', 'calderaria', 'Calha de transferência'],
  [OLD + '21.31.37.jpeg',           'pintura',    'Tubulações azuis entregues'],
  [OLD + '21.31.37%20%281%29.jpeg', 'pintura',    'Plataformas e passarelas'],
  [OLD + '21.31.37%20%282%29.jpeg', 'pintura',    'Escadas e passarelas industriais'],
  [OLD + '21.31.37%20%283%29.jpeg', 'estruturas', 'Suporte estrutural industrial'],
];
const CAT = { estruturas: 'Estruturas', montagem: 'Montagem', pintura: 'Jato e pintura', calderaria: 'Caldeiraria' };
const SHAPE = ['w t', '', '', 't', '', 'w', '', 't', '', '', 'w', 't'];
const PAGE = 12;

/* =========================================================
   NAVEGAÇÃO
========================================================= */
function initNav() {
  const nav = $('#nav'), ham = $('#ham'), mnav = $('#mnav');
  const onScroll = () => nav.classList.toggle('scrolled', scrollY > 40);
  onScroll();
  addEventListener('scroll', onScroll, { passive: true });

  const setMenu = open => {
    ham.classList.toggle('open', open);
    mnav.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
    ham.setAttribute('aria-expanded', String(open));
    ham.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
    nav.classList.remove('hide');
  };
  ham.addEventListener('click', () => setMenu(!mnav.classList.contains('open')));
  $$('a', mnav).forEach(a => a.addEventListener('click', () => setMenu(false)));
  addEventListener('keydown', e => { if (e.key === 'Escape' && mnav.classList.contains('open')) setMenu(false); });

  const links = $$('.nav-links a');
  const io = new IntersectionObserver(entries => entries.forEach(e => {
    if (e.isIntersecting) links.forEach(a => a.classList.toggle('active', a.getAttribute('href') === '#' + e.target.id));
  }), { rootMargin: '-45% 0px -50% 0px' });
  links.forEach(a => { const s = $(a.getAttribute('href')); if (s) io.observe(s); });

  // âncoras com compensação do menu fixo (e Lenis, se ativo)
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href^="#"]');
    if (!a) return;
    const href = a.getAttribute('href');
    const target = href.length > 1 && $(href);
    if (!target) return;
    e.preventDefault();
    const offset = target.id === 'hero' ? 0 : -(nav.offsetHeight - 6);
    if (hooks.scrollTo) hooks.scrollTo(target, offset);
    else scrollTo({ top: target.getBoundingClientRect().top + scrollY + offset, behavior: REDUCED ? 'auto' : 'smooth' });
    history.pushState(null, '', href);
  });

  const y = $('#year');
  if (y) y.textContent = new Date().getFullYear();
}

/* =========================================================
   HERO — deck de fotos (troca a cada 5 s)
========================================================= */
function initDeck() {
  const slides = $$('.deck-slide'), bars = $$('.deck-bars i');
  if (slides.length < 2) return;
  let i = 0, timer = null, visible = true;
  const show = n => {
    slides.forEach((s, k) => { s.classList.toggle('on', k === n); s.classList.toggle('out', k === i && k !== n); });
    bars.forEach((b, k) => { b.classList.toggle('on', k === n); b.classList.toggle('done', k < n); });
    setTimeout(() => slides.forEach((s, k) => { if (k !== n) s.classList.remove('out'); }), 1150);
    i = n;
  };
  const tick = () => { if (visible && !document.hidden) show((i + 1) % slides.length); };
  bars[0]?.classList.add('on');
  if (REDUCED) return;
  timer = setInterval(tick, 5000);
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; }).observe($('.hero'));
}

/* =========================================================
   GALERIA + FILTROS
========================================================= */
let filtered = IMGS;
let shown = PAGE;
function renderGallery() {
  const grid = $('#gal-grid');
  const list = filtered.slice(0, shown);
  grid.innerHTML = list.map((img, idx) => `
    <div class="gal-item ${SHAPE[idx % SHAPE.length]}" data-idx="${idx}" tabindex="0" role="button" aria-label="Ver imagem: ${img[2]}">
      <img src="${img[0]}" alt="${img[2]}" loading="lazy">
      <div class="gal-ov"><span class="gal-cat">${CAT[img[1]]}</span><span class="gal-title">${img[2]}</span></div>
      <span class="gal-plus" aria-hidden="true">＋</span>
    </div>`).join('');
  $$('.gal-item', grid).forEach(el => {
    el.addEventListener('click', () => openLB(+el.dataset.idx));
    el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openLB(+el.dataset.idx); } });
  });
  $('.gallery-more').hidden = shown >= filtered.length;
  hooks.gallery?.($$('.gal-item', grid));
}
function initGallery() {
  const btns = $$('.fbtn');
  btns.forEach(b => {
    const f = b.dataset.filter;
    b.querySelector('sup').textContent = f === 'all' ? IMGS.length : IMGS.filter(i => i[1] === f).length;
    b.setAttribute('aria-pressed', String(b.classList.contains('active')));
    b.addEventListener('click', () => {
      if (b.classList.contains('active')) return;
      btns.forEach(x => { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', String(x === b)); });
      filtered = f === 'all' ? IMGS : IMGS.filter(i => i[1] === f);
      shown = PAGE;
      renderGallery();
    });
  });
  $('#gal-more').addEventListener('click', () => { shown = filtered.length; renderGallery(); });
  renderGallery();
}

/* =========================================================
   LIGHTBOX
========================================================= */
const lb = $('#lb'), lbImg = $('#lb-img');
let lbIdx = 0, lastFocus = null;
function openLB(i) {
  lbIdx = i; updateLB();
  lastFocus = document.activeElement;
  lb.classList.add('open');
  document.body.style.overflow = 'hidden';
  $('#lb-close').focus();
}
function closeLB() {
  lb.classList.remove('open');
  document.body.style.overflow = '';
  lastFocus?.focus();
}
function updateLB() {
  lbImg.classList.add('fading');
  setTimeout(() => {
    const it = filtered[lbIdx];
    lbImg.src = it[0]; lbImg.alt = it[2];
    $('#lb-title').textContent = it[2];
    $('#lb-counter').textContent = `${lbIdx + 1} / ${filtered.length}`;
    lbImg.classList.remove('fading');
  }, 180);
}
const stepLB = d => { lbIdx = (lbIdx + d + filtered.length) % filtered.length; updateLB(); };
function initLightbox() {
  $('#lb-close').onclick = closeLB;
  $('#lb-next').onclick = () => stepLB(1);
  $('#lb-prev').onclick = () => stepLB(-1);
  lb.addEventListener('click', e => { if (e.target === lb || e.target.classList.contains('lb-img-wrap')) closeLB(); });
  addEventListener('keydown', e => {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape') closeLB();
    if (e.key === 'ArrowRight') stepLB(1);
    if (e.key === 'ArrowLeft') stepLB(-1);
  });
  let tx = null;
  lb.addEventListener('touchstart', e => { tx = e.changedTouches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', e => {
    if (tx === null) return;
    const dx = e.changedTouches[0].clientX - tx;
    if (Math.abs(dx) > 40) stepLB(dx < 0 ? 1 : -1);
    tx = null;
  }, { passive: true });
}

/* =========================================================
   CONTEÚDO DO PAINEL — contrato com api/get-content.php
========================================================= */
function initContentLoader() {
  const textMap = {
    hero_badge: 'c-hero-badge', hero_l1: 'c-hero-l1', hero_l2: 'c-hero-l2', hero_l3: 'c-hero-l3', hero_sub: 'c-hero-sub',
    kpi1_num: 'c-kpi1n', kpi1_label: 'c-kpi1l', kpi2_num: 'c-kpi2n', kpi2_label: 'c-kpi2l', kpi3_num: 'c-kpi3n', kpi3_label: 'c-kpi3l',
    about_p1: 'c-about-p1', about_p2: 'c-about-p2',
    diff1_title: 'c-diff1t', diff1_text: 'c-diff1p', diff2_title: 'c-diff2t', diff2_text: 'c-diff2p',
    diff3_title: 'c-diff3t', diff3_text: 'c-diff3p', diff4_title: 'c-diff4t', diff4_text: 'c-diff4p',
    diff5_title: 'c-diff5t', diff5_text: 'c-diff5p', diff6_title: 'c-diff6t', diff6_text: 'c-diff6p',
    contact_phone: 'c-contact-phone', contact_email: 'c-contact-email', contact_address: 'c-contact-address', contact_hours: 'c-contact-hours',
  };
  const imgMap = { img_service1: 'c-img-service1', img_service2: 'c-img-service2', img_service3: 'c-img-service3', img_about: 'c-img-about' };

  fetch('/api/get-content.php', { cache: 'force-cache' })
    .then(r => r.ok ? r.json() : null)
    .then(d => {
      if (!d || !d.ok) return;
      const texts = d.texts || {}, images = d.images || {};
      const changed = [];
      for (const [k, id] of Object.entries(textMap)) {
        const el = document.getElementById(id);
        if (texts[k] && el && el.textContent.trim() !== String(texts[k]).trim()) { el.textContent = texts[k]; changed.push(id); }
      }
      if (images.img_hero_bg) $('#c-hero-bg').style.backgroundImage = `url(${images.img_hero_bg})`;
      for (const [k, id] of Object.entries(imgMap)) {
        const el = document.getElementById(id);
        if (images[k] && el) el.src = images[k];
      }
      dispatchEvent(new CustomEvent('axion:content', { detail: changed }));
    })
    .catch(() => {});
}

/* =========================================================
   FORMULÁRIO — contrato com api/submit-quote.php
========================================================= */
function initForm() {
  const form = $('#cform');
  if (!form) return;
  const ts = $('#f-ts'), btn = $('#sendBtn'), status = $('#quote-status');
  const fName = $('#f-name'), fEmail = $('#f-email');
  const label = btn.innerHTML;
  ts.value = Date.now();

  $$('[data-quote-service]').forEach(a => a.addEventListener('click', () => { $('#f-service').value = a.dataset.quoteService; }));

  const setState = (state, msg) => {
    btn.disabled = state === 'loading';
    btn.innerHTML = state === 'loading' ? '<span class="spin" aria-hidden="true"></span><span>Enviando…</span>' : label;
    status.dataset.state = state;
    status.textContent = msg;
  };
  [fName, fEmail].forEach(f => f.addEventListener('input', () => { f.classList.remove('err'); f.removeAttribute('aria-invalid'); }));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (btn.disabled) return;
    const name = fName.value.trim(), email = fEmail.value.trim();
    const badName = !name, badEmail = !email || !fEmail.validity.valid;
    [[fName, badName], [fEmail, badEmail]].forEach(([f, bad]) => {
      f.classList.toggle('err', bad);
      bad ? f.setAttribute('aria-invalid', 'true') : f.removeAttribute('aria-invalid');
    });
    if (badName || badEmail) {
      setState('error', badName ? 'Informe seu nome completo.' : 'Informe um e-mail válido.');
      (badName ? fName : fEmail).focus();
      return;
    }
    setState('loading', 'Enviando sua solicitação…');
    const body = new FormData();
    body.append('name', name);
    body.append('company', $('#f-company').value.trim());
    body.append('email', email);
    body.append('phone', $('#f-phone').value.trim());
    body.append('service', $('#f-service').value);
    body.append('description', $('#f-desc').value.trim());
    body.append('website', $('#f-website').value);
    body.append('form_ts', ts.value);
    try {
      const res = await fetch('/api/submit-quote.php', { method: 'POST', body });
      const data = await res.json();
      if (data.ok) { setState('success', 'Solicitação enviada com sucesso.'); form.reset(); ts.value = Date.now(); }
      else setState('error', data.msg || 'Erro ao enviar. Tente novamente.');
    } catch { setState('error', 'Erro de conexão. Tente novamente.'); }
  });
}

/* spotlight nos cards de diferenciais (efeito de hover, cursor normal) */
function initCardLight() {
  if (!FINE) return;
  $$('.card').forEach(c => c.addEventListener('pointermove', e => {
    const r = c.getBoundingClientRect();
    c.style.setProperty('--x', (e.clientX - r.left) + 'px');
    c.style.setProperty('--y', (e.clientY - r.top) + 'px');
  }));
}

/* =========================================================
   MOVIMENTO
========================================================= */

/* Hero — cena de caldeiraria: treliça metálica em 3D (desenho técnico),
   montada na entrada, com soldagem nos nós (arco, faíscas e cordão
   esfriando). Duas camadas: estrutura atrás, faíscas na frente. */
function initWeld(hero, gsap) {
  const mk = cls => {
    const c = document.createElement('canvas');
    c.className = cls;
    c.setAttribute('aria-hidden', 'true');
    return c;
  };
  const bg = mk('hero-forge'), fg = mk('hero-sparks');
  hero.prepend(bg);
  hero.append(fg);
  const bx = bg.getContext('2d'), fx = fg.getContext('2d');
  const deckEl = $('.deck-frame');
  const rnd = (a, b) => a + Math.random() * (b - a);

  let w = 0, h = 0, small = false, F = 1, ox = 0, oy = 0, k = 1, dpr = 1;
  let deck = null;
  const measureDeck = () => {
    if (!deckEl || getComputedStyle(deckEl).display === 'none') { deck = null; return; }
    const r = deckEl.getBoundingClientRect(), hr = hero.getBoundingClientRect();
    deck = { l: r.left - hr.left - 20, t: r.top - hr.top - 20, r: r.right - hr.left + 20, b: r.bottom - hr.top + 20 };
  };
  function resize() {
    w = hero.clientWidth; h = hero.clientHeight;
    small = w < 768;
    dpr = Math.min(devicePixelRatio || 1, small ? 1.5 : 1.75);
    for (const [c, x] of [[bg, bx], [fg, fx]]) {
      c.width = Math.round(w * dpr); c.height = Math.round(h * dpr);
      x.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    F = small ? w * 1.05 : w * .62;
    ox = small ? w * .5 : w * .6;
    oy = small ? h * .7 : h * .5;
    k = Math.max(.6, Math.min(1.4, w / 1440));
    measureDeck();
  }
  resize();
  addEventListener('resize', resize);

  /* ---------- geometria: treliça em caixa (Pratt) ---------- */
  const N = 12, L = 14, H = 1.7, W = 1.7, FLOOR = -H / 2 - 1.3, D = 11;
  const nodes = [];
  for (let i = 0; i <= N; i++)
    for (const top of [0, 1]) for (const back of [0, 1])
      nodes.push({ x: -L / 2 + i * L / N, y: top ? H / 2 : -H / 2, z: back ? W / 2 : -W / 2, heat: 0, sx: 0, sy: 0, s: 1 });
  const id = (i, top, back) => i * 4 + top * 2 + back;
  const members = [];
  const add = (a, b, kind) => members.push({ a: nodes[a], b: nodes[b], kind });
  for (let i = 0; i <= N; i++) {
    for (const b of [0, 1]) add(id(i, 0, b), id(i, 1, b), 'v');
    for (const t of [0, 1]) add(id(i, t, 0), id(i, t, 1), 'x');
    if (i === N) break;
    for (const t of [0, 1]) for (const b of [0, 1]) add(id(i, t, b), id(i + 1, t, b), 'c');
    for (const b of [0, 1]) i < N / 2 ? add(id(i, 1, b), id(i + 1, 0, b), 'd') : add(id(i, 0, b), id(i + 1, 1, b), 'd');
    add(id(i, 1, i % 2), id(i + 1, 1, 1 - i % 2), 'd');
  }
  members.forEach(m => {
    const mid = (Math.min(m.a.x, m.b.x) + L / 2) / L;
    m.delay = mid * .72 + (m.kind === 'c' ? 0 : m.kind === 'v' ? .06 : .12);
  });

  /* ---------- projeção ---------- */
  let yaw = -.55, pitch = .3, cy = Math.cos(yaw), sy = Math.sin(yaw), cp = Math.cos(pitch), sp = Math.sin(pitch);
  function proj(x, y, z, out) {
    const x1 = x * cy - z * sy, z1 = x * sy + z * cy;
    const y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp;
    const s = F / (z2 + D);
    out[0] = ox + x1 * s; out[1] = oy - y1 * s; out[2] = s; out[3] = z2;
    return out;
  }
  const P = [0, 0, 0, 0], Q = [0, 0, 0, 0];

  /* ---------- solda + faíscas ---------- */
  const sparks = [];
  const weld = { node: null, t: 0, dur: 1, wait: .5, last: null };
  function pickNode() {
    const ok = nodes.filter(n => n !== weld.last &&
      n.sx > (small ? w * .08 : w * .44) && n.sx < w - 30 && n.sy > 90 && n.sy < h - 40 &&
      !(deck && n.sx > deck.l && n.sx < deck.r && n.sy > deck.t && n.sy < deck.b));
    const list = ok.length ? ok : nodes.filter(n => n.sx > 0 && n.sx < w && n.sy > 0 && n.sy < h);
    return list[(Math.random() * list.length) | 0] || null;
  }
  function emit(n, f) {
    const count = Math.round((small ? 3 : 7) * f);
    proj(n.x, FLOOR, n.z, Q);
    for (let i = 0; i < count && sparks.length < 600; i++) {
      const ang = rnd(-Math.PI, 0) + rnd(-.4, .4), sp2 = rnd(1.5, 8.5) * k;
      sparks.push({ x: n.sx + rnd(-2, 2), y: n.sy + rnd(-2, 2), vx: Math.cos(ang) * sp2, vy: Math.sin(ang) * sp2 - rnd(0, 2) * k, life: 0, max: rnd(.5, 1.4), floor: Q[1] });
    }
  }

  const state = { mouse: [.5, .5], target: [.5, .5], scroll: 0, intro: 0 };
  let visible = true, ready = false, buildStart = 0, last = performance.now(), deckT = 0;
  const t0 = last;

  gsap.ticker.add(() => {
    const now = performance.now();
    const dt = Math.min(.05, (now - last) / 1000); last = now;
    if (!visible || document.hidden) return;
    const f = dt * 60, t = (now - t0) / 1000;
    if (state.intro > .01 && !buildStart) buildStart = now;
    const build = buildStart ? (now - buildStart) / 3200 : 0;
    if ((deckT += dt) > .5) { deckT = 0; measureDeck(); }

    state.mouse[0] += (state.target[0] - state.mouse[0]) * .05;
    state.mouse[1] += (state.target[1] - state.mouse[1]) * .05;
    yaw = -.55 + Math.sin(t * .08) * .16 + (state.mouse[0] - .5) * .35 + state.scroll * .5;
    pitch = .3 + (state.mouse[1] - .5) * .16 + state.scroll * .15;
    cy = Math.cos(yaw); sy = Math.sin(yaw); cp = Math.cos(pitch); sp = Math.sin(pitch);
    const fade = 1 - state.scroll * .7;

    for (const n of nodes) { proj(n.x, n.y, n.z, P); n.sx = P[0]; n.sy = P[1]; n.s = P[2]; n.d = P[3]; }

    /* fundo */
    bx.globalCompositeOperation = 'source-over';
    bx.globalAlpha = 1;
    const g = bx.createLinearGradient(0, 0, 0, h);
    g.addColorStop(0, '#061A36'); g.addColorStop(1, '#04101F');
    bx.fillStyle = g; bx.fillRect(0, 0, w, h);
    bx.globalAlpha = fade;

    // piso em grade (perspectiva)
    bx.lineWidth = 1;
    for (let i = -14; i <= 14; i++) {
      proj(i, FLOOR, -9, P); proj(i, FLOOR, 9, Q);
      bx.strokeStyle = `rgba(14,165,246,${i % 5 ? .05 : .11})`;
      bx.beginPath(); bx.moveTo(P[0], P[1]); bx.lineTo(Q[0], Q[1]); bx.stroke();
    }
    for (let j = -9; j <= 9; j++) {
      proj(-14, FLOOR, j, P); proj(14, FLOOR, j, Q);
      const a = Math.max(0, .1 - (P[3] + Q[3]) / 2 * .008);
      bx.strokeStyle = `rgba(14,165,246,${j % 5 ? a * .6 : a * 1.4})`;
      bx.beginPath(); bx.moveTo(P[0], P[1]); bx.lineTo(Q[0], Q[1]); bx.stroke();
    }

    // luz do arco no ambiente
    const wn = weld.node;
    let flick = 0;
    if (wn) {
      flick = .55 + Math.random() * .45;
      const r = wn.s * 3.2;
      const lg = bx.createRadialGradient(wn.sx, wn.sy, 0, wn.sx, wn.sy, r);
      lg.addColorStop(0, `rgba(160,210,255,${.22 * flick})`);
      lg.addColorStop(.35, `rgba(255,140,40,${.08 * flick})`);
      lg.addColorStop(1, 'rgba(255,120,0,0)');
      bx.fillStyle = lg; bx.fillRect(wn.sx - r, wn.sy - r, r * 2, r * 2);
    }

    // barras (de trás para frente)
    members.sort((m1, m2) => (m2.a.d + m2.b.d) - (m1.a.d + m1.b.d));
    bx.lineCap = 'round';
    for (const m of members) {
      const p = Math.max(0, Math.min(1, (build - m.delay) / .22));
      if (p <= 0) continue;
      const depth = (m.a.d + m.b.d) / 2;
      const near = Math.max(0, Math.min(1, (6 - depth) / 12 + .5));
      const s = (m.a.s + m.b.s) / 2;
      const x2 = m.a.sx + (m.b.sx - m.a.sx) * p, y2 = m.a.sy + (m.b.sy - m.a.sy) * p;
      let lit = 0;
      if (wn) {
        const dx = (m.a.sx + m.b.sx) / 2 - wn.sx, dy = (m.a.sy + m.b.sy) / 2 - wn.sy;
        lit = Math.max(0, 1 - Math.hypot(dx, dy) / (wn.s * 2.6)) * flick;
      }
      const thick = s * (m.kind === 'c' ? .05 : .03);
      // corpo do perfil
      bx.strokeStyle = `rgba(${18 + lit * 120 | 0},${42 + lit * 90 | 0},${74 + lit * 60 | 0},${.55 + near * .4})`;
      bx.lineWidth = Math.max(1, thick);
      bx.beginPath(); bx.moveTo(m.a.sx, m.a.sy); bx.lineTo(x2, y2); bx.stroke();
      // aresta iluminada (desenho técnico)
      bx.strokeStyle = `rgba(${120 + lit * 135 | 0},${185 + lit * 40 | 0},${235},${.28 + near * .42 + lit * .3})`;
      bx.lineWidth = Math.max(.9, thick * .32);
      bx.beginPath(); bx.moveTo(m.a.sx, m.a.sy - thick * .3); bx.lineTo(x2, y2 - thick * .3); bx.stroke();
      if (p < 1) {
        bx.fillStyle = 'rgba(120,210,255,.9)';
        bx.beginPath(); bx.arc(x2, y2, 2.2, 0, 6.283); bx.fill();
      }
    }

    // nós / chapas de ligação e cordão quente
    bx.globalCompositeOperation = 'lighter';
    for (const n of nodes) {
      n.heat = Math.max(0, n.heat - dt / 4);
      if (n.heat <= 0) continue;
      const hh = n.heat, r = n.s * (.18 + hh * .25);
      const col = hh > .75 ? '255,235,190' : hh > .45 ? '255,170,60' : '230,80,20';
      const hg = bx.createRadialGradient(n.sx, n.sy, 0, n.sx, n.sy, r);
      hg.addColorStop(0, `rgba(${col},${Math.min(1, hh * 1.2)})`);
      hg.addColorStop(1, `rgba(${col},0)`);
      bx.fillStyle = hg; bx.fillRect(n.sx - r, n.sy - r, r * 2, r * 2);
    }

    /* controle da soldagem */
    if (build > 1) {
      if (!weld.node) {
        weld.wait -= dt;
        if (weld.wait <= 0) { weld.node = pickNode(); weld.t = 0; weld.dur = rnd(1.1, 2); }
      } else {
        weld.t += dt;
        weld.node.heat = 1;
        if (Math.random() > .08) emit(weld.node, f);
        if (weld.t > weld.dur) { weld.last = weld.node; weld.node = null; weld.wait = rnd(.35, 1.1); }
      }
    }

    /* faíscas (camada da frente) */
    fx.clearRect(0, 0, w, h);
    fx.globalCompositeOperation = 'lighter';
    fx.globalAlpha = fade;
    fx.lineCap = 'round';
    for (let i = sparks.length - 1; i >= 0; i--) {
      const s = sparks[i];
      s.life += dt;
      if (s.life > s.max) { sparks.splice(i, 1); continue; }
      s.vy += .22 * k * f; s.vx *= Math.pow(.985, f); s.vy *= Math.pow(.99, f);
      s.x += s.vx * f; s.y += s.vy * f;
      if (s.y > s.floor && s.vy > 0) { s.y = s.floor; s.vy *= -.32; s.vx *= .6; }
      const a = 1 - s.life / s.max;
      fx.strokeStyle = a > .6 ? `rgba(255,245,215,${a})` : `rgba(255,${120 + a * 150 | 0},30,${a})`;
      fx.lineWidth = 1.1 + a * 1.1;
      fx.beginPath(); fx.moveTo(s.x, s.y); fx.lineTo(s.x - s.vx * 1.6, s.y - s.vy * 1.6); fx.stroke();
    }
    if (wn) {
      const r = wn.s * (.5 + flick * .35);
      const cg = fx.createRadialGradient(wn.sx, wn.sy, 0, wn.sx, wn.sy, r);
      cg.addColorStop(0, 'rgba(255,255,255,1)');
      cg.addColorStop(.12, `rgba(200,230,255,${.9 * flick})`);
      cg.addColorStop(.4, `rgba(90,170,255,${.25 * flick})`);
      cg.addColorStop(1, 'rgba(60,140,255,0)');
      fx.fillStyle = cg; fx.fillRect(wn.sx - r, wn.sy - r, r * 2, r * 2);
    }

    if (!ready) { ready = true; bg.classList.add('ready'); }
  });

  new IntersectionObserver(([e]) => { visible = e.isIntersecting; }).observe(hero);
  hero.addEventListener('pointermove', e => {
    const r = hero.getBoundingClientRect();
    state.target[0] = (e.clientX - r.left) / r.width;
    state.target[1] = (e.clientY - r.top) / r.height;
  }, { passive: true });
  return state;
}

function initMotion() {
  const gsap = window.gsap, ST = window.ScrollTrigger;
  gsap.registerPlugin(ST);
  ST.config({ ignoreMobileResize: true });
  const once = (trigger, start = 'top 85%') => ({ trigger, start, once: true });

  /* ---------- utilitários ---------- */
  // divide em palavras com máscara; elementos filhos (ex.: <em>) viram uma unidade
  function splitWords(el) {
    const units = [];
    const wrap = node => {
      const w = document.createElement('span'); w.className = 'sw';
      const inner = document.createElement('span');
      w.append(inner); inner.append(node); units.push(inner); return w;
    };
    [...el.childNodes].forEach(n => {
      if (n.nodeType === 1) { const ph = document.createComment(''); n.replaceWith(ph); ph.replaceWith(wrap(n)); return; }
      if (n.nodeType !== 3) return;
      const frag = document.createDocumentFragment();
      n.textContent.split(/(\s+)/).forEach(part => {
        if (!part) return;
        if (/^\s+$/.test(part)) frag.append(' ');
        else frag.append(wrap(document.createTextNode(part)));
      });
      n.replaceWith(frag);
    });
    return units;
  }
  // contador: zera já e devolve a função que anima até o valor original
  function counter(el, dur = 2) {
    const raw = el.textContent.trim();
    const m = raw.match(/^(\D*)([\d.,]+)(.*)$/);
    if (!m) return () => {};
    const target = parseFloat(m[2].replace(/\./g, '').replace(',', '.'));
    if (!isFinite(target)) return () => {};
    const sep = /\d\.\d{3}/.test(m[2]);
    const fmt = v => m[1] + (sep ? Math.round(v).toLocaleString('pt-BR') : Math.round(v)) + m[3];
    let last = fmt(0);
    el.textContent = last;
    return (delay = 0) => {
      const o = { v: 0 };
      gsap.to(o, {
        v: target, duration: dur, delay, ease: 'power3.out',
        onUpdate() { if (el.textContent !== last) { this.kill(); return; } last = fmt(o.v); el.textContent = last; },
        onComplete() { if (el.textContent === last) el.textContent = raw; },
      });
    };
  }

  /* ---------- Lenis ---------- */
  let lenis = null;
  if (window.Lenis) {
    lenis = new Lenis({ duration: 1.15, easing: t => Math.min(1, 1.001 - Math.pow(2, -10 * t)) });
    lenis.on('scroll', ST.update);
    gsap.ticker.add(t => lenis.raf(t * 1000));
    gsap.ticker.lagSmoothing(0);
    hooks.scrollTo = (target, offset) => lenis.scrollTo(target, { offset, duration: 1.5 });
    const sync = () => ($('#lb').classList.contains('open') || $('#mnav').classList.contains('open')) ? lenis.stop() : lenis.start();
    const mo = new MutationObserver(sync);
    ['#lb', '#mnav'].forEach(s => mo.observe($(s), { attributes: true, attributeFilter: ['class'] }));
  } else {
    hooks.scrollTo = null;
  }

  /* ---------- barra de progresso + menu que se esconde ---------- */
  gsap.to('.progress', { scaleX: 1, ease: 'none', scrollTrigger: { start: 0, end: 'max', scrub: .3 } });
  const nav = $('#nav');
  ST.create({
    start: 0, end: 'max',
    onUpdate: s => nav.classList.toggle('hide', s.direction === 1 && s.scroll() > innerHeight * .9 && !$('#mnav').classList.contains('open')),
  });

  /* ---------- HERO ---------- */
  const hero = $('.hero');
  const forge = initWeld(hero, gsap);
  const lines = $$('.hero-title .ln > span');
  const heroBits = ['.hero .eyebrow', '.hero-sub', '.hero-actions > *'].flatMap(s => $$(s));
  const kpis = $$('.kpi');
  gsap.set($$('.hero-title .ln'), { overflow: 'hidden', paddingBottom: '.06em', marginBottom: '-.06em' });
  gsap.set(lines, { display: 'inline-block', yPercent: 115, rotate: 4, transformOrigin: '0 100%' });
  gsap.set(heroBits, { y: 30, opacity: 0 });
  gsap.set(kpis, { y: 30, opacity: 0 });
  gsap.set('.deck-frame', { clipPath: 'polygon(16% 0,16% 0,0 100%,0 100%)' });
  gsap.set('.deck-stripe.o', { yPercent: -160, opacity: 0 });
  gsap.set('.deck-stripe.b', { yPercent: 160, opacity: 0 });
  gsap.set('.deck-bars, .scroll-cue', { opacity: 0 });
  gsap.set('.nav', { yPercent: -100 });

  function playHero() {
    const runKpis = $$('.kpi strong').map(el => counter(el, 2.2));
    const tl = gsap.timeline({ defaults: { ease: 'expo.out' } });
    if (forge) tl.to(forge, { intro: 1, duration: 2.4, ease: 'power2.out' }, 0);
    tl.to('.nav', { yPercent: 0, duration: 1.1 }, .2)
      .to(lines, { yPercent: 0, rotate: 0, duration: 1.4, stagger: .12 }, .15)
      .to(heroBits, { y: 0, opacity: 1, duration: 1.1, stagger: .07 }, .55)
      .to('.deck-frame', { clipPath: 'polygon(16% 0,100% 0,84% 100%,0 100%)', duration: 1.6, ease: 'expo.inOut' }, .3)
      .to('.deck-stripe', { yPercent: 0, opacity: 1, duration: 1.3, stagger: .1 }, .9)
      .to(kpis, { y: 0, opacity: 1, duration: 1, stagger: .1, onStart: () => runKpis.forEach((r, i) => r(i * .1)) }, .9)
      .to('.deck-bars, .scroll-cue', { opacity: 1, duration: .8 }, 1.4)
      .add(() => { gsap.set($$('.hero-title .ln'), { clearProps: 'all' }); gsap.set('.nav', { clearProps: 'transform' }); });
  }

  // saída do hero ao rolar
  gsap.timeline({ scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: true } })
    .to('.hero-copy', { yPercent: -18, opacity: .2, ease: 'none' }, 0)
    .to('.hero-deck', { yPercent: 12, scale: .94, ease: 'none' }, 0)
    .to('.hero-kpis', { y: -40, opacity: 0, ease: 'none' }, 0)
    .to(forge || {}, { scroll: 1, ease: 'none' }, 0);

  // leve parallax do deck com o mouse
  if (FINE) {
    gsap.set('.deck-frame', { transformPerspective: 1100 });
    const rx = gsap.quickTo('.deck-frame', 'rotationX', { duration: .9, ease: 'power3' });
    const ry = gsap.quickTo('.deck-frame', 'rotationY', { duration: .9, ease: 'power3' });
    const sx = gsap.quickTo('.deck-stripe.o', 'x', { duration: 1.2, ease: 'power3' });
    const sb = gsap.quickTo('.deck-stripe.b', 'x', { duration: 1.2, ease: 'power3' });
    hero.addEventListener('pointermove', e => {
      const x = e.clientX / innerWidth - .5, y = e.clientY / innerHeight - .5;
      ry(x * 8); rx(-y * 6); sx(x * -30); sb(x * 30);
    }, { passive: true });
  }

  /* ---------- faixa (ticker) ---------- */
  $$('.ticker-row').forEach((row, i) => {
    const track = $('.ticker-track', row);
    track.append(...[...track.children].map(n => n.cloneNode(true)));
    const dir = i ? 1 : -1;
    const tw = gsap.fromTo(track, { xPercent: dir < 0 ? 0 : -50 }, { xPercent: dir < 0 ? -50 : 0, duration: 32, ease: 'none', repeat: -1 });
    tw.totalTime(tw.duration() * 400); // margem para poder tocar ao contrário
    // acelera com a velocidade da rolagem e inverte ao rolar para cima
    let target = 1, cur = 1, sign = 1;
    ST.create({
      start: 0, end: 'max',
      onUpdate: s => { sign = s.direction === -1 ? -1 : 1; target = sign * (1 + Math.min(Math.abs(s.getVelocity()) / 250, 6)); },
    });
    gsap.ticker.add(() => {
      cur += (target - cur) * .1;
      target += (sign - target) * .04;
      tw.timeScale(cur);
    });
  });

  /* ---------- títulos e eyebrows ---------- */
  $$('.title, .cta-title .ln').forEach(t => {
    const units = splitWords(t);
    gsap.set(units, { yPercent: 110, rotate: 3, transformOrigin: '0 100%' });
    ST.create({ ...once(t, 'top 88%'), onEnter: () => gsap.to(units, { yPercent: 0, rotate: 0, duration: 1.2, stagger: .06, ease: 'expo.out' }) });
  });
  $$('.eyebrow').filter(e => !e.closest('.hero')).forEach(e => {
    gsap.from(e, { x: -24, opacity: 0, duration: 1, ease: 'expo.out', scrollTrigger: once(e, 'top 90%') });
  });

  /* ---------- revelação de imagens + parallax ---------- */
  $$('.img-reveal').forEach(box => {
    const img = $('img', box);
    const c1 = document.createElement('i'), c2 = document.createElement('i');
    c1.className = 'rv-cover o'; c2.className = 'rv-cover n';
    box.append(c1, c2);
    gsap.timeline({ scrollTrigger: once(box, 'top 82%') })
      .to(c2, { scaleX: 0, transformOrigin: '100% 50%', duration: 1.1, ease: 'expo.inOut' }, 0)
      .to(c1, { scaleX: 0, transformOrigin: '100% 50%', duration: 1.1, ease: 'expo.inOut' }, .18)
      .from(img, { scale: 1.45, duration: 1.8, ease: 'expo.out' }, .2);
  });
  $$('[data-parallax] img').forEach(img => {
    gsap.fromTo(img, { yPercent: -7 }, { yPercent: 7, ease: 'none', scrollTrigger: { trigger: img.parentElement, start: 'top bottom', end: 'bottom top', scrub: true } });
  });

  /* ---------- quem somos ---------- */
  let leadST = null;
  function splitLead() {
    const p = $('#c-about-p1');
    leadST?.kill();
    const KEY = /^(axion|fabrica|montag|jatea|pintura|obras|civis|sider|ciment|minera|aliment|energia)/i;
    const text = p.textContent;
    p.textContent = '';
    const words = text.split(/(\s+)/).filter(Boolean).map(w => {
      if (/^\s+$/.test(w)) { p.append(w); return null; }
      const s = document.createElement('span');
      s.className = 'wd' + (KEY.test(w) ? ' key' : '');
      s.textContent = w; p.append(s); return s;
    }).filter(Boolean);
    leadST = ST.create({
      trigger: p, start: 'top 82%', end: 'bottom 50%', scrub: true,
      onUpdate: s => { const n = s.progress * words.length * 1.05; words.forEach((w, i) => w.classList.toggle('on', i < n)); },
    });
  }
  splitLead();
  addEventListener('axion:content', e => { if (e.detail.includes('c-about-p1')) { splitLead(); ST.refresh(); } });

  const chipCount = counter($('.about-chip [data-count]'), 1.6);
  gsap.from('.about-chip', { x: 60, opacity: 0, duration: 1.2, ease: 'expo.out', scrollTrigger: { ...once('.about-chip', 'top 92%'), onEnter: () => chipCount(.2) } });
  gsap.from('#c-about-p2', { y: 30, opacity: 0, duration: 1, ease: 'expo.out', scrollTrigger: once('#c-about-p2') });
  gsap.from('.segments li', { y: 40, opacity: 0, duration: .9, stagger: .07, ease: 'expo.out', scrollTrigger: once('.segments', 'top 90%') });

  /* ---------- serviços: rolagem horizontal ---------- */
  const svcSec = $('#servicos'), track = $('.services-track'), panels = $$('.svc');
  const now = $('.sc-now');
  const mm = gsap.matchMedia();
  // carrossel com setas / arrastar / teclado — a página continua rolando normalmente
  mm.add('(min-width: 1101px)', () => {
    svcSec.classList.add('is-slider');
    const prev = $('#svc-prev'), next = $('#svc-next'), bar = $('.services-bar i');
    const last = panels.length - 1;
    const ac = new AbortController(), sig = { signal: ac.signal };
    let idx = 0;
    const offsetOf = i => panels[i].offsetLeft - panels[0].offsetLeft;
    const reveal = p => {
      gsap.fromTo($('.svc-media > img', p), { scale: 1.15 }, { scale: 1, duration: 1.4, ease: 'expo.out' });
      gsap.fromTo($$('.svc-body > *', p), { x: 70, opacity: 0 }, { x: 0, opacity: 1, duration: 1, stagger: .06, ease: 'expo.out', delay: .1 });
      gsap.fromTo($$('.svc-thumbs img', p), { y: 50, opacity: 0, rotate: 6 }, { y: 0, opacity: 1, rotate: 0, duration: .9, stagger: .1, ease: 'expo.out', delay: .3 });
    };
    const go = (i, animate = true) => {
      i = Math.max(0, Math.min(last, i));
      const changed = i !== idx;
      idx = i;
      gsap.to(track, { x: -offsetOf(i), duration: animate ? 1.1 : 0, ease: 'expo.out', overwrite: true });
      panels.forEach((p, k) => p.classList.toggle('on', k === i));
      now.textContent = String(i + 1).padStart(2, '0');
      prev.disabled = i === 0;
      next.disabled = i === last;
      bar.style.transform = `scaleX(${(i + 1) / panels.length})`;
      if (changed && animate) reveal(panels[i]);
    };
    go(0, false);

    // entrada do primeiro serviço ao chegar na seção
    const p0 = panels[0];
    gsap.timeline({ scrollTrigger: once(p0, 'top 75%') })
      .from($('.svc-media > img', p0), { clipPath: 'polygon(8% 0,8% 0,0 100%,0 100%)', duration: 1.4, ease: 'expo.inOut' }, 0)
      .from($('.svc-media > img', p0), { scale: 1.3, duration: 1.8, ease: 'expo.out' }, .1)
      .from($$('.svc-body > *', p0), { x: 80, opacity: 0, duration: 1.1, stagger: .07, ease: 'expo.out' }, .3)
      .from($$('.svc-thumbs img', p0), { y: 60, opacity: 0, rotate: 6, duration: 1, stagger: .1, ease: 'expo.out' }, .6);

    prev.addEventListener('click', () => go(idx - 1), sig);
    next.addEventListener('click', () => go(idx + 1), sig);
    panels.forEach((p, k) => p.addEventListener('click', e => { if (k !== idx) { e.preventDefault(); go(k); } }, sig));
    svcSec.addEventListener('keydown', e => {
      if (e.key === 'ArrowRight') { e.preventDefault(); go(idx + 1); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); go(idx - 1); }
    }, sig);

    // arrastar com mouse ou dedo
    let startX = null, startTx = 0, moved = false;
    track.addEventListener('pointerdown', e => {
      if (e.button !== 0) return;
      startX = e.clientX; startTx = gsap.getProperty(track, 'x'); moved = false;
    }, sig);
    addEventListener('pointermove', e => {
      if (startX === null) return;
      const dx = e.clientX - startX;
      if (!moved && Math.abs(dx) > 8) { moved = true; track.classList.add('dragging'); }
      if (!moved) return;
      const edge = (idx === 0 && dx > 0) || (idx === last && dx < 0);
      gsap.set(track, { x: startTx + dx * (edge ? .3 : 1) });
    }, sig);
    addEventListener('pointerup', e => {
      if (startX === null) return;
      const dx = e.clientX - startX;
      startX = null;
      track.classList.remove('dragging');
      if (moved) go(Math.abs(dx) > 70 ? idx + (dx < 0 ? 1 : -1) : idx);
    }, sig);
    track.addEventListener('click', e => { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, { capture: true, signal: ac.signal });

    // gesto horizontal no trackpad
    let wheelLock = 0;
    track.addEventListener('wheel', e => {
      if (Math.abs(e.deltaX) < Math.abs(e.deltaY) || Math.abs(e.deltaX) < 25) return;
      e.preventDefault();
      if (performance.now() < wheelLock) return;
      wheelLock = performance.now() + 700;
      go(idx + (e.deltaX > 0 ? 1 : -1));
    }, { passive: false, signal: ac.signal });

    addEventListener('resize', () => go(idx, false), sig);

    return () => {
      ac.abort();
      svcSec.classList.remove('is-slider');
      panels.forEach(p => p.classList.remove('on'));
      gsap.set(track, { clearProps: 'transform' });
    };
  });
  mm.add('(max-width: 1100px)', () => {
    panels.forEach(p => {
      gsap.timeline({ scrollTrigger: once(p, 'top 80%') })
        .from($('.svc-media > img', p), { clipPath: 'polygon(8% 0,8% 0,0 100%,0 100%)', duration: 1.3, ease: 'expo.inOut' })
        .from($$('.svc-body > *', p), { y: 40, opacity: 0, duration: 1, stagger: .06, ease: 'expo.out' }, .3)
        .from($$('.svc-thumbs img', p), { y: 40, opacity: 0, duration: .9, stagger: .1, ease: 'expo.out' }, .5);
    });
  });

  /* ---------- estrutura ---------- */
  const areaRuns = $$('.area [data-count]').map(el => counter(el, 2.4));
  gsap.set('.area-bar i', { scaleX: 0 });
  ST.create({
    ...once('.area', 'top 75%'),
    onEnter: () => {
      areaRuns.forEach((r, i) => r(i ? .3 + i * .15 : 0));
      gsap.to('.area-bar i', { scaleX: 1, duration: 1.6, stagger: .18, ease: 'expo.inOut' });
      gsap.from('.ast', { y: 30, opacity: 0, duration: 1, stagger: .12, ease: 'expo.out', delay: .4 });
    },
  });
  gsap.from('.sp figcaption', { xPercent: -100, duration: 1, ease: 'expo.out', stagger: .15, scrollTrigger: once('.structure-photos', 'top 70%') });

  /* ---------- processo ---------- */
  gsap.fromTo('.big-word', { xPercent: 5 }, { xPercent: -35, ease: 'none', scrollTrigger: { trigger: '.process', start: 'top bottom', end: 'bottom top', scrub: true } });
  const steps = $$('.step');
  gsap.from(steps, { y: 50, opacity: 0, duration: 1, stagger: .08, ease: 'expo.out', scrollTrigger: once('.steps', 'top 85%') });
  mm.add('(min-width: 1101px)', () => {
    const line = $('.steps-line');
    const place = () => { line.style.top = ($('.steps').offsetTop + 16) + 'px'; };
    place();
    gsap.fromTo('.steps-line i', { scaleX: 0 }, {
      scaleX: 1, ease: 'none',
      scrollTrigger: {
        trigger: '.steps', start: 'top 75%', end: 'bottom 45%', scrub: true, onRefresh: place,
        onUpdate: s => steps.forEach((st, i) => st.classList.toggle('on', s.progress * steps.length > i + .2)),
      },
    });
  });
  mm.add('(max-width: 1100px)', () => {
    steps.forEach(st => ST.create({ ...once(st, 'top 80%'), onEnter: () => st.classList.add('on') }));
  });

  /* ---------- galeria ---------- */
  let galTriggers = [];
  hooks.gallery = items => {
    galTriggers.forEach(t => t.kill());
    gsap.set(items, { clipPath: 'inset(100% 0% 0% 0%)', y: 50 });
    galTriggers = ST.batch(items, {
      start: 'top 94%', once: true,
      onEnter: b => gsap.to(b, { clipPath: 'inset(0% 0% 0% 0%)', y: 0, duration: 1.2, stagger: .08, ease: 'expo.out' }),
    });
    requestAnimationFrame(() => ST.refresh());
  };
  gsap.from('.fbtn', { y: 20, opacity: 0, duration: .8, stagger: .05, ease: 'expo.out', scrollTrigger: once('.filters', 'top 90%') });

  /* ---------- diferenciais ---------- */
  gsap.from('.diff-side > p', { y: 30, opacity: 0, duration: 1, ease: 'expo.out', scrollTrigger: once('.diff-side > p') });
  ST.batch('.card', {
    start: 'top 88%', once: true,
    onEnter: b => gsap.from(b, { y: 80, opacity: 0, rotateX: -20, transformPerspective: 900, transformOrigin: '50% 0', duration: 1.2, stagger: .1, ease: 'expo.out' }),
  });

  /* ---------- liderança ---------- */
  gsap.timeline({ scrollTrigger: once('.lead-photo', 'top 78%') })
    .from('.lead-photo', { clipPath: 'polygon(0 100%,100% 100%,100% 100%,88% 100%,0 100%)', duration: 1.4, ease: 'expo.inOut' })
    .from('.lead-stripe.o', { yPercent: -120, duration: 1.2, ease: 'expo.out' }, .4)
    .from('.lead-stripe.b', { yPercent: 120, duration: 1.2, ease: 'expo.out' }, .5)
    .from('.lead-photo img', { y: 80, opacity: 0, duration: 1.3, ease: 'expo.out' }, .6);
  gsap.from('.lead-copy > p, .values li', { y: 30, opacity: 0, duration: 1, stagger: .07, ease: 'expo.out', scrollTrigger: once('.lead-copy > p') });

  /* ---------- contato ---------- */
  gsap.from('.contact-info > p, .contact-list > div, .contact-info .mini-title, .team li', { y: 30, opacity: 0, duration: 1, stagger: .06, ease: 'expo.out', scrollTrigger: once('.contact-info > p') });
  gsap.from('.form-card', { y: 90, opacity: 0, duration: 1.4, ease: 'expo.out', scrollTrigger: once('.form-card', 'top 90%') });
  gsap.from('.location-card', { x: -60, opacity: 0, duration: 1.2, ease: 'expo.out', scrollTrigger: once('.location', 'top 75%') });

  /* ---------- CTA ---------- */
  gsap.fromTo('.cta-bg', { yPercent: -8 }, { yPercent: 8, ease: 'none', scrollTrigger: { trigger: '.cta', start: 'top bottom', end: 'bottom top', scrub: true } });
  gsap.from('.cta .btn', { y: 30, opacity: 0, duration: 1, ease: 'expo.out', scrollTrigger: once('.cta .btn', 'top 95%') });
  embers($('.cta'), gsap);

  /* ---------- rodapé ---------- */
  gsap.fromTo('.footer-word', { yPercent: 55, opacity: 0 }, { yPercent: 0, opacity: 1, ease: 'none', scrollTrigger: { trigger: '.footer', start: 'top bottom', end: 'bottom bottom', scrub: true } });

  addEventListener('load', () => ST.refresh());
  document.fonts?.ready.then(() => ST.refresh());

  return playHero;
}

/* faíscas subindo no CTA final */
function embers(section, gsap) {
  const c = document.createElement('canvas');
  c.className = 'cta-embers';
  c.setAttribute('aria-hidden', 'true');
  section.prepend(c);
  const ctx = c.getContext('2d');
  let w = 0, h = 0, visible = false;
  const dpr = Math.min(devicePixelRatio || 1, 2);
  const N = innerWidth < 768 ? 40 : 90;
  const P = [];
  const spawn = (p, initial) => {
    p.x = Math.random() * w; p.y = initial ? Math.random() * h : h + 10;
    p.vx = (Math.random() - .5) * .4; p.vy = -(.4 + Math.random() * 1.4);
    p.r = .6 + Math.random() * 2.2; p.life = 0; p.max = 200 + Math.random() * 300; p.ph = Math.random() * 6.28;
    return p;
  };
  const size = () => {
    w = c.clientWidth; h = c.clientHeight;
    c.width = w * dpr; c.height = h * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  };
  size(); addEventListener('resize', size);
  for (let i = 0; i < N; i++) P.push(spawn({}, true));
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; }).observe(section);
  gsap.ticker.add(() => {
    if (!visible) return;
    ctx.clearRect(0, 0, w, h);
    ctx.globalCompositeOperation = 'lighter';
    for (const p of P) {
      p.life++; p.ph += .05;
      p.x += p.vx + Math.sin(p.ph) * .3; p.y += p.vy;
      const a = Math.sin(Math.min(1, p.life / p.max) * Math.PI);
      if (p.life > p.max || p.y < -10) spawn(p, false);
      const g = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.r * 4);
      g.addColorStop(0, `rgba(255,190,110,${a * .9})`);
      g.addColorStop(.4, `rgba(255,134,1,${a * .45})`);
      g.addColorStop(1, 'rgba(255,90,0,0)');
      ctx.fillStyle = g;
      ctx.fillRect(p.x - p.r * 4, p.y - p.r * 4, p.r * 8, p.r * 8);
    }
  });
}

/* preloader: rápido em visitas repetidas na mesma aba */
function runLoader(onOpen) {
  const gsap = window.gsap;
  const loader = $('.loader');
  if (!loader) { onOpen(); return; }
  const seen = sessionStorage.getItem('ax-seen');
  try { sessionStorage.setItem('ax-seen', '1'); } catch {}
  const pct = $('.loader-pct'), meter = $('.loader-meter i');
  const o = { v: 0 };
  const done = () => { loader.remove(); };
  const tl = gsap.timeline({ onComplete: done });
  if (seen) {
    tl.set('.loader-core', { opacity: 0 })
      .to('.loader-panel.l', { xPercent: -100, duration: .9, ease: 'expo.inOut' }, .05)
      .to('.loader-panel.r', { xPercent: 100, duration: .9, ease: 'expo.inOut' }, .05)
      .add(onOpen, .25);
    return;
  }
  tl.from('.loader-mark path', { scale: 0, rotate: -40, opacity: 0, transformOrigin: '50% 50%', duration: .9, stagger: .09, ease: 'back.out(1.8)' })
    .from('.loader-word', { y: 20, opacity: 0, letterSpacing: '.6em', duration: 1, ease: 'expo.out' }, .3)
    .from('.loader-meter, .loader-pct', { opacity: 0, duration: .4 }, .4)
    .to(o, { v: 100, duration: 1.4, ease: 'power2.inOut', onUpdate: () => { pct.textContent = String(Math.round(o.v)).padStart(3, '0'); meter.style.transform = `scaleX(${o.v / 100})`; } }, .4)
    .to('.loader-core', { y: -30, opacity: 0, duration: .6, ease: 'power3.in' }, '+=.1')
    .to('.loader-panel.l', { xPercent: -100, duration: 1.1, ease: 'expo.inOut' }, '-=.15')
    .to('.loader-panel.r', { xPercent: 100, duration: 1.1, ease: 'expo.inOut' }, '<')
    .add(onOpen, '<+=.2');
}

/* =========================================================
   BOOT
========================================================= */
initNav();
initDeck();
initLightbox();
initForm();
initCardLight();

let playHero = null;
if (MOTION) {
  const ctx = gsap.context(() => {});
  try { ctx.add(() => { playHero = initMotion(); }); }
  catch (err) {
    console.warn('[axion] motion off:', err);
    ctx.revert(); // desfaz estados iniciais escondidos
    MOTION = false; hooks.gallery = null; hooks.scrollTo = null;
    html.classList.remove('mx-on'); $('.loader')?.remove();
  }
}
initGallery();
initContentLoader();
if (MOTION && playHero) runLoader(playHero);
else $('.loader')?.remove();
})();
