/* 24/12: filtro por assunto e busca do blog. Sem este arquivo a lista aparece inteira, só não filtra. */
(function(){
  var barra=document.querySelector('.nb-barra'),grade=document.querySelector('#leitura .nx-grid');if(!barra||!grade)return;
  var limpo=function(t){return (t||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')};
  var grupos=[['Tributos',/tribut|simples nacional|fiscal|imposto/],['Pessoas e custos',/trabalh|pesso|custo|rentab/],['Preços e planejamento',/prec|planej|margem|financ|gestao$/],['Sucessão e patrimônio',/sucess|patrim|holding|famil|societ/]];
  var itens=[].map.call(grade.querySelectorAll('.nx-card'),function(c){var tema=limpo((c.querySelector('small')||{}).textContent),g='';grupos.forEach(function(x){if(!g&&x[1].test(tema))g=x[0]});return{c:c,g:g,t:limpo(c.textContent)}});
  var chips=barra.querySelector('.nb-chips'),campo=barra.querySelector('input'),aviso=document.querySelector('.nb-aviso'),atual='';
  var mostra=function(){var q=limpo(campo.value).trim().split(/\s+/).filter(Boolean),n=0;
    itens.forEach(function(i){var ok=(!atual||i.g===atual)&&q.every(function(p){return i.t.indexOf(p)>-1});i.c.hidden=!ok;if(ok)n++});
    var f=!!(atual||q.length);grade.classList.toggle('nb-f',f);
    aviso.textContent=!f?'':n?n+(n>1?' artigos encontrados':' artigo encontrado'):'Nenhum artigo encontrado. Tente outra palavra ou volte para Todos.'};
  [''].concat(grupos.map(function(g){return g[0]})).forEach(function(g){if(g&&!itens.some(function(i){return i.g===g}))return;
    var b=document.createElement('button');b.type='button';b.textContent=g||'Todos';b.setAttribute('aria-pressed',String(!g));
    b.addEventListener('click',function(){atual=g;[].forEach.call(chips.children,function(o){o.setAttribute('aria-pressed',String(o===b))});mostra()});chips.appendChild(b)});
  campo.addEventListener('input',mostra);barra.addEventListener('submit',function(e){e.preventDefault()});barra.hidden=false;
})();
