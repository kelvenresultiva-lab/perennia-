/* 21/12: medição de contatos. Preencher com o ID do Google Analytics 4 (ex.: "G-ABC123XYZ").
   Vazio = nada é carregado, nenhum cookie e nenhum aviso. Preenchido = pede autorização (LGPD) e só mede quem aceitar. */
(() => {
  const GA4_ID = "";
  if (!GA4_ID) return;
  const KEY = "perennia-medicao";
  let ativo = false;
  const get = () => { try { return localStorage.getItem(KEY) } catch { return null } };
  const set = v => { try { localStorage.setItem(KEY, v) } catch {} };
  window.dataLayer = window.dataLayer || [];
  function gtag() { dataLayer.push(arguments) }
  function ligar() {
    if (ativo) return; ativo = true;
    const s = document.createElement("script"); s.async = true;
    s.src = "https://www.googletagmanager.com/gtag/js?id=" + GA4_ID; document.head.append(s);
    gtag("js", new Date()); gtag("config", GA4_ID);
  }
  document.addEventListener("click", e => {
    const b = e.target.closest('[data-perennia-book],a[href*="wa.me"]');
    if (!b || !ativo) return;
    gtag("event", "contato_whatsapp", {
      pagina: location.pathname,
      interesse: b.dataset.interesse || "Geral"
    });
  }, true);
  const v = get();
  if (v === "sim") return ligar();
  if (v === "nao") return;
  const d = document.createElement("div");
  d.className = "nx-ck"; d.setAttribute("role", "region"); d.setAttribute("aria-label", "Aviso de cookies");
  d.innerHTML = 'Podemos usar cookies do Google Analytics para entender como o site é usado? Veja a <a href="politica-de-privacidade.html">Política de Privacidade</a>.<div><button type="button" data-v="nao">Recusar</button><button type="button" data-v="sim">Aceitar</button></div>';
  d.addEventListener("click", e => { const x = e.target.dataset.v; if (!x) return; set(x); d.remove(); if (x === "sim") ligar() });
  document.body.append(d);
})();
