/* 21/12: faixa de fotos do escritório: arrastar com o mouse, deslizar no toque, setas do teclado, volta contínua */
(function(){
  var s=document.querySelector('.es-strip');if(!s)return;
  var o=[].slice.call(s.children),n=o.length;if(n<2)return;
  function copia(f){var c=f.cloneNode(true);c.setAttribute('aria-hidden','true');c.querySelector('img').alt='';return c}
  o.forEach(function(f){s.insertBefore(copia(f),o[0])});
  o.forEach(function(f){s.appendChild(copia(f))});
  var p=[].slice.call(s.children),calmo=matchMedia('(prefers-reduced-motion:reduce)').matches,t,ini=null,moveu=false;
  s.classList.add('es-loop');
  p.forEach(function(f){f.querySelector('img').draggable=false});
  function par(){return innerWidth>760}
  function volta(){return p[n].offsetLeft-p[0].offsetLeft}
  /* computador: centraliza um par de fotos; celular: centraliza uma foto */
  function alvo(i){var a=p[i],b=par()?p[i+1]:a;return (a.offsetLeft+b.offsetLeft+b.offsetWidth-s.clientWidth)/2}
  function perto(){var m=n,d=1e9;for(var i=0;i<p.length-1;i++){var x=Math.abs(alvo(i)-s.scrollLeft);if(x<d){d=x;m=i}}return m}
  function luz(){var i=perto();p.forEach(function(f,k){f.classList.toggle('es-on',k===i||(par()&&k===i+1))})}
  function laco(){var v=volta(),i=perto(),d=i<n?v:i>=2*n?-v:0;if(d)s.scrollLeft+=d;return d}
  function ir(i){s.scrollTo({left:alvo(i),behavior:calmo?'auto':'smooth'})}
  function parou(){if(ini)return;laco();var i=perto();if(par()&&Math.abs(alvo(i)-s.scrollLeft)>2)ir(i);luz()}
  s.addEventListener('scroll',function(){luz();clearTimeout(t);t=setTimeout(parou,140)},{passive:true});
  s.addEventListener('pointerdown',function(e){if(e.pointerType!=='mouse'||e.button)return;ini={x:e.clientX,l:s.scrollLeft,u:e.clientX,v:0};moveu=false});
  addEventListener('pointermove',function(e){if(!ini)return;var d=e.clientX-ini.x;if(Math.abs(d)>5){moveu=true;s.classList.add('es-drag')}if(!moveu)return;
    ini.v=e.clientX-ini.u;ini.u=e.clientX;s.scrollLeft=ini.l-d;ini.l+=laco()});
  function solta(){if(!ini)return;var v=ini.v;ini=null;s.classList.remove('es-drag');if(!moveu)return;s.scrollLeft-=0;var i=perto();if(Math.abs(v)>6){var q=alvo(i)-s.scrollLeft;if(v<0&&q<=0)i++;if(v>0&&q>=0)i--}ir(Math.max(0,Math.min(p.length-2,i)))}
  addEventListener('pointerup',solta);addEventListener('pointercancel',solta);
  /* clicar numa foto escura da ponta traz ela para o centro */
  s.addEventListener('click',function(e){if(moveu){moveu=false;return}var f=e.target.closest('.es-pic'),k=p.indexOf(f);if(k<0||f.classList.contains('es-on'))return;var i=perto();ir(k>i?i+1:i-1)});
  s.addEventListener('keydown',function(e){if(e.key!=='ArrowRight'&&e.key!=='ArrowLeft')return;e.preventDefault();ir(perto()+(e.key==='ArrowRight'?1:-1))});
  function comeco(){s.scrollLeft=alvo(n+1);luz()}
  comeco();var w=innerWidth;addEventListener('resize',function(){if(innerWidth!==w){w=innerWidth;comeco()}});
})();
