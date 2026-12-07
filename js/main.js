/* ── AXION — JavaScript principal ──────────────────────────────────
   Organizado em funções init*() independentes. GSAP/ScrollTrigger
   são progressivos: se o CDN falhar, o site continua 100% funcional
   (conteúdo, galeria, filtros, lightbox e formulário não dependem deles).
────────────────────────────────────────────────────────────────── */

document.documentElement.classList.remove('no-js');

const HAS_GSAP   = typeof window.gsap !== 'undefined';
const REDUCED    = matchMedia('(prefers-reduced-motion: reduce)').matches;
const IS_DESKTOP = matchMedia('(hover: hover) and (pointer: fine)').matches;

if (!HAS_GSAP) document.documentElement.classList.add('no-gsap');
if (HAS_GSAP && window.ScrollTrigger) gsap.registerPlugin(ScrollTrigger);

/* =========================================================
   DATA — galeria de imagens (estático; a galeria em si não é
   administrável pelo painel, apenas os textos/imagens fixas são)
========================================================= */
const BASE = 'img/WhatsApp%20Image%202026-05-19%20at%20';
const IMGS = [
  [BASE+'21.31.28.jpeg',           'pintura',    'Mesa Elevatória — Pintura Industrial'],
  [BASE+'21.31.28%20%281%29.jpeg', 'estruturas', 'Treliça Metálica em Fabricação'],
  [BASE+'21.31.29.jpeg',           'calderaria', 'Içamento de Silo Industrial'],
  [BASE+'21.31.29%20%281%29.jpeg', 'calderaria', 'Silo Cônico — Montagem'],
  [BASE+'21.31.29%20%282%29.jpeg', 'pintura',    'Plataforma Elevatória Pintada'],
  [BASE+'21.31.29%20%283%29.jpeg', 'pintura',    'Mesa Elevatória Industrial'],
  [BASE+'21.31.29%20%284%29.jpeg', 'calderaria', 'Componentes em Chapa Metálica'],
  [BASE+'21.31.30.jpeg',           'calderaria', 'Duto Industrial em Chapa'],
  [BASE+'21.31.31.jpeg',           'estruturas', 'Estrutura Metálica Industrial'],
  [BASE+'21.31.31%20%281%29.jpeg', 'pintura',    'Suportes — Pintura Anticorrosiva'],
  [BASE+'21.31.32.jpeg',           'pintura',    'Berços de Correia Transportadora'],
  [BASE+'21.31.32%20%281%29.jpeg', 'pintura',    'Estrutura de Correia Pintada'],
  [BASE+'21.31.34.jpeg',           'calderaria', 'Caixa de Transferência'],
  [BASE+'21.31.34%20%281%29.jpeg', 'estruturas', 'Estruturas Pintadas — Laranja'],
  [BASE+'21.31.34%20%282%29.jpeg', 'pintura',    'Tubulações — Pintura Epóxi'],
  [BASE+'21.31.34%20%283%29.jpeg', 'estruturas', 'Suportes Estruturais Pintados'],
  [BASE+'21.31.35.jpeg',           'calderaria', 'Elevador de Canecas'],
  [BASE+'21.31.35%20%281%29.jpeg', 'calderaria', 'Grande Estrutura em Fabricação'],
  [BASE+'21.31.35%20%282%29.jpeg', 'pintura',    'Estrutura Industrial Pintada'],
  [BASE+'21.31.35%20%283%29.jpeg', 'pintura',    'Tubulações Industriais'],
  [BASE+'21.31.35%20%284%29.jpeg', 'calderaria', 'Calha Industrial'],
  [BASE+'21.31.36.jpeg',           'calderaria', 'Anel de Silo — Calderaria'],
  [BASE+'21.31.36%20%281%29.jpeg', 'calderaria', 'Flange Industrial'],
  [BASE+'21.31.36%20%282%29.jpeg', 'calderaria', 'Tambor Industrial'],
  [BASE+'21.31.36%20%283%29.jpeg', 'calderaria', 'Calha de Transferência'],
  [BASE+'21.31.37.jpeg',           'pintura',    'Tubulações Azuis Entregues'],
  [BASE+'21.31.37%20%281%29.jpeg', 'pintura',    'Plataformas e Passarelas'],
  [BASE+'21.31.37%20%282%29.jpeg', 'pintura',    'Escadas e Passarelas Industriais'],
  [BASE+'21.31.37%20%283%29.jpeg', 'estruturas', 'Suporte Estrutural Industrial'],
];
const CAT_LABEL = { estruturas: 'Estruturas', pintura: 'Pintura', calderaria: 'Calderaria' };

