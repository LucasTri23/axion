/* Liga a camada de animação (css/motion.css + js/motion.js) quando o usuário não pediu movimento reduzido. Fica em arquivo próprio porque a CSP bloqueia scripts inline. */
if (!matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('mx-on');
