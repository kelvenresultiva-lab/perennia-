<?php
// Base do painel e do blog: guarda e lê os artigos, limpa textos, lê Word e monta as páginas.
// Tudo o que a Joana escreve fica FORA da pasta pública, em domains/perenniaconsultoria.com.br/painel-perennia/
declare(strict_types=1);
if (!defined('PERENNIA')) { http_response_code(404); exit; }
ini_set('display_errors', '0');
date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');
const SITE = 'https://perenniaconsultoria.com.br/';
const MODELO = 'planejamento-empresarial-2027';
define('RAIZ', rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\'));
define('DADOS', dirname(RAIZ) . '/painel-perennia');
define('CONTATOS', dirname(RAIZ) . '/newsletter-perennia');

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function txt(string $h): string { return trim(html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }
function slug_ok(string $s): bool { return (bool)preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $s) && strlen($s) <= 80; }
function slug(string $t): string {
  $t = strtr(mb_strtolower($t), ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
  $t = trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-');
  if (strlen($t) > 60) { $t = substr($t, 0, 61); $t = substr($t, 0, (int)(strrpos($t, '-') ?: 60)); }
  return trim($t, '-');
}
function data_br(string $d): string {
  $m = ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
  [$a, $b, $c] = array_map('intval', explode('-', $d)); return $c . ' de ' . $m[$b - 1] . ' de ' . $a;
}
function pasta(string $p): string { if (!is_dir($p) && !@mkdir($p, 0700, true) && !is_dir($p)) throw new RuntimeException('Não consegui criar a pasta de dados.'); return $p; }
function ler_json(string $f): array { $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; return is_array($j) ? $j : []; }
function gravar(string $f, string $c): void { // grava ao lado e troca de uma vez: nunca fica arquivo pela metade
  pasta(dirname($f)); $t = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
  if (file_put_contents($t, $c) !== strlen($c) || !rename($t, $f)) { @unlink($t); throw new RuntimeException('Não consegui gravar.'); }
  @chmod($f, 0600);
}
function gravar_json(string $f, array $d): void { gravar($f, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)); }
function com_trava(callable $f) { $t = fopen(pasta(DADOS) . '/trava', 'c'); if (!$t || !flock($t, LOCK_EX)) throw new RuntimeException('Tente novamente.'); try { return $f(); } finally { flock($t, LOCK_UN); fclose($t); } }

// ---------- artigos ----------
function arq_fixo(string $s): string { return RAIZ . '/insights-' . $s . '.html'; }
function arq_json(string $s): string { return DADOS . '/artigos/' . $s . '.json'; }
function arq_pdf(string $s): string { return DADOS . '/pdf/' . $s . '.pdf'; }
function acha(string $re, string $h): string { return preg_match($re, $h, $m) ? $m[1] : ''; }
function cartoes_fixos(): array { // cartões do blog como vieram do site, na ordem original
  static $c = null; if ($c !== null) return $c; $c = [];
  $h = (string)@file_get_contents(RAIZ . '/insights.html');
  if (preg_match('~<div class="nx-grid">(.*?)</div></div></section>~s', $h, $g) && preg_match_all('~<a class="nx-card" href="insights-([a-z0-9-]+)">.*?</a>~s', $g[1], $m, PREG_SET_ORDER)) foreach ($m as $x) $c[$x[1]] = $x[0];
  return $c;
}
function ler_fixo(string $s): ?array {
  if (!slug_ok($s) || !is_file(arq_fixo($s))) return null;
  $h = (string)file_get_contents(arq_fixo($s)); $c = cartoes_fixos()[$s] ?? '';
  $corpo = acha('~<article class="nx-art">(.*?)<div class="nx-src">~s', $h);
  $corpo = (string)preg_replace('~^\s*(?:<figure class="nx-capa">.*?</figure>)?\s*<div class="nx-top">.*?</div>~s', '', $corpo);
  $lead = txt(acha('~<h1>.*?</h1><p>(.*?)</p>~s', $h)); $res = txt(acha('~name="description" content="([^"]*)"~', $h));
  return ['slug' => $s, 'titulo' => txt(acha('~<section class="hero[^>]*aria-label="([^"]*)"~', $h)), 'seo' => txt(acha('~<title>(.*?)</title>~s', $h)), 'resumo' => $res,
    'lead' => $lead === $res ? '' : $lead, 'tema' => txt(acha('~<small>(.*?)</small>~s', $c)) ?: 'Gestão', 'autor' => txt(acha('~Por <b>(.*?)</b>~s', $h)) ?: 'Perennia',
    'data' => acha('~"datePublished":"(\d{4}-\d\d-\d\d)~', $h) ?: '2026-12-22', 'corpo' => trim($corpo), 'pdf' => acha('~<a class="nx-pdf" href="([^"]+)"~', $h), 'foto' => '', 'status' => 'publicado', 'fixo' => true];
}
function artigo(string $s): ?array {
  if (!slug_ok($s)) return null;
  $j = ler_json(arq_json($s)); if (!$j) return ler_fixo($s);
  $j['fixo'] = false; $j['base'] = is_file(arq_fixo($s)); $j['pdf'] = 'artigo-pdf/perennia-' . $s . '.pdf?v=' . substr(md5((string)($j['alterado'] ?? '')), 0, 8);
  return $j;
}
function artigos(bool $so_publicados): array {
  static $lidos = null;
  if ($lidos === null || !$so_publicados) {
    $lidos = []; $n = 0;
    foreach (glob(DADOS . '/artigos/*.json') ?: [] as $f) { $s = basename($f, '.json'); if (!is_file(arq_fixo($s)) && ($a = artigo($s))) $lidos[$s] = $a + ['ordem' => 0]; }
    $fx = array_keys(cartoes_fixos());
    foreach (glob(RAIZ . '/insights-*.html') ?: [] as $f) if (!in_array($s = substr(basename($f, '.html'), 9), $fx, true)) $fx[] = $s;
    foreach ($fx as $s) if ($a = artigo($s)) $lidos[$s] = $a + ['ordem' => ++$n];
    uasort($lidos, fn($a, $b) => [$b['data'], $a['ordem'], $b['criado'] ?? ''] <=> [$a['data'], $b['ordem'], $a['criado'] ?? '']);
  }
  return $so_publicados ? array_filter($lidos, fn($a) => $a['status'] === 'publicado') : $lidos;
}

// ---------- limpeza do texto: só passa o que está nesta lista ----------
function limpar(string $h): string {
  if (strlen($h) > 900000) throw new RuntimeException('Texto grande demais.');
  $d = new DOMDocument(); $antes = libxml_use_internal_errors(true);
  $d->loadHTML('<?xml encoding="utf-8"?><html><body>' . $h . '</body></html>', LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($antes);
  $b = $d->getElementsByTagName('body')->item(0); if (!$b) return '';
  $sai = ''; $solto = '';
  $fecha = function () use (&$sai, &$solto) { if (trim(str_replace("\u{00A0}", ' ', strip_tags($solto))) !== '') $sai .= '<p>' . trim($solto) . "</p>\n"; $solto = ''; };
  foreach (iterator_to_array($b->childNodes) as $n) { $t = no_limpo($n, false); if ($t === '') continue; if (preg_match('~^\s*<(p|h2|h3|ul|ol|div|figure|table)\b~', $t)) { $fecha(); $sai .= $t; } else $solto .= $t; }
  $fecha(); return trim($sai);
}
function no_limpo(DOMNode $n, bool $fig): string {
  if ($n instanceof DOMText) return e((string)preg_replace('/\s+/u', ' ', $n->data));
  if (!$n instanceof DOMElement) return '';
  $t = strtolower($n->tagName);
  if (in_array($t, ['script','style','iframe','object','embed','svg','math','template','noscript','form','input','button','select','textarea','link','meta','title','head'], true)) return '';
  $cls = implode(' ', array_filter(preg_split('/\s+/', $n->getAttribute('class')) ?: [], fn($c) => in_array($c, ['nx-dest','nx-resumo','nx-tb','nx-inf','nx-pilha','nx-leg','nx-bar','nx-duo','w','n','o'], true)));
  $dentro = $fig || $t === 'figure';
  $f = ''; foreach (iterator_to_array($n->childNodes) as $c) $f .= no_limpo($c, $dentro);
  $t = ['h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3', 'blockquote' => 'p'][$t] ?? $t;
  if (!$dentro) $t = ['b' => 'strong', 'i' => 'em'][$t] ?? $t;
  $peso = preg_match('/font-weight:\s*(bold|[6-9]00)/i', $n->getAttribute('style'));
  $vazio = trim(str_replace("\u{00A0}", ' ', strip_tags($f))) === '';
  $c = $cls !== '' ? ' class="' . $cls . '"' : '';
  $bloco = (bool)preg_match('~<(p|h2|h3|ul|ol|div|table|figure)\b~', $f);
  switch ($t) {
    case 'br': return '<br>';
    case 'strong': case 'em': case 'small': case 'b': case 'i': return $vazio && !$fig ? $f : ($bloco ? $f : "<$t$c>$f</$t>");
    case 'span': return $fig ? "<span>$f</span>" : ($peso && !$vazio && !$bloco ? "<strong>$f</strong>" : $f);
    case 'u': return $fig && preg_match('/^(flex:[\d.]+;|width:[\d.]+%;)?background:#[0-9A-Fa-f]{6}$/', $n->getAttribute('style'), $m) ? '<u style="' . $m[0] . '">' . $f . '</u>' : $f;
    case 'a': $u = trim($n->getAttribute('href')); return !$vazio && !$bloco && preg_match('~^(https?://|mailto:|insights-[a-z0-9-]+$|(?:solucoes|reforma-tributaria|metodo-legacy|sobre)(?:#[a-z0-9-]+)?$)~i', $u) ? '<a href="' . e($u) . '"' . (preg_match('~^https?://(?!perenniaconsultoria\.com\.br)~i', $u) ? ' rel="noopener"' : '') . ">$f</a>" : $f;
    case 'p': return $vazio ? '' : ($bloco ? $f : "<p$c>" . trim($f) . "</p>\n");
    case 'h2': case 'h3': return $vazio ? '' : "<$t>" . trim(strip_tags($f, '<em><br>')) . "</$t>\n";
    case 'ul': case 'ol': return $vazio ? '' : "<$t$c>" . trim($f) . "</$t>\n";
    case 'li': return $vazio ? '' : '<li>' . trim((string)preg_replace(['~</p>\s*<p[^>]*>~', '~</?p[^>]*>~'], ['<br>', ''], $f)) . '</li>';
    case 'table': $r = $vazio ? '' : "<table>$f</table>"; $pai = $n->parentNode; $ja = $pai instanceof DOMElement && str_contains($pai->getAttribute('class'), 'nx-tb'); return $r === '' || $ja ? $r : '<div class="nx-tb" tabindex="0" role="region" aria-label="Tabela">' . $r . "</div>\n";
    case 'thead': case 'tbody': case 'tr': return "<$t>" . trim($f) . "</$t>";
    case 'th': case 'td': $s = $n->getAttribute('scope'); return "<$t" . (in_array($s, ['col', 'row'], true) ? " scope=\"$s\"" : '') . $c . '>' . trim((string)preg_replace(['~</p>\s*<p[^>]*>~', '~</?p[^>]*>~'], ['<br>', ''], $f)) . "</$t>";
    case 'figure': return "<figure$c>$f</figure>\n";
    case 'figcaption': return "<figcaption>$f</figcaption>";
    case 'div':
      if ($fig || preg_match('/\bnx-/', $cls)) { $x = ''; if (str_contains($cls, 'nx-tb')) $x = ' tabindex="0" role="region" aria-label="' . e($n->getAttribute('aria-label') ?: 'Tabela') . '"'; elseif (str_contains($cls, 'nx-pilha')) $x = ' aria-hidden="true"'; return "<div$c$x>$f</div>" . ($fig ? '' : "\n"); }
      return $vazio ? '' : ($bloco ? $f : '<p>' . trim($f) . "</p>\n");
  }
  return $f;
}

// ---------- Word (.docx) para texto do site ----------
function ler_word(string $arq): array {
  $z = new ZipArchive(); if ($z->open($arq, ZipArchive::RDONLY) !== true) throw new RuntimeException('Não consegui abrir. Envie um arquivo do Word no formato .docx.');
  $pega = function (string $n) use ($z) { $s = $z->statName($n); if (!$s) return ''; if ($s['size'] > 25000000) throw new RuntimeException('Documento grande demais.'); return (string)$z->getFromName($n); };
  $x = $pega('word/document.xml'); if ($x === '') throw new RuntimeException('Esse arquivo não parece ser um Word .docx.');
  $est = $pega('word/styles.xml'); $num = $pega('word/numbering.xml'); $img = false; for ($i = 0; $i < $z->numFiles; $i++) if (str_starts_with((string)$z->getNameIndex($i), 'word/media/')) $img = true; $z->close();
  $abre = function (string $s): DOMXPath { $d = new DOMDocument(); if ($s === '' || stripos($s, '<!DOCTYPE') !== false || !@$d->loadXML($s, LIBXML_NONET | LIBXML_COMPACT)) $d->loadXML('<v/>'); $p = new DOMXPath($d); $p->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'); return $p; };
  $X = $abre($x); $E = $abre($est); $N = $abre($num);
  $nivel = []; foreach ($E->query('//w:style') as $s) { $nm = strtolower((string)$E->evaluate('string(w:name/@w:val)', $s)); $id = (string)$E->evaluate('string(@w:styleId)', $s); $lv = (string)$E->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $s); if ($nm === 'title') $nivel[$id] = 0; elseif (preg_match('/^heading (\d)/', $nm, $m)) $nivel[$id] = (int)$m[1]; elseif ($lv !== '' && (int)$lv < 9) $nivel[$id] = (int)$lv + 1; }
  $ord = []; foreach ($N->query('//w:num') as $n) { $a = (string)$N->evaluate('string(w:abstractNumId/@w:val)', $n); $ord[(string)$N->evaluate('string(@w:numId)', $n)] = (string)$N->evaluate('string(//w:abstractNum[@w:abstractNumId="' . (int)$a . '"]/w:lvl[@w:ilvl="0"]/w:numFmt/@w:val)') !== 'bullet'; }
  $liga = fn(string $v): bool => !in_array($v, ['0', 'false', 'none'], true);
  $corrida = function (DOMNode $p) use ($X, $liga): array { $h = ''; $tb = true; $abertoB = false;
    foreach ($X->query('.//w:r[not(ancestor::w:del)]', $p) as $r) { $t = ''; foreach ($r->childNodes as $c) { if ($c->nodeName === 'w:t') $t .= $c->textContent; elseif ($c->nodeName === 'w:tab') $t .= ' '; elseif ($c->nodeName === 'w:br' || $c->nodeName === 'w:cr') $t .= "\n"; }
      if ($t === '') continue; $b = $X->query('w:rPr/w:b', $r)->item(0); $neg = $b instanceof DOMElement && $liga($b->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val') ?: '1');
      if (trim($t) !== '' && !$neg) $tb = false; $s = nl2br(e($t), false); if ($neg && !$abertoB) { $h .= '<strong>'; $abertoB = true; } if (!$neg && $abertoB && trim($t) !== '') { $h .= '</strong>'; $abertoB = false; } $h .= $s; }
    if ($abertoB) $h .= '</strong>'; return [$h, $tb]; };
  $h = ''; $lista = ''; $titulo = ''; $q = 0; $fecha = function () use (&$h, &$lista) { if ($lista !== '') { $h .= "</$lista>"; $lista = ''; } };
  foreach ($X->query('/w:document/w:body/*') as $n) {
    if ($n->nodeName === 'w:tbl') { $fecha(); $h .= '<table>'; $i = 0; foreach ($X->query('w:tr', $n) as $tr) { $h .= $i === 0 ? '<thead><tr>' : ($i === 1 ? '<tbody>' : '') . '<tr>'; $k = 0; foreach ($X->query('w:tc', $tr) as $tc) { $ps = []; foreach ($X->query('.//w:p', $tc) as $p) if (($v = $corrida($p)[0]) !== '') $ps[] = $v; $v = implode('<br>', $ps); if ($i === 0 || $k === 0) $v = strip_tags($v, '<br>'); $h .= $i === 0 ? "<th scope=\"col\">$v</th>" : ($k === 0 ? "<th scope=\"row\">$v</th>" : "<td>$v</td>"); $k++; } $h .= $i === 0 ? '</tr></thead>' : '</tr>'; $i++; } $h .= ($i > 1 ? '</tbody>' : '') . '</table>'; continue; }
    if ($n->nodeName !== 'w:p') continue; [$t, $tb] = $corrida($n); $puro = txt(str_replace('<br>', ' ', $t)); if ($puro === '') continue; $q++;
    $id = (string)$X->evaluate('string(w:pPr/w:pStyle/@w:val)', $n); $lv = $nivel[$id] ?? null; $nid = (string)$X->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $n);
    if ($titulo === '' && $q === 1 && mb_strlen($puro) <= 160) { $titulo = $puro; continue; }
    if ($lv !== null) { $fecha(); $tg = $lv <= 2 ? 'h2' : 'h3'; $h .= "<$tg>" . e($puro) . "</$tg>"; continue; }
    if (($nid !== '' && $nid !== '0') || preg_match('/^[•·▪]\s*/u', $puro)) { $tg = ($ord[$nid] ?? false) ? 'ol' : 'ul'; if ($lista !== $tg) { $fecha(); $h .= "<$tg>"; $lista = $tg; } $h .= '<li>' . preg_replace('/^((?:<strong>)?)[•·▪]\s*/u', '$1', $t) . '</li>'; continue; }
    $fecha(); if ($tb && mb_strlen($puro) <= 110 && !preg_match('/[.;,]$/u', $puro)) $h .= '<h2>' . e($puro) . '</h2>'; else $h .= "<p>$t</p>";
  }
  $fecha(); return ['titulo' => $titulo, 'corpo' => limpar($h), 'imagens' => $img];
}

// ---------- foto da capa ----------
function arq_foto(string $s): string { return DADOS . '/fotos/' . $s . '.jpg'; }
function capas(): array { static $c = null; if ($c === null) { $c = []; foreach (glob(RAIZ . '/assets/blog/*.jpg') ?: [] as $f) $c[] = basename($f, '.jpg'); } return $c; }
/** Foto escolhida, a do próprio artigo, a de um artigo do mesmo tema ou, por fim, uma da galeria. */
function capa_de(array $a): string {
  $f = $a['foto'] ?? ''; $s = $a['slug']; $c = capas();
  if ($f === 'propria' && is_file(arq_foto($s))) return 'propria'; if (in_array($f, $c, true)) return $f; if (in_array($s, $c, true)) return $s;
  foreach (cartoes_fixos() as $k => $h) if (in_array($k, $c, true) && txt(acha('~<small>(.*?)</small>~s', $h)) === $a['tema']) return $k;
  return $c ? $c[crc32($s) % count($c)] : '';
}
function foto_url(array $a): string {
  if (!empty($a['foto_url'])) return $a['foto_url']; $c = capa_de($a); if ($c === '') return '';
  return $c === 'propria' ? 'artigo-foto/perennia-' . $a['slug'] . '.jpg?v=' . substr((string)hash_file('sha256', arq_foto($a['slug'])), 0, 10) : 'assets/blog/' . $c . '.jpg?v=' . substr((string)hash_file('sha256', RAIZ . '/assets/blog/' . $c . '.jpg'), 0, 10);
}
/** Recebe a foto enviada e devolve um JPG leve de 1200x800, já na posição certa. */
function prepara_foto(string $arq): string {
  $i = @getimagesize($arq); if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('A foto não foi aceita. Envie uma imagem JPG, PNG ou WebP.');
  if ($i[0] < 600 || $i[1] < 400) throw new RuntimeException('A foto é pequena demais. Use uma com pelo menos 600 por 400 pontos.'); if ($i[0] * $i[1] > 52000000) throw new RuntimeException('A foto é grande demais. Use uma de até 50 megapixels.');
  @ini_set('memory_limit', '768M'); $o = @imagecreatefromstring((string)file_get_contents($arq)); if (!$o) throw new RuntimeException('Não consegui abrir a foto. Tente outra.');
  if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { $r = [3 => 180, 6 => -90, 8 => 90][(int)((@exif_read_data($arq) ?: [])['Orientation'] ?? 1)] ?? 0; if ($r && ($g = imagerotate($o, $r, 0))) $o = $g; }
  $w = imagesx($o); $h = imagesy($o); $lw = min($w, (int)round($h * 1.5)); $lh = min($h, (int)round($w / 1.5)); $n = imagecreatetruecolor(1200, 800); imagefill($n, 0, 0, (int)imagecolorallocate($n, 255, 255, 255));
  imagecopyresampled($n, $o, 0, 0, intdiv($w - $lw, 2), (int)(($h - $lh) * .3), 1200, 800, $lw, $lh); imageinterlace($n, true); ob_start(); imagejpeg($n, null, 80); return (string)ob_get_clean();
}

// ---------- páginas ----------
function troca(string $re, string $novo, string $h): string { $r = preg_replace_callback($re, fn() => $novo, $h, 1, $n); if ($r === null || !$n) throw new RuntimeException('Modelo mudou: ' . $re); return $r; }
function icone(string $tema): string { foreach (cartoes_fixos() as $c) if (txt(acha('~<small>(.*?)</small>~s', $c)) === $tema && ($i = acha('~<svg viewBox="0 0 24 24">(.*?)</svg>~s', $c))) return $i; return '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>'; }
function minutos(array $a): int { return max(1, (int)round(count(preg_split('/\s+/u', txt(str_replace('<', ' <', $a['corpo']))) ?: []) / 200)); }
function linha_meta(array $a): string { // autor, data curta e tempo de leitura, igual aos cartões do site
  $m = ['jan.','fev.','mar.','abr.','mai.','jun.','jul.','ago.','set.','out.','nov.','dez.']; [$y, $b, $c] = array_map('intval', explode('-', $a['data']));
  return '<span class="nx-meta"><b>' . e($a['autor']) . '</b><time datetime="' . e($a['data']) . '">' . "$c {$m[$b - 1]} $y" . '</time><span>' . minutos($a) . ' min de leitura</span></span>';
}
function cartao(array $a): string {
  if (!empty($a['fixo']) && isset(cartoes_fixos()[$a['slug']])) return cartoes_fixos()[$a['slug']];
  return '<a class="nx-card" href="insights-' . $a['slug'] . '">' . (($f = foto_url($a)) !== '' ? '<span class="nx-foto"><img src="' . e($f) . '" alt="" width="900" height="600" loading="lazy" decoding="async"></span>' : '') . '<span class="nx-ico" aria-hidden="true"><svg viewBox="0 0 24 24">' . icone($a['tema']) . '</svg></span><small>' . e($a['tema']) . '</small><h3>' . e($a['titulo']) . '</h3><p>' . preg_replace('~R\$ (?=\d)~', "R$\u{00A0}", e($a['resumo'])) . '</p>' . linha_meta($a) . '<span class="nx-go">Ler artigo</span></a>';
}
function dados_ld(string $h, callable $f): string { return (string)preg_replace_callback('~(<script type="application/ld\+json">)(.*?)(</script>)~s', function ($m) use ($f) { $g = json_decode($m[2], true); if (!is_array($g)) return $m[0]; return $m[1] . json_encode($f($g), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . $m[3]; }, $h, 1); }
function mais_lendo(string $h, string $s): string { $c = []; foreach (artigos(true) as $k => $a) if ($k !== $s && count($c) < 2) $c[] = cartao($a); return troca('~(?<=<div class="nx-grid nx-g2">).*?(?=</div></div></div></section>)~s', implode("\n", $c), $h); }
function pagina_artigo(array $a): string {
  $s = $a['slug']; $proprio = is_file(arq_fixo($s)); $h = (string)file_get_contents(arq_fixo($proprio ? $s : MODELO)); $orig = $proprio ? ler_fixo($s) : null;
  $u = SITE . 'insights-' . $s; $mesmo = $orig && $orig['titulo'] === $a['titulo'];
  $tit = $mesmo ? $orig['seo'] : (mb_strlen($a['titulo']) <= 49 ? $a['titulo'] . ' | Perennia' : $a['titulo']); $lead = ($a['lead'] ?? '') ?: $a['resumo'];
  $foto = foto_url($a); $fabs = str_starts_with($foto, 'data:') ? '' : SITE . $foto; if ($foto !== '') $h = troca('~(?<=property="og:image" content=")[^"]*~', e($fabs), $h);
  $h = troca('~<title>.*?</title>~s', '<title>' . e($tit) . '</title>', $h);
  foreach (['name="description"' => $a['resumo'], 'property="og:title"' => $tit, 'property="og:description"' => $a['resumo'], 'property="og:url"' => $u] as $k => $v) $h = troca('~(?<=' . $k . ' content=")[^"]*~', e($v), $h);
  $h = troca('~(?<=rel="canonical" href=")[^"]*~', $u, $h);
  $autor = $a['autor'] === 'Perennia' ? ['@id' => SITE . '#empresa'] : ['@type' => 'Person', 'name' => $a['autor'], 'url' => SITE . 'sobre', 'worksFor' => ['@id' => SITE . '#empresa']] + ($a['autor'] === 'Joana Teixeira' ? ['@id' => SITE . 'sobre#joana-teixeira', 'jobTitle' => 'Sócia da Perennia Consultoria Empresarial'] : []);
  $h = dados_ld($h, function ($g) use ($a, $u, $autor, $fabs) { foreach ($g['@graph'] ?? [] as $i => $n) {
    if (($n['@type'] ?? '') === 'BlogPosting') $g['@graph'][$i] = ['headline' => $a['titulo'], 'description' => $a['resumo'], 'url' => $u, 'mainEntityOfPage' => $u, 'datePublished' => $a['data'], 'dateModified' => max($a['data'], substr((string)($a['alterado'] ?? ''), 0, 10)), 'articleSection' => $a['tema'], 'author' => $autor, 'image' => $fabs, 'encoding' => ['@type' => 'MediaObject', 'contentUrl' => SITE . $a['pdf'], 'encodingFormat' => 'application/pdf']] + $n;
    if (($n['@type'] ?? '') === 'BreadcrumbList') $g['@graph'][$i]['itemListElement'][2] = ['@type' => 'ListItem', 'position' => 3, 'name' => $a['titulo'], 'item' => $u]; } return $g; });
  $h = troca('~(?<=<section class="hero )([^>]*aria-label=")[^"]*~', acha('~<section class="hero ([^>]*aria-label=")~', $h) . e($a['titulo']), $h);
  $h = troca('~(?<=<span class="ks-kicker">).*?(?=</span>)~s', e(mb_strtoupper($a['tema'])), $h);
  if (!$mesmo) { $p = explode(': ', $a['titulo'], 2); $h = troca('~(?<=<h1>).*?(?=</h1>)~s', count($p) === 2 ? e($p[0]) . ':<br><em>' . e($p[1]) . '</em>' : e($a['titulo']), $h); }
  $h = troca('~(?<=</h1>)<p>.*?</p>~s', '<p>' . e($lead) . '</p>', $h);
  $h = troca('~(?<=<p class="hv-local">).*?(?=</p>)~s', 'Por <b>' . e($a['autor']) . '</b><br>' . data_br($a['data']), $h);
  $min = minutos($a);
  $baixar = '<a class="nx-pdf" href="' . e($a['pdf']) . '" download="perennia-' . $s . '.pdf"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7.5 11l4.5 4.5L16.5 11M5 20h14"/></svg>Baixar em PDF</a>';
  $h = troca('~(?<=<article class="nx-art">).*?(?=<div class="nx-src">)~s', ($foto !== '' ? '<figure class="nx-capa"><img src="' . e($foto) . '" alt="" width="900" height="600" decoding="async"></figure>' : '') . '<div class="nx-top"><span>Leitura de ' . $min . ' minuto' . ($min > 1 ? 's' : '') . "</span>$baixar</div>\n" . preg_replace('~R\$ (?=\d)~', "R$\u{00A0}", $a['corpo']) . "\n", $h);
  if (!$proprio) $h = troca('~(?<=<div class="nx-src">).*?(?=</div>)~s', 'Conteúdo publicado em ' . data_br($a['data']) . '. Conteúdo informativo, que não substitui a análise do caso concreto.', $h);
  if ($a['autor'] !== 'Joana Teixeira') $h = (string)preg_replace('~<div class="nx-autor">.*?</div>~s', '', $h); // a apresentação da autora só vale nos textos dela
  return mais_lendo($h, $s);
}
function pagina_blog(): string {
  $h = (string)file_get_contents(RAIZ . '/insights.html'); $l = artigos(true);
  $h = troca('~(?<=<div class="nx-grid">).*?(?=</div></div></section>)~s', implode("\n", array_map('cartao', $l)), $h);
  return dados_ld($h, function ($g) use ($l) { foreach ($g['@graph'] ?? [] as $i => $n) if (($n['@type'] ?? '') === 'Blog') $g['@graph'][$i]['blogPost'] = array_values(array_map(fn($a) => ['@type' => 'BlogPosting', 'headline' => $a['titulo'], 'url' => SITE . 'insights-' . $a['slug'], 'datePublished' => $a['data']], $l)); return $g; });
}
function mapa_site(): string {
  $x = (string)file_get_contents(RAIZ . '/sitemap.xml'); $novo = '';
  foreach (artigos(false) as $s => $a) { if ($a['fixo']) continue; $x = (string)preg_replace('~\s*<url><loc>[^<]*/insights-' . $s . '</loc>.*?</url>~s', '', $x); if ($a['status'] === 'publicado') $novo .= '  <url><loc>' . SITE . 'insights-' . $s . '</loc><lastmod>' . substr((string)$a['alterado'], 0, 10) . "</lastmod></url>\n"; }
  return str_replace('</urlset>', $novo . '</urlset>', $x);
}
