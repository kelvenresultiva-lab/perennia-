// Gera a versão da Hostinger a partir de public/: domínio próprio, endereços sem .html, um CSS só por página,
// arquivos com versão automática (cache de 1 ano), hero e fonte com prioridade e .htaccess com as proteções.
// Uso: node empacotar-hostinger.mjs <pasta-de-saida-nova>   (depois compactar o CONTEÚDO da pasta em .zip)
import fs from 'node:fs';import {createHash} from 'node:crypto';import path from 'node:path';import {fileURLToPath} from 'node:url';
const DE=path.join(path.dirname(fileURLToPath(import.meta.url)),'public');const PARA=process.argv[2];
if(!PARA||fs.existsSync(PARA))throw new Error('Informe uma pasta de saída que ainda não exista.');
fs.cpSync(DE,PARA,{recursive:true});
fs.cpSync(path.join(DE,'..','hostinger'),PARA,{recursive:true}); // arquivos que só funcionam na Hostinger (newsletter.php, blog.php e painel/)
const N='https://perenniaconsultoria.com.br/';
const walk=d=>fs.readdirSync(d,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(d,e.name)):[path.join(d,e.name)]);
const paginas=fs.readdirSync(PARA).filter(f=>f.endsWith('.html')).map(f=>f.slice(0,-5)).sort((a,b)=>b.length-a.length);
const alt=paginas.filter(p=>p!=='index').join('|');
for(const f of walk(PARA).filter(f=>/\.(html|xml|txt|js|css)$/.test(f))){
  const s=fs.readFileSync(f,'utf8');
  const t=s.replaceAll('https://perenniaconsultoria.vercel.app/',N)
    .replace(/(["'=])index\.html(?=["'#?])/g,'$1./')
    .replace(new RegExp(`(["'=/])(${alt})\\.html(?=["'#?<])`,'g'),'$1$2');
  if(s!==t)fs.writeFileSync(f,t);
}
// ---------- velocidade ----------
const ler=f=>fs.readFileSync(path.join(PARA,f),'utf8');const grava=(f,t)=>fs.writeFileSync(path.join(PARA,f),t);
const hash=b=>createHash('sha256').update(b).digest('hex').slice(0,10);
const versao=t=>t.replace(/(^|["'(\s,=])(assets\/[\w\/.-]+\.\w+)(\?v=[\w.-]*)?/g,(m,a,f)=>fs.existsSync(path.join(PARA,f))?a+f+'?v='+hash(fs.readFileSync(path.join(PARA,f))):m);
// tira comentários e espaços repetidos sem tocar no que está entre aspas
const enxuga=(css,nome)=>{const t=css.replace(/("(?:[^"\\]|\\[\s\S])*"|'(?:[^'\\]|\\[\s\S])*')|\/\*[\s\S]*?\*\/|\s+/g,(m,q)=>q||(m[0]==='/'?'':' ')).trim();
  let n=0;for(const c of t.replace(/"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'/g,'')){if(c==='{')n++;if(c==='}'&&--n<0)throw new Error('Chave sobrando em '+nome)}
  if(n)console.log('aviso: fechei',n,'chave(s) em',nome);if(/@import|@charset/.test(t))throw new Error('@import em '+nome);return t+'}'.repeat(n)};
for(const f of fs.readdirSync(PARA).filter(f=>f.endsWith('.js')))grava(f,versao(ler(f)));
const HERO={'index':'perennia-hero'};
const inline=new Set();const usados=new Set();
for(const p of paginas){let h=ler(p+'.html');
  // o CSS dentro de <noscript> fica lá, embutido: não pode entrar no CSS único nem receber o link dele
  h=h.replace(/(<noscript>)<link rel="stylesheet" href="([\w-]+\.css)(?:\?[^"]*)?">(<\/noscript>)/g,(m,i,c,z)=>i+'<style>'+versao(enxuga(ler(c),c))+'</style>'+z);
  const re=/<link rel="stylesheet" href="([\w-]+\.css)(?:\?[^"]*)?">\s*/g;const lista=[...h.matchAll(re)].map(m=>m[1]);
  if(lista.length){const css=versao(lista.map(f=>enxuga(ler(f),f)).join('\n'));const nome='site-'+hash(css)+'.css';usados.add(nome);grava(nome,css);let primeiro=true;
    const fonte='assets/rethink-sans.woff2';let extra='<link rel="preload" href="'+fonte+'" as="font" type="font/woff2" crossorigin>';
    if(HERO[p])extra+='<link rel="preload" as="image" href="assets/'+HERO[p]+'-mobile.webp" media="(max-width:700px)" fetchpriority="high"><link rel="preload" as="image" href="assets/'+HERO[p]+'-desktop.webp" media="(min-width:700.02px)" fetchpriority="high">';
    // o CSS único entra no lugar do ÚLTIMO link, para manter a ordem em relação ao resto do <head>
    let i=0;h=h.replace(re,()=>++i===lista.length?extra+'<link rel="stylesheet" href="'+nome+'">\n':'');}
  h=versao(h).replace(/(<script\b[^>]*\bsrc=")([\w-]+\.js)(?:\?[^"]*)?"/g,(m,a,f)=>a+f+'?v='+hash(ler(f))+'"');
  if(/\son[a-z]+\s*=\s*["']/i.test(h.replace(/<script[\s\S]*?<\/script>/g,''))||/javascript:/i.test(h))throw new Error('Código dentro de atributo em '+p+': a proteção CSP bloquearia');
  if(lista.length&&!/<link rel="stylesheet"/.test(h.replace(/<noscript>[\s\S]*?<\/noscript>/g,'')))throw new Error('Página sem CSS: '+p);
  grava(p+'.html',h);
  for(const m of h.matchAll(/<script(?![^>]*\bsrc=)(?![^>]*ld\+json)[^>]*>([\s\S]*?)<\/script>/g))inline.add("'sha256-"+createHash('sha256').update(m[1].replace(/\r\n/g,'\n')).digest('base64')+"'");
}
for(const f of fs.readdirSync(PARA).filter(f=>f.endsWith('.css')&&!usados.has(f)))fs.unlinkSync(path.join(PARA,f));
// ---------- segurança ----------
const CSP=["default-src 'self'","script-src 'self' "+[...inline].join(' ')+" https://www.googletagmanager.com","style-src 'self' 'unsafe-inline'","img-src 'self' data: https://*.google-analytics.com https://www.googletagmanager.com","font-src 'self'","connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com","object-src 'none'","base-uri 'self'","form-action 'self'","frame-ancestors 'self'","upgrade-insecure-requests"].join('; ');
fs.writeFileSync(path.join(PARA,'.htaccess'),`Options -Indexes -MultiViews
DirectoryIndex index.html index.php
<IfModule mod_rewrite.c>
RewriteEngine On
# link enviado no WhatsApp aparece sem a prévia (foto e título), a pedido do cliente em 31/12/2026
RewriteCond %{HTTP_USER_AGENT} ^WhatsApp [NC]
RewriteRule ^ - [F,L]
RewriteCond %{HTTP_HOST} ^www\\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L]
# páginas que foram reunidas em Soluções (29/12/2026)
RewriteRule ^perennia-360(\\.html)?$ /solucoes#o-que-e [R=301,L,NE]
RewriteRule ^servicos-especializados(\\.html)?$ /solucoes#portfolio [R=301,L,NE]
# endereços antigos com .html vão para o novo
RewriteCond %{THE_REQUEST} \\s/index\\.html[\\s?]
RewriteRule ^index\\.html$ / [R=301,L]
RewriteCond %{THE_REQUEST} \\s/[^/?\\s]+\\.html[\\s?]
RewriteRule ^([^/]+)\\.html$ /$1 [R=301,L]
# blog: junta os artigos do site com os publicados no painel
RewriteRule ^insights$ blog.php [L]
RewriteRule ^insights-([a-z0-9-]+)$ blog.php?a=$1 [L]
RewriteRule ^artigo-pdf/perennia-([a-z0-9-]+)\\.pdf$ blog.php?pdf=$1 [L]
RewriteRule ^artigo-foto/perennia-([a-z0-9-]+)\\.jpg$ blog.php?foto=$1 [L]
RewriteRule ^sitemap\\.xml$ blog.php?mapa=1 [L]
# /sobre abre sobre.html
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{DOCUMENT_ROOT}/$1.html -f
RewriteRule ^([^/.]+)$ $1.html [L]
</IfModule>
# cópias do envio e arquivos internos: não abrem para visitantes
RedirectMatch 404 ^/perennia-site(/|$)
RedirectMatch 404 ^/default\\.php$
RedirectMatch 404 (?i)\\.(zip|rar|7z|tar|gz|sql|bak|old|log|md|mjs|env|ini)$
<IfModule mod_headers.c>
Header always set Strict-Transport-Security "max-age=31536000"
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Header always set Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()"
Header always set Content-Security-Policy "${CSP}"
<FilesMatch "\\.(css|js|webp|jpg|jpeg|png|svg|woff2)$">
Header set Cache-Control "public, max-age=31536000, immutable"
</FilesMatch>
<FilesMatch "^og-.*\\.jpg$">
Header set Cache-Control "public, max-age=604800"
</FilesMatch>
<FilesMatch "\\.(html|xml|txt)$">
Header set Cache-Control "no-cache"
</FilesMatch>
</IfModule>
`);
// tira imagens que nenhuma página usa e confere se falta alguma
const todos=walk(PARA);const txt=todos.filter(f=>/\.(html|css|js)$/.test(f)).map(f=>fs.readFileSync(f,'utf8')).join('\n');
for(const f of todos)if(/[\\/]assets[\\/]/.test(f)&&!f.endsWith('assinatura-logo.png')&&!txt.includes(path.basename(f)))fs.unlinkSync(f);
let falta=0;for(const m of txt.replace(/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\//g,'').matchAll(/assets\/[\w\/.-]+\.\w+/g))if(!fs.existsSync(path.join(PARA,m[0]))){falta++;console.log('falta',m[0])}
const resto=[...new Set([...txt.matchAll(/[\w./:-]*\.html[^\s<]{0,12}/g)].map(m=>m[0]))];
console.log('arquivos',walk(PARA).length,'| faltando',falta,'| .html que restou:',resto.join(' , ')||'nenhum','| vercel:',txt.includes('vercel.app'));
