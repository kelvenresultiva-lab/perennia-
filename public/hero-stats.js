/* 20/12: contagem dos números da hero quando aparecem na tela */
(function(){var els=document.querySelectorAll('.hero-stats [data-count]');if(!els.length)return;
var fmt=function(n){return n.toLocaleString('pt-BR')};
var run=function(el){var end=+el.getAttribute('data-count'),t0=null,d=1800;
if(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches){el.textContent=fmt(end);return}
var step=function(t){if(!t0)t0=t;var p=Math.min((t-t0)/d,1),e=1-Math.pow(1-p,3);el.textContent=fmt(Math.round(end*e));if(p<1)requestAnimationFrame(step)};requestAnimationFrame(step)};
if(!('IntersectionObserver' in window)){els.forEach(function(el){el.textContent=fmt(+el.getAttribute('data-count'))});return}
var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){run(e.target);io.unobserve(e.target)}})},{threshold:.4});
els.forEach(function(el){el.textContent='0';io.observe(el)});})();