let filteredImgs  = [];

/* =========================================================
   NAVEGAÇÃO — scroll state, menu mobile, seção ativa
========================================================= */
function initNavigation() {
  const nav = document.getElementById('nav');
  const ham = document.getElementById('ham');
  const mnav = document.getElementById('mnav');

  const setScrolled = () => nav.classList.toggle('sc', scrollY > 48);
  setScrolled();
  addEventListener('scroll', setScrolled, { passive: true });

  function closeMenu() {
    ham.classList.remove('open');
    mnav.classList.remove('open');
    document.body.style.overflow = '';
    ham.setAttribute('aria-expanded', 'false');
    ham.setAttribute('aria-label', 'Abrir menu');
  }
  function openMenu() {
    ham.classList.add('open');
    mnav.classList.add('open');
    document.body.style.overflow = 'hidden';
    ham.setAttribute('aria-expanded', 'true');
    ham.setAttribute('aria-label', 'Fechar menu');
  }
  ham.addEventListener('click', () => {
    ham.classList.contains('open') ? closeMenu() : openMenu();
  });
  mnav.querySelectorAll('a').forEach(a => a.addEventListener('click', closeMenu));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && mnav.classList.contains('open')) closeMenu();
  });

  // indicador de seção ativa
  const navLinks = [...document.querySelectorAll('.nav-links a[href^="#"]')];
  const sections = navLinks
    .map(a => document.querySelector(a.getAttribute('href')))
    .filter(Boolean);

  if (sections.length) {
    const activate = id => {
      navLinks.forEach(a => a.classList.toggle('active', a.getAttribute('href') === `#${id}`));
    };
    const secIO = new IntersectionObserver(entries => {
      entries.forEach(e => { if (e.isIntersecting) activate(e.target.id); });
    }, { rootMargin: '-40% 0px -50% 0px', threshold: 0 });
    sections.forEach(s => secIO.observe(s));
  }
}

/* =========================================================
   ROLAGEM — âncoras com compensação para o menu fixo
========================================================= */
function initSmoothScroll() {
  // Mantém as âncoras visíveis abaixo do menu fixo.
  document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
      const href = a.getAttribute('href');
      if (!href || href === '#') return;
      const target = document.querySelector(href);
      if (!target) return;
      e.preventDefault();
      const navH = document.getElementById('nav').offsetHeight;
      const y = target.getBoundingClientRect().top + scrollY - navH + 8;
      scrollTo({ top: y, behavior: REDUCED ? 'auto' : 'smooth' });
      history.pushState(null, '', href);
    });
  });
}

/* =========================================================
   SCROLL ANIMATIONS — reveals genéricos (fade-up, clip, stagger)
========================================================= */
function initScrollAnimations() {
  // fallback universal por IntersectionObserver — sempre ativo
  const io = new IntersectionObserver(
    entries => entries.forEach(e => { if (e.isIntersecting) e.target.classList.add('in'); }),
    { threshold: .12 }
  );
  document.querySelectorAll('.fu').forEach(el => io.observe(el));

  if (!HAS_GSAP || !window.ScrollTrigger || REDUCED) return;

  // títulos de seção — mask reveal vertical
  gsap.utils.toArray('.stitle').forEach(title => {
    gsap.from(title, {
      y: 18,
      opacity: .6,
      duration: .45,
      ease: 'power3.out',
      scrollTrigger: { trigger: title, start: 'top 88%' },
    });
  });

  // imagem "Sobre" — clip-path reveal com bloco de cor
  const aboutImg = document.querySelector('.about-img');
  const aboutReveal = document.querySelector('.about-reveal');
  if (aboutImg && aboutReveal) {
    gsap.timeline({ scrollTrigger: { trigger: aboutImg, start: 'top 78%' } })
      .fromTo(aboutReveal, { scaleX: 1 }, { scaleX: 0, duration: .9, ease: 'power3.inOut' })
      .fromTo(aboutImg.querySelector('img'), { scale: 1.25 }, { scale: 1, duration: 1.1, ease: 'power3.out' }, '-=.9');

    gsap.to(aboutImg.querySelector('img'), {
      yPercent: -8,
      ease: 'none',
      scrollTrigger: { trigger: aboutImg, start: 'top bottom', end: 'bottom top', scrub: true },
    });
  }

  if (!IS_DESKTOP) return;

  // fundo do CTA final — leve parallax
  const ctaBg = document.querySelector('.cta-bg');
  if (ctaBg) {
    gsap.to(ctaBg, {
      yPercent: 14,
      ease: 'none',
      scrollTrigger: { trigger: '#cta-final', start: 'top bottom', end: 'bottom top', scrub: true },
    });
  }

  // palavras grandes de fundo — leve deslocamento no scroll
  gsap.utils.toArray('.bg-word').forEach(word => {
    gsap.to(word, {
      xPercent: -6,
      ease: 'none',
      scrollTrigger: { trigger: word.parentElement, start: 'top bottom', end: 'bottom top', scrub: true },
    });
  });
}

