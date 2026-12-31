// Link direto para uma ficha (#gestao, #compliance…): segura a tela até a ficha certa abrir, para o catálogo não piscar antes.
if(location.hash.length>1){document.documentElement.classList.add('sf-abrindo');addEventListener('load',function(){document.documentElement.classList.remove('sf-abrindo')})}
