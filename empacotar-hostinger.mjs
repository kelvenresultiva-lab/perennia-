// Gera a versão da Hostinger a partir de public/: domínio próprio, endereços sem .html e .htaccess.
// Uso: node empacotar-hostinger.mjs <pasta-de-saida-nova>   (depois compactar o CONTEÚDO da pasta em .zip)
import fs from 'node:fs';import path from 'node:path';import {fileURLToPath} from 'node:url';
const DE=path.join(path.dirname(fileURLToPath(import.meta.url)),'public');const PARA=process.argv[2];
if(!PARA||fs.existsSync(PARA))throw new Error('Informe uma pasta de saída que ainda não exista.');
fs.cpSync(DE,PARA,{recursive:true});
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
fs.writeFileSync(path.join(PARA,'.htaccess'),`Options -Indexes -MultiViews
DirectoryIndex index.html
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTP_HOST} ^www\\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L]
# endereços antigos com .html vão para o novo
RewriteCond %{THE_REQUEST} \\s/index\\.html[\\s?]
RewriteRule ^index\\.html$ / [R=301,L]
RewriteCond %{THE_REQUEST} \\s/[^/?\\s]+\\.html[\\s?]
RewriteRule ^([^/]+)\\.html$ /$1 [R=301,L]
# /sobre abre sobre.html
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{DOCUMENT_ROOT}/$1.html -f
RewriteRule ^([^/.]+)$ $1.html [L]
</IfModule>
<IfModule mod_headers.c>
<FilesMatch "\\.(html|xml|txt)$">
Header set Cache-Control "no-cache"
</FilesMatch>
</IfModule>
`);
// tira imagens que nenhuma página usa e confere se falta alguma
const todos=walk(PARA);const txt=todos.filter(f=>/\.(html|css|js)$/.test(f)).map(f=>fs.readFileSync(f,'utf8')).join('\n');
for(const f of todos)if(/[\\/]assets[\\/]/.test(f)&&!txt.includes(path.basename(f)))fs.unlinkSync(f);
let falta=0;for(const m of txt.replace(/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\//g,'').matchAll(/assets\/[\w\/.-]+\.\w+/g))if(!fs.existsSync(path.join(PARA,m[0]))){falta++;console.log('falta',m[0])}
const resto=[...new Set([...txt.matchAll(/[\w./:-]*\.html[^\s<]{0,12}/g)].map(m=>m[0]))];
console.log('arquivos',walk(PARA).length,'| faltando',falta,'| .html que restou:',resto.join(' , ')||'nenhum','| vercel:',txt.includes('vercel.app'));