/* =========================================================
   CONTADORES — dispara uma única vez ao entrar na viewport
========================================================= */
function counter(el, target) {
  let n = 0;
  const step = target / 90;
  const t = setInterval(() => {
    n = Math.min(n + step, target);
    el.textContent = Math.floor(n);
    if (n >= target) { el.textContent = target; clearInterval(t); }
  }, 16);
}

function initCounters() {
  const stats = document.getElementById('stats');
  if (!stats) return;
  const targets = stats.querySelectorAll('[data-target]');
  if (REDUCED) { targets.forEach(el => el.textContent = el.dataset.target); return; }
  const sio = new IntersectionObserver(entries => {
    if (entries[0].isIntersecting) {
      targets.forEach(el => counter(el, +el.dataset.target));
      sio.disconnect();
    }
  }, { threshold: .5 });
  sio.observe(stats);
}

/* =========================================================
   SERVIÇOS — efeito "scan industrial" nas imagens dos cards
========================================================= */
function initServices() {
  const service = document.getElementById('f-service');
  document.querySelectorAll('[data-quote-service]').forEach(link => {
    link.addEventListener('click', () => {
      service.value = link.dataset.quoteService;
    });
  });
}

/* =========================================================
   PROCESSO INDUSTRIAL — linha percorre as etapas conforme o scroll
========================================================= */
function initProcessTimeline() {
  const track = document.querySelector('.proc-track');
  const fill = track?.querySelector('.proc-line-fill');
  if (!fill || REDUCED) return;

  const steps = [...track.querySelectorAll('.proc-step')];

  if (HAS_GSAP && window.ScrollTrigger) {
    ScrollTrigger.matchMedia({
      '(min-width: 1101px)': () => {
        track.classList.add('proc-scrub');
        gsap.fromTo(fill, { scaleX: 0 }, {
          scaleX: 1,
          ease: 'none',
          scrollTrigger: {
            trigger: track, start: 'top 82%', end: 'bottom 48%', scrub: true,
            onUpdate: ({ progress }) => {
              steps.forEach((step, i) => step.classList.toggle('active', progress * steps.length > i));
            },
          },
        });
        return () => {
          track.classList.remove('proc-scrub');
          steps.forEach(step => step.classList.remove('active'));
          gsap.set(fill, { clearProps: 'transform' });
        };
      },
    });
  }

  const observer = new IntersectionObserver(entries => {
    entries.forEach(({ target, isIntersecting }) => {
      if (!isIntersecting) return;
      target.classList.add('in-view');
      observer.unobserve(target);
    });
  }, { rootMargin: '0px 0px -12% 0px' });
  steps.forEach(step => observer.observe(step));
}

/* =========================================================
   GALERIA
========================================================= */
function renderGallery(filter, animate = false) {
  filteredImgs  = filter === 'all' ? IMGS : IMGS.filter(i => i[1] === filter);

  const grid = document.getElementById('gal-grid');
  grid.classList.toggle('gal-filtered', animate);
  grid.innerHTML = filteredImgs.map((img, idx) => `
    <div class="gal-item" data-idx="${idx}" tabindex="0" role="button" aria-label="Ver imagem: ${img[2]}">
      <img src="${img[0]}" alt="${img[2]}" loading="lazy">
      <div class="gal-ov">
        <span class="gal-cat">${CAT_LABEL[img[1]]}</span>
        <span class="gal-title">${img[2]}</span>
      </div>
      <span class="gal-plus" aria-hidden="true">＋</span>
    </div>
  `).join('');

  grid.querySelectorAll('.gal-item').forEach(el => {
    el.addEventListener('click', () => openLB(+el.dataset.idx));
    el.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openLB(+el.dataset.idx); }
    });
  });
}

