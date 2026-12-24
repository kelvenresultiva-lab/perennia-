<?php
// Entrega o blog juntando os artigos do site com os que forem publicados pelo painel.
// Se qualquer coisa falhar, mostra a página original do site: o blog nunca sai do ar por causa do painel.
define('PERENNIA', 1);
require __DIR__ . '/painel/lib.php';
header('Cache-Control: no-cache');
$html = function (string $h, int $c = 200): void { http_response_code($c); header('Content-Type: text/html; charset=utf-8'); echo $h; exit; };
$nada = function () use ($html): void { $html('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>Artigo não encontrado | Perennia</title><body style="font:17px/1.6 Arial,sans-serif;background:#06170D;color:#fff;text-align:center;padding:18vh 24px"><h1 style="font-weight:500">Este artigo não está disponível.</h1><p><a href="/insights" style="color:#D9BC84">Ver todos os artigos</a></p></body></html>', 404); };
$s = is_string($_GET['a'] ?? null) ? $_GET['a'] : ''; $pdf = is_string($_GET['pdf'] ?? null) ? $_GET['pdf'] : '';
if (isset($_GET['mapa'])) { header('Content-Type: application/xml; charset=utf-8'); try { echo mapa_site(); } catch (Throwable $t) { error_log('blog: ' . $t->getMessage()); readfile(RAIZ . '/sitemap.xml'); } exit; }
if ($pdf !== '') {
  $a = artigo($pdf); if (!$a || $a['fixo'] || $a['status'] !== 'publicado' || !is_file(arq_pdf($pdf))) $nada();
  header('Content-Type: application/pdf'); header('Content-Length: ' . filesize(arq_pdf($pdf))); header('Content-Disposition: inline; filename="perennia-' . $pdf . '.pdf"'); readfile(arq_pdf($pdf)); exit;
}
$foto = is_string($_GET['foto'] ?? null) ? $_GET['foto'] : '';
if ($foto !== '') {
  $a = artigo($foto); if (!$a || $a['fixo'] || $a['status'] !== 'publicado' || !is_file(arq_foto($foto))) $nada();
  header('Cache-Control: public, max-age=31536000'); header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize(arq_foto($foto))); readfile(arq_foto($foto)); exit;
}
if ($s !== '') {
  if (!slug_ok($s)) $nada(); $j = ler_json(arq_json($s));
  if ($j && ($j['status'] ?? '') !== 'publicado') $nada();
  if (!$j && !is_file(arq_fixo($s))) $nada();
  try { if ($j) { $h = pagina_artigo(artigo($s)); } else { $h = (string)file_get_contents(arq_fixo($s)); foreach (glob(DADOS . '/artigos/*.json') ?: [] as $f) { $k = basename($f, '.json'); if (preg_match('~href="insights-' . $k . '"~', $h)) { $h = mais_lendo($h, $s); break; } } } $html($h); }
  catch (Throwable $t) { error_log('blog: ' . $t->getMessage()); if (is_file(arq_fixo($s))) $html((string)file_get_contents(arq_fixo($s))); $nada(); }
}
try { $html(glob(DADOS . '/artigos/*.json') ? pagina_blog() : (string)file_get_contents(RAIZ . '/insights.html')); }
catch (Throwable $t) { error_log('blog: ' . $t->getMessage()); $html((string)file_get_contents(RAIZ . '/insights.html')); }
