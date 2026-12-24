/* Painel da Perennia */
(() => {
  const q = (s, r = document) => r.querySelector(s);
  const bu = q('#bu');
  if (bu) bu.addEventListener('input', () => { const t = bu.value.toLowerCase().trim(), n = t.replace(/\D/g, ''); let v = 0; document.querySelectorAll('#co .it').forEach(i => { const x = i.textContent.toLowerCase(); const ok = !t || x.includes(t) || (n.length > 2 && n.length >= t.replace(/[\s().\/-]/g, '').length && x.replace(/\D/g, '').includes(n)); i.hidden = !ok; if (ok) v++ }); q('#nada').hidden = v > 0 });
  document.querySelectorAll('.ln').forEach(i => i.addEventListener('focus', () => i.select()));
  const f = q('#art'); if (!f) return;
  const ed = q('#ed'), msg = q('#msg'), lb = q('#lk'), corpo = f.elements.corpo, tema = f.elements.tema; let mudou = false, sel = null;
  const diz = (t, e) => { msg.textContent = t; msg.classList.toggle('e', !!e) };
  const suja = () => { mudou = true };
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); document.execCommand('styleWithCSS', false, false) } catch {}
  f.addEventListener('input', suja); addEventListener('beforeunload', e => { if (mudou) e.preventDefault() });
  const conta = () => { const n = f.elements.resumo.value.length; q('#ct').textContent = n + (n > 160 ? ' (longo)' : '') }; f.elements.resumo.addEventListener('input', conta); conta();
  tema.addEventListener('change', () => { f.elements.tema2.hidden = tema.value !== '+'; if (tema.value === '+') f.elements.tema2.focus() });
  const bloco = () => { let n = getSelection().anchorNode; while (n && n.parentNode !== ed) n = n.parentNode; return n && n.nodeType === 1 ? n : null };
  q('.fr').addEventListener('mousedown', e => { if (e.target.closest('button')) e.preventDefault() });
  q('.fr').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; const c = b.dataset.c; if (!ed.contains(getSelection().anchorNode)) ed.focus(); suja();
    if (c === 'link') { sel = getSelection().rangeCount && !getSelection().isCollapsed ? getSelection().getRangeAt(0).cloneRange() : null; if (!sel) return diz('Selecione no texto as palavras que vão virar link.', true); lb.hidden = false; q('input', lb).focus(); return }
    if (c === 'dest') { document.execCommand('formatBlock', false, 'p'); const n = bloco(); if (n) n.classList.toggle('nx-dest'); return }
    if (['h2', 'h3', 'p'].includes(c)) { document.execCommand('formatBlock', false, c); const n = bloco(); if (n) n.classList.remove('nx-dest'); return }
    document.execCommand(c) });
  const poe = () => { const u = q('input', lb).value.trim(); if (!/^https?:\/\/\S+\.\S+/i.test(u)) return diz('O endereço precisa começar com https://', true); ed.focus(); getSelection().removeAllRanges(); getSelection().addRange(sel); document.execCommand('createLink', false, u); lb.hidden = true; q('input', lb).value = ''; diz(''); suja() };
  q('button', lb).addEventListener('click', poe); q('input', lb).addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); poe() } });
  const env = async d => { const k = await (await fetch('/painel/?token=1', { cache: 'no-store' })).json(); d.set('t', k.t); f.elements.t.value = k.t; const r = await fetch('/painel/', { method: 'POST', body: d, headers: { 'X-Painel': '1' } }); return r.json() };
  const trava = v => f.querySelectorAll('.pe button').forEach(b => { b.disabled = v });
  q('#word').addEventListener('change', async e => { const a = e.target.files[0]; e.target.value = ''; if (!a) return; if (!/\.docx$/i.test(a.name)) return diz('Envie um arquivo do Word no formato .docx.', true);
    if (ed.textContent.trim() && !confirm('Trocar o texto atual pelo do Word?')) return; diz('Lendo o Word…'); trava(true);
    try { const d = new FormData(); d.set('acao', 'word'); d.set('word', a); const r = await env(d); if (!r.ok) diz(r.erro, true); else { ed.innerHTML = r.corpo; if (r.titulo && !f.elements.titulo.value) f.elements.titulo.value = r.titulo; suja(); diz('Texto do Word carregado. Confira antes de publicar.' + (r.imagens ? ' As imagens do Word não vieram.' : '')) } } catch { diz('Não consegui ler o arquivo. Confira a internet e tente de novo.', true) } trava(false) });
  q('label[for=word]').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); q('#word').click() } });
  const fe = f.elements.foto_env, fp = q('#fp'); fe.addEventListener('change', () => { const a = fe.files[0]; fp.hidden = true; if (!a) return; f.querySelectorAll('.ga input').forEach(i => { i.checked = false }); const l = new FileReader(); l.onload = () => { fp.src = l.result; fp.hidden = false }; l.readAsDataURL(a) });
  q('.ga').addEventListener('change', () => { fe.value = ''; fp.hidden = true });
  f.addEventListener('submit', e => { corpo.value = ed.innerHTML; if (e.submitter?.value !== 'previa') e.preventDefault() });
  f.querySelectorAll('[data-s]').forEach(b => b.addEventListener('click', async () => {
    if (!f.elements.titulo.value.trim()) { diz('Escreva o título.', true); f.elements.titulo.focus(); return }
    corpo.value = ed.innerHTML; const d = new FormData(f); d.set('acao', 'salvar'); d.set('status', b.dataset.s); diz('Salvando…'); trava(true);
    try { const r = await env(d); if (r.ok) { mudou = false; location.href = '/painel/?p=artigos'; return } diz(r.erro, true) } catch { diz('Não consegui salvar. Confira a internet e tente de novo; seu texto continua aqui.', true) } trava(false) }));
})();