function initGalleryFilters() {
  const buttons = document.querySelectorAll('.fbtn');
  buttons.forEach(btn => {
    btn.setAttribute('aria-pressed', String(btn.classList.contains('active')));
    btn.addEventListener('click', () => {
      if (btn.classList.contains('active')) return;
      buttons.forEach(button => {
        const selected = button === btn;
        button.classList.toggle('active', selected);
        button.setAttribute('aria-pressed', String(selected));
      });
      renderGallery(btn.dataset.filter, !REDUCED);
    });
  });
}

function initGallery() {
  renderGallery('all');
}

/* =========================================================
   LIGHTBOX
========================================================= */
const lb        = document.getElementById('lb');
const lbImg     = document.getElementById('lb-img');
const lbTitle   = document.getElementById('lb-title');
const lbCounter = document.getElementById('lb-counter');
let lbIdx = 0;
let lbSet = IMGS;
let lastFocused = null;

function openLB(idx, set) {
  lbSet = set || filteredImgs;
  lbIdx = idx;
  updateLB();
  lastFocused = document.activeElement;
  lb.classList.add('open');
  document.body.style.overflow = 'hidden';
  document.getElementById('lb-close').focus();
}

function closeLB() {
  lb.classList.remove('open');
  document.body.style.overflow = '';
  if (lastFocused) lastFocused.focus();
}

function updateLB() {
  lbImg.classList.add('fading');
  setTimeout(() => {
    lbImg.src            = lbSet[lbIdx][0];
    lbImg.alt             = lbSet[lbIdx][2] || '';
    lbTitle.textContent   = lbSet[lbIdx][2] || '';
    lbCounter.textContent = `${lbIdx + 1} / ${lbSet.length}`;
    lbImg.classList.remove('fading');
  }, 200);
}

function nextLB() { lbIdx = (lbIdx + 1) % lbSet.length; updateLB(); }
function prevLB() { lbIdx = (lbIdx - 1 + lbSet.length) % lbSet.length; updateLB(); }

function initLightbox() {
  document.getElementById('lb-close').onclick = closeLB;
  document.getElementById('lb-next').onclick  = nextLB;
  document.getElementById('lb-prev').onclick  = prevLB;
  lb.addEventListener('click', e => { if (e.target === lb) closeLB(); });

  document.addEventListener('keydown', e => {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape')     closeLB();
    if (e.key === 'ArrowRight') nextLB();
    if (e.key === 'ArrowLeft')  prevLB();
  });

  // swipe em mobile
  let touchX = null;
  lb.addEventListener('touchstart', e => { touchX = e.changedTouches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', e => {
    if (touchX === null) return;
    const dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 40) dx < 0 ? nextLB() : prevLB();
    touchX = null;
  }, { passive: true });
}

/* =========================================================
   CONTENT CUSTOMIZER — busca textos/imagens do servidor (MySQL)
   Contrato preservado 1:1 com api/get-content.php e o painel admin.
========================================================= */
function initContentLoader() {
  const textMap = {
    hero_badge:      'c-hero-badge',
    hero_l1:         'c-hero-l1',
    hero_l2:         'c-hero-l2',
    hero_l3:         'c-hero-l3',
    hero_sub:        'c-hero-sub',
    kpi1_num:        'c-kpi1n',  kpi1_label:    'c-kpi1l',
    kpi2_num:        'c-kpi2n',  kpi2_label:    'c-kpi2l',
    kpi3_num:        'c-kpi3n',  kpi3_label:    'c-kpi3l',
    about_p1:        'c-about-p1',
    about_p2:        'c-about-p2',
    diff1_title:     'c-diff1t', diff1_text:    'c-diff1p',
    diff2_title:     'c-diff2t', diff2_text:    'c-diff2p',
    diff3_title:     'c-diff3t', diff3_text:    'c-diff3p',
    diff4_title:     'c-diff4t', diff4_text:    'c-diff4p',
    diff5_title:     'c-diff5t', diff5_text:    'c-diff5p',
    diff6_title:     'c-diff6t', diff6_text:    'c-diff6p',
    contact_phone:   'c-contact-phone',
    contact_email:   'c-contact-email',
    contact_address: 'c-contact-address',
    contact_hours:   'c-contact-hours',
  };
  const imgMap = {
    img_hero_bg:  'c-hero-bg',
    img_service1: 'c-img-service1',
    img_service2: 'c-img-service2',
    img_service3: 'c-img-service3',
    img_about:    'c-img-about',
  };

  function applyContent(texts, images) {
    for (const [key, id] of Object.entries(textMap)) {
      if (texts[key]) {
        const el = document.getElementById(id);
        if (el) el.textContent = texts[key];
      }
    }
    if (images.img_hero_bg) {
      const bg = document.getElementById('c-hero-bg');
      if (bg) bg.style.backgroundImage = `url(${images.img_hero_bg})`;
    }
    for (const [key, id] of Object.entries(imgMap)) {
      if (key === 'img_hero_bg') continue;
      if (images[key]) {
        const el = document.getElementById(id);
        if (el) el.src = images[key];
      }
    }
  }

  fetch('/api/get-content.php', { cache: 'force-cache' })
    .then(r => r.ok ? r.json() : null)
    .then(d => { if (d && d.ok) applyContent(d.texts || {}, d.images || {}); })
    .catch(() => {});
}

