// 29/12: Soluções. O catálogo abre a ficha de cada serviço pelo endereço (#gestao, #compliance…), sem sair da página.
(function(){
  var main=document.getElementById('conteudo');if(!main)return;
  var partes=[].slice.call(main.querySelectorAll(':scope>[data-view]')),base=document.title,atual='servicos';
  // endereços antigos: levam ao topo da ficha ou ao trecho equivalente
  var topo={'o-que-e':'perennia-360'},ficha=null;
  function abrir(primeira){
    var h='';try{h=decodeURIComponent(location.hash.slice(1))}catch(e){}
    if(h==='topo'||h==='contatos'||h==='conteudo')return;
    h=topo[h]||h;
    var alvo=h&&document.getElementById(h),v='servicos',noTopo=!h||h==='servicos';
    if(partes.some(function(p){return p.dataset.view===h})){v=h;noTopo=true}
    else if(alvo){var dono=alvo.closest('[data-view]');if(!dono)return;v=dono.dataset.view}
    else if(h)return;
    var mudou=v!==atual;atual=v;ficha=noTopo?null:alvo;
    var hero=null;
    partes.forEach(function(p){var on=p.dataset.view===v;p.classList.toggle('is-open',on);if(on&&!hero)hero=p});
    document.title=hero.dataset.titulo?hero.dataset.titulo+' | Perennia Consultoria Empresarial':base;
    // no 360° o rodapé volta a ter o recorte com o selo (o estilo depende da classe cc2)
    var cc=document.getElementById('como-contratar');if(cc)cc.classList.toggle('cc2',v!=='perennia-360');
    var rod=document.getElementById('contatos');if(rod)rod.classList.toggle('has-notch',v==='perennia-360');
    if(mudou)window.dispatchEvent(new Event('resize'));
    if(noTopo){if(mudou||!primeira)window.scrollTo({top:0,behavior:'instant'})}
    else if(mudou)alvo.scrollIntoView({behavior:'instant'});
    if(mudou&&!primeira){var t=hero.querySelector('h1');if(t)t.focus({preventScroll:true})}
  }
  window.addEventListener('hashchange',function(){abrir(false)});
  abrir(true);
  document.documentElement.classList.remove('sf-abrindo');
  // vindo de outra página, o navegador tenta parar na seção de mesmo nome: volta ao topo da ficha (ou ao trecho certo), a menos que a pessoa já tenha rolado
  if(location.hash){
    var mexeu=false,ajusta=function(){if(mexeu||!location.hash)return;if(ficha)ficha.scrollIntoView({behavior:'instant'});else if(atual!=='servicos')window.scrollTo({top:0,behavior:'instant'})};
    ['wheel','touchstart','keydown','mousedown'].forEach(function(e){window.addEventListener(e,function(){mexeu=true},{once:true,passive:true})});
    document.addEventListener('DOMContentLoaded',ajusta);
    window.addEventListener('load',function(){ajusta();requestAnimationFrame(function(){requestAnimationFrame(ajusta)});setTimeout(ajusta,150)});
  }
})();
// bolinhas dos cards "Como funciona" (celular), uma por ficha
[].forEach.call(document.querySelectorAll('.oq-jornada'),function(b){
  var t=b.querySelector('.lg-track'),c=[].slice.call(t.children),d=[].slice.call(b.querySelectorAll('.lg-dot'));
  function on(){var x=t.scrollLeft,k=0,m=1e9;c.forEach(function(e,i){var v=Math.abs(e.offsetLeft-c[0].offsetLeft-x);if(v<m){m=v;k=i}});if(x+t.clientWidth>=t.scrollWidth-4)k=c.length-1;d.forEach(function(e,i){e.classList.toggle('is-on',i===k)})}
  t.addEventListener('scroll',function(){requestAnimationFrame(on)},{passive:true});
  d.forEach(function(e,i){e.addEventListener('click',function(){t.scrollTo({left:c[i].offsetLeft-c[0].offsetLeft,behavior:'smooth'})})});
});
