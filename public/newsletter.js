/* 23/12: envio da newsletter. Só mostra sucesso quando o servidor confirma que gravou. */
document.querySelectorAll('form[data-newsletter]').forEach(f=>{
  const msg=f.querySelector('.nx-msg'),bt=f.querySelector('button');
  const diz=(t,erro)=>{msg.textContent=t;msg.classList.toggle('e',!!erro)};
  f.addEventListener('submit',async e=>{
    e.preventDefault();
    const tel=f.whatsapp.value.replace(/\D/g,'').replace(/^55(?=\d{10,11}$)/,'');
    if(!/^[1-9]\d(9\d{8}|[2-5]\d{7})$/.test(tel)){diz('Confira o WhatsApp: informe o DDD e o número.',true);f.whatsapp.focus();return}
    bt.disabled=true;diz('Enviando…');
    try{
      const r=await fetch(f.getAttribute('action'),{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}});
      const j=await r.json();
      if(j.ok){f.reset();diz('Inscrição recebida. Obrigado!')}else diz(j.erro||'Não foi possível concluir agora. Tente novamente mais tarde.',true);
    }catch{diz('Não foi possível concluir agora. Tente novamente mais tarde.',true)}
    bt.disabled=false;
  });
});