/* =========================================================
   FORMULÁRIO DE ORÇAMENTO — envia para api/submit-quote.php
   Contrato preservado: mesmos nomes de campo, mesmo endpoint,
   mesmo honeypot/timestamp anti-bot.
========================================================= */
function initQuoteForm() {
  const form = document.getElementById('cform');
  if (!form) return;

  document.getElementById('f-ts').value = Date.now();

  const btn        = document.getElementById('sendBtn');
  const btnDefault  = btn.innerHTML;
  const fName  = document.getElementById('f-name');
  const fEmail = document.getElementById('f-email');

  const status = document.getElementById('quote-status');

  function setState(state, message) {
    const loading = state === 'loading';
    btn.disabled = loading;
    btn.innerHTML = loading ? '<span class="spin" aria-hidden="true"></span> Enviando…' : btnDefault;
    status.dataset.state = state;
    status.textContent = message;
  }

  [fName, fEmail].forEach(field => field.addEventListener('input', () => {
    field.classList.remove('err');
    field.removeAttribute('aria-invalid');
  }));

  form.addEventListener('submit', async e => {
    e.preventDefault();

    const name  = fName.value.trim();
    const email = fEmail.value.trim();
    if (btn.disabled) return;

    const invalidName = !name;
    const invalidEmail = !email || !fEmail.validity.valid;
    [[fName, invalidName], [fEmail, invalidEmail]].forEach(([field, invalid]) => {
      field.classList.toggle('err', invalid);
      if (invalid) field.setAttribute('aria-invalid', 'true');
      else field.removeAttribute('aria-invalid');
    });
    if (invalidName || invalidEmail) {
      setState('error', invalidName ? 'Informe seu nome completo.' : 'Informe um e-mail válido.');
      (invalidName ? fName : fEmail).focus();
      return;
    }

    setState('loading', 'Enviando sua solicitação…');
    const body = new FormData();
    body.append('name',        name);
    body.append('company',     document.getElementById('f-company').value.trim());
    body.append('email',       email);
    body.append('phone',       document.getElementById('f-phone').value.trim());
    body.append('service',     document.getElementById('f-service').value);
    body.append('description', document.getElementById('f-desc').value.trim());
    body.append('website',     document.getElementById('f-website').value);
    body.append('form_ts',     document.getElementById('f-ts').value);

    try {
      const res  = await fetch('/api/submit-quote.php', { method: 'POST', body });
      const data = await res.json();

      if (data.ok) {
        setState('success', 'Solicitação enviada com sucesso.');
        form.reset();
        document.getElementById('f-ts').value = Date.now();
      } else {
        setState('error', data.msg || 'Erro ao enviar. Tente novamente.');
      }
    } catch {
      setState('error', 'Erro de conexão. Tente novamente.');
    }
  });
}

/* =========================================================
   BOOT
========================================================= */
initNavigation();
initSmoothScroll();
initScrollAnimations();
initCounters();
initServices();
initProcessTimeline();
initGallery();
initGalleryFilters();
initLightbox();
initContentLoader();
initQuoteForm();
