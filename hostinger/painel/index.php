<?php
// Painel da Perennia: contatos da newsletter e artigos do blog.
declare(strict_types=1);
define('PERENNIA', 1);
require __DIR__ . '/lib.php'; require __DIR__ . '/pdf.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow'); header('Content-Type: text/html; charset=utf-8'); header('Referrer-Policy: no-referrer');
$json = ($_SERVER['HTTP_X_PAINEL'] ?? '') === '1';
$P = fn(string $n): string => is_string($_POST[$n] ?? null) ? trim($_POST[$n]) : '';
$G = fn(string $n): string => is_string($_GET[$n] ?? null) ? $_GET[$n] : '';
function ir(string $q = ''): never { header('Location: /painel/' . $q, true, 303); exit; }
function responde(array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function acesso(): array { return ler_json(DADOS . '/acesso.json') + ['usuarios' => [], 'convites' => []]; }
function novo_convite(array &$a): string { $t = bin2hex(random_bytes(20)); $a['convites'] = array_values(array_filter($a['convites'], fn($c) => $c['ate'] > time())); $a['convites'][] = ['h' => hash('sha256', $t), 'ate' => time() + 7 * 86400]; return SITE . 'painel/?convite=' . $t; }
function convite_ok(array $a, string $t): bool { if ($t === '') return false; $h = hash('sha256', $t); foreach ($a['convites'] as $c) if (hash_equals($c['h'], $h) && $c['ate'] > time()) return true; return false; }
function limite(string $quem, int $max, bool $soma): bool { return com_trava(function () use ($quem, $max, $soma) { $f = DADOS . '/tentativas.json'; $d = ler_json($f); foreach ($d as $k => $v) { $d[$k] = array_values(array_filter($v, fn($t) => $t > time() - 900)); if (!$d[$k]) unset($d[$k]); } $k = hash('sha256', $quem); $ok = count($d[$k] ?? []) < $max; if ($soma) { $d[$k][] = time(); gravar_json($f, $d); } return $ok; }); }
function registro(string $t): void { $f = pasta(DADOS) . '/registro.txt'; if (is_file($f) && filesize($f) > 500000) @rename($f, $f . '.1'); file_put_contents($f, date('d/m/Y H:i:s') . ' ' . str_replace(["\r", "\n"], ' ', $t) . "\n", FILE_APPEND | LOCK_EX); @chmod($f, 0600); }

try {
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '21600'); session_save_path(pasta(DADOS . '/sessoes')); session_name('painel');
session_set_cookie_params(['lifetime' => 0, 'path' => '/painel/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']); session_start();
$_SESSION['t'] ??= bin2hex(random_bytes(24));
$A = acesso(); $eu = null;
if (isset($_SESSION['u'])) { foreach ($A['usuarios'] as $u) if ($u['email'] === $_SESSION['u'] && hash_equals(substr(hash('sha256', $u['senha']), 0, 20), (string)$_SESSION['v'])) $eu = $u; if (!$eu || ($_SESSION['uso'] ?? 0) < time() - 21600) { $eu = null; unset($_SESSION['u'], $_SESSION['v']); } else $_SESSION['uso'] = time(); }
$post = $_SERVER['REQUEST_METHOD'] === 'POST'; $acao = $P('acao'); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$entra = function (array $u) { session_regenerate_id(true); $_SESSION = ['t' => bin2hex(random_bytes(24)), 'u' => $u['email'], 'v' => substr(hash('sha256', $u['senha']), 0, 20), 'uso' => time()]; };
if ($G('token') === '1') responde(['t' => $_SESSION['t'], 'dentro' => (bool)$eu]);
if ($post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) responde(['ok' => false, 'erro' => 'Arquivo grande demais para o servidor.'], 413);
if ($post && !hash_equals($_SESSION['t'], $P('t'))) { if ($json) responde(['ok' => false, 'erro' => 'A página ficou aberta por muito tempo. Tente de novo.', 'token' => true], 403); $_SESSION['aviso'] = ['e', 'A página ficou aberta por muito tempo. Tente de novo.']; ir(); }
$avisa = function (string $t, bool $erro = false) { $_SESSION['aviso'] = [$erro ? 'e' : 'k', $t]; };

// ---------- entrada ----------
if (!$eu) {
  if (!$A['usuarios'] && !is_file(DADOS . '/convite.txt')) com_trava(function () { if (is_file(DADOS . '/convite.txt')) return; $a = acesso(); if ($a['usuarios']) return; $l = novo_convite($a); gravar_json(DADOS . '/acesso.json', $a); gravar(DADOS . '/convite.txt', "Primeiro acesso ao painel (vale por 7 dias, uma vez só):\r\n" . $l . "\r\n"); });
  if ($post && $json) responde(['ok' => false, 'erro' => 'Sua sessão terminou. Abra o painel em outra aba, entre e clique em salvar de novo aqui. Seu texto continua nesta página.', 'sessao' => true], 401);
  if ($post && $acao === 'entrar') {
    $m = strtolower($P('email')); if (!limite('ip' . $ip, 10, false) || !limite('u' . $m, 25, false)) { $avisa('Muitas tentativas. Espere 15 minutos e tente de novo.', true); ir(); }
    $u = null; foreach ($A['usuarios'] as $x) if ($x['email'] === $m) $u = $x;
    $ok = password_verify((string)($_POST['senha'] ?? ''), $u['senha'] ?? '$2y$12$qB8v6G6Kto36getYH6yoHO.kU9T6PChMr7Bib6I8JQfgWjJN52KOG');
    if (!$u || !$ok) { limite('ip' . $ip, 10, true); limite('u' . $m, 25, true); registro('entrada recusada de ' . $ip); $avisa('E-mail ou senha incorretos.', true); ir(); }
    $entra($u); registro('entrou ' . $m . ' de ' . $ip); ir();
  }
  if ($post && $acao === 'criar') {
    $c = $P('convite'); $m = strtolower($P('email')); $n = mb_substr($P('nome'), 0, 60); $s = (string)($_POST['senha'] ?? ''); $er = '';
    if (!limite('ip' . $ip, 10, false)) $er = 'Muitas tentativas. Espere 15 minutos.'; elseif (!convite_ok($A, $c)) { limite('ip' . $ip, 10, true); $er = 'Este convite não vale mais. Peça um novo.'; }
    elseif ($n === '' || !filter_var($m, FILTER_VALIDATE_EMAIL)) $er = 'Confira o nome e o e-mail.'; elseif (mb_strlen($s) < 10 || strlen($s) > 72) $er = 'A senha precisa ter pelo menos 10 caracteres.'; elseif ($s !== (string)($_POST['senha2'] ?? '')) $er = 'As duas senhas não são iguais.';
    if ($er !== '') { $avisa($er, true); ir('?convite=' . rawurlencode($c)); }
    $u = com_trava(function () use ($c, $m, $n, $s) { $a = acesso(); if (!convite_ok($a, $c)) return null; $h = hash('sha256', $c); $a['convites'] = array_values(array_filter($a['convites'], fn($x) => $x['h'] !== $h)); $u = ['nome' => $n, 'email' => $m, 'senha' => password_hash($s, PASSWORD_BCRYPT, ['cost' => 12]), 'desde' => date('Y-m-d')]; $a['usuarios'] = array_values(array_filter($a['usuarios'], fn($x) => $x['email'] !== $m)); $a['usuarios'][] = $u; gravar_json(DADOS . '/acesso.json', $a); @unlink(DADOS . '/convite.txt'); return $u; });
    if (!$u) { $avisa('Este convite não vale mais. Peça um novo.', true); ir(); }
    $entra($u); registro('acesso criado ' . $m . ' de ' . $ip); $avisa('Pronto, seu acesso está criado.'); ir();
  }
  if ($post) ir();
  topo('Entrar', null, '');
  $t = e($_SESSION['t']);
  if (convite_ok($A, $G('convite'))) echo '<div class="caixa"><h1>Crie seu acesso</h1><p class="s">Escolha uma senha só sua. Você vai usar este e-mail e esta senha para entrar no painel.</p><form method="post" action="/painel/"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="acao" value="criar"><input type="hidden" name="convite" value="' . e($G('convite')) . '"><label>Seu nome<input name="nome" required maxlength="60" autocomplete="name"></label><label>E-mail<input type="email" name="email" required maxlength="120" autocomplete="username"></label><label>Senha <small>(pelo menos 10 caracteres)</small><input type="password" name="senha" required minlength="10" maxlength="72" autocomplete="new-password"></label><label>Repita a senha<input type="password" name="senha2" required minlength="10" maxlength="72" autocomplete="new-password"></label><button class="b">Criar acesso</button></form></div>';
  else echo '<div class="caixa"><h1>Painel</h1><p class="s">' . ($G('convite') !== '' ? 'Este convite não vale mais. Peça um novo ou entre com sua senha.' : 'Entre para ver os contatos e publicar no blog.') . '</p><form method="post" action="/painel/"><input type="hidden" name="t" value="' . $t . '"><input type="hidden" name="acao" value="entrar"><label>E-mail<input type="email" name="email" required autocomplete="username"></label><label>Senha<input type="password" name="senha" required autocomplete="current-password"></label><button class="b">Entrar</button></form></div>';
  fim_pagina(); exit;
}
$p = $G('p') ?: 'contatos';

// ---------- contatos ----------
function contatos(): array { $f = CONTATOS . '/contatos.csv'; if (!is_file($f)) return []; $r = []; foreach (preg_split('/\r?\n/', (string)file_get_contents($f)) ?: [] as $i => $l) { if ($i === 0 || trim($l) === '') continue; $c = explode(';', $l); $r[] = ['id' => hash('sha256', $l), 'data' => $c[0] ?? '', 'email' => $c[1] ?? '', 'fone' => $c[2] ?? '', 'cnpj' => $c[3] ?? '']; } return array_reverse($r); }
if ($p === 'baixar') { header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="contatos-perennia-' . date('Y-m-d') . '.csv"'); registro('baixou contatos ' . $eu['email']); $f = CONTATOS . '/contatos.csv'; if (is_file($f)) readfile($f); else echo "\xEF\xBB\xBFData;E-mail;WhatsApp;CNPJ;Aceite\r\n"; exit; }
if ($post && $acao === 'excluir_contato') {
  $t = is_dir(CONTATOS) ? fopen(CONTATOS . '/trava', 'c') : false; $n = 0; if ($t && flock($t, LOCK_EX)) { $f = CONTATOS . '/contatos.csv'; $ls = is_file($f) ? (preg_split('/\r?\n/', (string)file_get_contents($f)) ?: []) : []; $fica = []; foreach ($ls as $i => $l) { if ($l === '') continue; if ($i > 0 && hash_equals(hash('sha256', $l), $P('id'))) { $n++; continue; } $fica[] = $l; } if ($n) gravar($f, implode("\r\n", $fica) . "\r\n"); flock($t, LOCK_UN); }
  registro('excluiu contato ' . $eu['email']); $avisa($n ? 'Contato excluído.' : 'Esse contato já não estava na lista.', !$n); ir();
}

// ---------- artigos ----------
$do_form = function () use ($P): array {
  $tema = $P('tema') === '+' ? $P('tema2') : $P('tema');
  return ['titulo' => trim((string)preg_replace('/\s+/u', ' ', $P('titulo'))), 'tema' => mb_substr($tema, 0, 40), 'resumo' => trim((string)preg_replace('/\s+/u', ' ', $P('resumo'))), 'lead' => trim((string)preg_replace('/\s+/u', ' ', $P('lead'))), 'autor' => $P('autor'), 'data' => $P('data'), 'foto' => $P('foto') === 'propria' || in_array($P('foto'), capas(), true) ? $P('foto') : '', 'corpo' => limpar($P('corpo'))];
};
$foto_env = function (): ?string { $f = $_FILES['foto_env'] ?? null; if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null; if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 20000000 || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('A foto não chegou. Envie uma imagem de até 20 MB.'); return prepara_foto($f['tmp_name']); };
if ($post && $acao === 'word') { $f = $_FILES['word'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) responde(['ok' => false, 'erro' => 'O arquivo não chegou. Tente de novo.'], 422); if ($f['size'] > 15000000) responde(['ok' => false, 'erro' => 'O arquivo passa de 15 MB.'], 422); try { responde(['ok' => true] + ler_word($f['tmp_name'])); } catch (RuntimeException $x) { responde(['ok' => false, 'erro' => $x->getMessage()], 422); } }
if ($post && $acao === 'previa') { $a = $do_form(); $s = slug_ok($P('slug')) ? $P('slug') : 'previa'; if (!preg_match('/^\d{4}-\d\d-\d\d$/', $a['data'])) $a['data'] = date('Y-m-d'); if ($fb = $foto_env()) $a['foto_url'] = 'data:image/jpeg;base64,' . base64_encode($fb); elseif ($a['foto'] === 'propria' && is_file(arq_foto($s))) $a['foto_url'] = 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents(arq_foto($s))); $h = pagina_artigo($a + ['slug' => $s, 'pdf' => '#', 'alterado' => date('c')]); echo str_replace(['<head>', '</body>'], ['<head><base href="/"><meta name="robots" content="noindex">', '<div style="position:fixed;z-index:9999;left:0;right:0;bottom:0;padding:12px;text-align:center;font:600 15px Arial;background:#C9A86A;color:#14301F">Prévia: ainda não está publicado assim. Feche esta aba para voltar.</div></body>'], $h); exit; }
if ($post && $acao === 'salvar') {
  $n = $do_form(); $pub = $P('status') === 'publicado'; $er = [];
  if (mb_strlen($n['titulo']) < 5 || mb_strlen($n['titulo']) > 160) $er[] = 'Escreva o título (até 160 letras).';
  if (!checkdate((int)substr($n['data'], 5, 2), (int)substr($n['data'], 8, 2), (int)substr($n['data'], 0, 4)) || !preg_match('/^\d{4}-\d\d-\d\d$/', $n['data'])) $er[] = 'Confira a data.'; elseif ($n['data'] > date('Y-m-d')) $er[] = 'A data não pode ser depois de hoje.';
  if (!in_array($n['autor'], ['Joana Teixeira', 'Patrícia Teixeira', 'Perennia'], true)) $er[] = 'Escolha quem assina.';
  if (mb_strlen($n['resumo']) > 200 || mb_strlen($n['lead']) > 300) $er[] = 'O resumo ou a frase do topo está longo demais.';
  if ($pub) { if ($n['tema'] === '') $er[] = 'Escolha o tema.'; if (mb_strlen($n['resumo']) < 20) $er[] = 'Escreva o resumo.'; if (mb_strlen(txt($n['corpo'])) < 200) $er[] = 'O texto do artigo está muito curto.'; }
  $f = $_FILES['pdf'] ?? null; $env = null;
  if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) { if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 15000000 || !is_uploaded_file($f['tmp_name']) || !str_starts_with((string)file_get_contents($f['tmp_name'], false, null, 0, 5), '%PDF-')) $er[] = 'O PDF não foi aceito. Envie um arquivo PDF de até 15 MB.'; else $env = (string)file_get_contents($f['tmp_name']); }
  $fb = null; try { $fb = $foto_env(); } catch (RuntimeException $q) { $er[] = $q->getMessage(); }
  if ($er) responde(['ok' => false, 'erro' => implode(' ', $er)], 422);
  $s = com_trava(function () use ($n, $pub, $env, $fb, $P, $eu) {
    $s = $P('slug'); $ant = $s !== '' ? artigo($s) : null; if ($s !== '' && !$ant) throw new RuntimeException('Artigo não encontrado.');
    if ($s === '') { $b = slug($n['titulo']) ?: 'artigo'; $s = $b; for ($i = 2; is_file(arq_json($s)) || is_file(arq_fixo($s)); $i++) $s = $b . '-' . $i; }
    if ($ant && !$pub && $ant['status'] === 'publicado') $pub = $P('confirma') === 'tirar' ? false : throw new RuntimeException('Este artigo está no ar. Use “Tirar do ar” na lista ou salve publicando.');
    $j = $n + ['slug' => $s, 'status' => $pub ? 'publicado' : 'rascunho', 'criado' => $ant['criado'] ?? date('c'), 'alterado' => date('c'), 'por' => $eu['email']];
    $proprio = $env !== null || (!empty($ant['pdf_enviado']) && $P('pdf_auto') !== '1' && is_file(arq_pdf($s))); $j['pdf_enviado'] = $proprio;
    if ($env !== null) gravar(arq_pdf($s), $env); elseif (!$proprio) gravar(arq_pdf($s), (new Pdf($j))->gerar());
    if ($fb !== null) { pasta(DADOS . '/fotos'); gravar(arq_foto($s), $fb); $j['foto'] = 'propria'; }
    pagina_artigo($j + ['pdf' => 'x']); // confere se a página monta antes de valer
    if (is_file(arq_json($s))) { pasta(DADOS . '/versoes'); $v = glob(DADOS . '/versoes/' . $s . '.*.json') ?: []; sort($v); foreach (array_slice($v, 0, max(0, count($v) - 9)) as $x) @unlink($x); copy(arq_json($s), DADOS . '/versoes/' . $s . '.' . date('YmdHis') . '.json'); }
    gravar_json(arq_json($s), $j); return $s;
  });
  registro(($pub ? 'publicou ' : 'salvou rascunho ') . $s . ' ' . $eu['email']); $avisa($pub ? 'Artigo publicado. Já está no blog.' : 'Rascunho salvo. Ele ainda não aparece no site.'); responde(['ok' => true, 'slug' => $s]);
}
if ($post && in_array($acao, ['tirar', 'voltar', 'excluir'], true)) {
  $s = $P('slug'); $a = artigo($s); if (!$a) { $avisa('Artigo não encontrado.', true); ir('?p=artigos'); }
  com_trava(function () use ($acao, $a, $s, $eu) {
    if ($acao === 'excluir') { if ($a['fixo'] || !empty($a['base'])) throw new RuntimeException('Este artigo faz parte do site. Use “Tirar do ar”.'); pasta(DADOS . '/lixeira'); rename(arq_json($s), DADOS . '/lixeira/' . date('YmdHis') . '-' . $s . '.json'); foreach ([arq_pdf($s) => '.pdf', arq_foto($s) => '.jpg'] as $q => $x) if (is_file($q)) @rename($q, DADOS . '/lixeira/' . date('YmdHis') . '-' . $s . $x); return; }
    if ($acao === 'voltar' && ($a['tema'] === '' || mb_strlen($a['resumo']) < 20 || mb_strlen(txt($a['corpo'])) < 200)) throw new RuntimeException('Complete o artigo antes de publicar.');
    unset($a['fixo'], $a['base'], $a['seo'], $a['pdf'], $a['ordem']); $a['corpo'] = limpar($a['corpo']); $a = ['status' => $acao === 'tirar' ? 'rascunho' : 'publicado', 'alterado' => date('c'), 'por' => $eu['email']] + $a + ['criado' => date('c'), 'pdf_enviado' => false];
    if (!is_file(arq_pdf($s))) gravar(arq_pdf($s), (new Pdf($a))->gerar()); gravar_json(arq_json($s), $a);
  });
  registro($acao . ' ' . $s . ' ' . $eu['email']); $avisa(['tirar' => 'Artigo fora do ar. Ele continua aqui como rascunho.', 'voltar' => 'Artigo publicado.', 'excluir' => 'Artigo excluído.'][$acao]); ir('?p=artigos');
}

// ---------- acessos ----------
if ($post && $acao === 'convidar') { $_SESSION['link'] = com_trava(function () { $a = acesso(); $l = novo_convite($a); gravar_json(DADOS . '/acesso.json', $a); return $l; }); registro('criou convite ' . $eu['email']); ir('?p=acessos'); }
if ($post && $acao === 'remover') { if ($P('email') === $eu['email']) $avisa('Você não pode remover o seu próprio acesso.', true); else { com_trava(function () use ($P) { $a = acesso(); $a['usuarios'] = array_values(array_filter($a['usuarios'], fn($u) => $u['email'] !== $P('email'))); gravar_json(DADOS . '/acesso.json', $a); }); registro('removeu acesso ' . $P('email') . ' por ' . $eu['email']); $avisa('Acesso removido.'); } ir('?p=acessos'); }
if ($post && $acao === 'senha') {
  $s = (string)($_POST['nova'] ?? ''); if (!limite('ip' . $ip, 10, false)) $avisa('Muitas tentativas. Espere 15 minutos.', true); elseif (!password_verify((string)($_POST['atual'] ?? ''), $eu['senha'])) { limite('ip' . $ip, 10, true); $avisa('A senha atual não confere.', true); } elseif (mb_strlen($s) < 10 || strlen($s) > 72) $avisa('A senha nova precisa ter pelo menos 10 caracteres.', true); elseif ($s !== (string)($_POST['nova2'] ?? '')) $avisa('As duas senhas novas não são iguais.', true);
  else { $u = com_trava(function () use ($s, $eu) { $a = acesso(); $r = null; foreach ($a['usuarios'] as $i => $u) if ($u['email'] === $eu['email']) { $a['usuarios'][$i]['senha'] = password_hash($s, PASSWORD_BCRYPT, ['cost' => 12]); $r = $a['usuarios'][$i]; } gravar_json(DADOS . '/acesso.json', $a); return $r; }); $entra($u); registro('trocou a senha ' . $eu['email']); $avisa('Senha trocada.'); } ir('?p=acessos');
}
if ($post && $acao === 'sair') { $_SESSION = []; session_destroy(); setcookie('painel', '', ['expires' => 1, 'path' => '/painel/']); ir(); }
if ($post) ir();

// ---------- telas ----------
if ($p === 'foto') { $s = $G('s'); if (!slug_ok($s) || !is_file(arq_foto($s))) { http_response_code(404); exit; } header('Content-Type: image/jpeg'); readfile(arq_foto($s)); exit; }
$T = '<input type="hidden" name="t" value="' . e($_SESSION['t']) . '">';
$bt = fn(string $acao, string $campo, string $v, string $rot, string $perg) => '<details class="c"><summary>' . $rot . '</summary><form method="post" action="/painel/">' . $T . '<input type="hidden" name="acao" value="' . $acao . '"><input type="hidden" name="' . $campo . '" value="' . e($v) . '"><span>' . $perg . '</span><button class="b r">' . $rot . '</button></form></details>';
if ($p === 'artigos') {
  topo('Artigos', $eu, 'artigos'); echo '<div class="cab"><div><h1>Artigos do blog</h1><p class="s">O que você publicar aqui aparece no blog na hora, com o PDF para baixar.</p></div><a class="b" href="?p=editar">Novo artigo</a></div><div class="lista">';
  foreach (artigos(false) as $s => $a) { $no = $a['status'] === 'publicado'; echo '<article class="it"><div><span class="et ' . ($no ? 'on' : '') . '">' . ($no ? 'No ar' : 'Rascunho') . '</span><h2>' . e($a['titulo']) . '</h2><p>' . e($a['tema'] ?: 'Sem tema') . ' · ' . data_br($a['data']) . '</p></div><div class="ac"><a href="?p=editar&amp;s=' . $s . '">Editar</a>' . ($no ? '<a href="/insights-' . $s . '" target="_blank" rel="noopener">Ver</a>' . $bt('tirar', 'slug', $s, 'Tirar do ar', 'O artigo some do site, mas fica guardado aqui.') : '<form method="post" action="/painel/">' . $T . '<input type="hidden" name="acao" value="voltar"><input type="hidden" name="slug" value="' . $s . '"><button class="lk">Publicar</button></form>' . (empty($a['base']) ? $bt('excluir', 'slug', $s, 'Excluir', 'Excluir este rascunho?') : '')) . '</div></article>'; }
  echo '</div>';
} elseif ($p === 'editar') {
  $a = $G('s') !== '' ? artigo($G('s')) : null; if ($G('s') !== '' && !$a) { $avisa('Artigo não encontrado.', true); ir('?p=artigos'); }
  $novo = !$a; $a ??= ['slug' => '', 'titulo' => '', 'tema' => '', 'resumo' => '', 'lead' => '', 'autor' => 'Joana Teixeira', 'data' => date('Y-m-d'), 'corpo' => '', 'status' => 'rascunho', 'fixo' => false];
  $no = $a['status'] === 'publicado'; $temas = array_values(array_unique(array_filter(array_merge(array_column(artigos(false), 'tema'), ['Tributário', 'Reforma Tributária', 'Gestão', 'Sucessão', 'Patrimônio'])))); sort($temas);
  topo($novo ? 'Novo artigo' : 'Editar artigo', $eu, 'artigos');
  echo '<form id="art" class="ed" method="post" action="/painel/" enctype="multipart/form-data">' . $T . '<input type="hidden" name="acao" value="salvar"><input type="hidden" name="slug" value="' . e($a['slug']) . '"><input type="hidden" name="status" value="' . ($no ? 'publicado' : 'rascunho') . '"><textarea name="corpo" hidden></textarea><div class="cab"><div><h1>' . ($novo ? 'Novo artigo' : 'Editar artigo') . '</h1><p class="s">' . ($no ? 'Este artigo está no ar. As mudanças aparecem quando você clicar em “Salvar e publicar”.' : 'Escreva aqui ou traga o texto pronto do Word.') . '</p></div><label class="b v" for="word" tabindex="0" role="button">Trazer do Word</label><input type="file" id="word" accept=".docx" hidden></div>';
  echo '<label>Título<input name="titulo" maxlength="160" required value="' . e($a['titulo']) . '" placeholder="Ex.: Simples Nacional em 2027: o que muda"></label><div class="tx"><span class="rot">Texto</span><div class="fr" role="toolbar" aria-label="Formatar texto"><button type="button" data-c="h2">Título de seção</button><button type="button" data-c="h3">Subtítulo</button><button type="button" data-c="p">Texto normal</button><button type="button" data-c="bold"><b>Negrito</b></button><button type="button" data-c="insertUnorderedList">Lista</button><button type="button" data-c="insertOrderedList">Lista 1, 2, 3</button><button type="button" data-c="dest">Destaque</button><button type="button" data-c="link">Link</button><button type="button" data-c="undo">Desfazer</button></div><div id="lk" class="lk-box" hidden><input type="url" placeholder="Cole o endereço: https://..." aria-label="Endereço do link"><button type="button" class="b v">Colocar</button></div><div id="ed" class="nx-art" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texto do artigo">' . limpar($a['corpo']) . '</div></div>';
  echo '<div class="g2"><label>Tema<select name="tema"><option value="">Escolha</option>'; foreach ($temas as $x) echo '<option' . ($x === $a['tema'] ? ' selected' : '') . '>' . e($x) . '</option>'; echo '<option value="+">Outro tema…</option></select><input name="tema2" maxlength="40" placeholder="Nome do tema" aria-label="Outro tema" hidden></label><label>Quem assina<select name="autor">'; foreach (['Joana Teixeira', 'Patrícia Teixeira', 'Perennia'] as $x) echo '<option' . ($x === $a['autor'] ? ' selected' : '') . '>' . $x . '</option>'; echo '</select></label><label>Data<input type="date" name="data" required max="' . date('Y-m-d') . '" value="' . e($a['data']) . '"></label></div>';
  $at = $novo ? '' : capa_de($a); echo '<fieldset class="fo"><legend>Foto da capa</legend><p class="s">Escolha uma da galeria ou envie a sua, na horizontal. Ela aparece no blog e no começo do artigo.</p><div class="ga">' . ($at === 'propria' ? '<label><input type="radio" name="foto" value="propria" checked><img src="?p=foto&amp;s=' . $a['slug'] . '" alt="Foto que você enviou"></label>' : '');
  foreach (capas() as $i => $x) echo '<label><input type="radio" name="foto" value="' . $x . '"' . ($x === $at ? ' checked' : '') . '><img src="/assets/blog/' . $x . '.jpg" alt="Foto ' . ($i + 1) . ' da galeria" loading="lazy" width="150" height="100"></label>'; echo '</div><label class="en">Enviar outra foto<input type="file" name="foto_env" accept="image/jpeg,image/png,image/webp"></label><img id="fp" alt="Foto escolhida" hidden></fieldset>';
  echo '<label>Resumo <small>aparece no cartão do blog e no Google. Ideal até 160 letras: <span id="ct"></span></small><textarea name="resumo" rows="2" maxlength="200">' . e($a['resumo']) . '</textarea></label><label>Frase do topo <small>(opcional) fica embaixo do título. Vazia, usa o resumo.</small><textarea name="lead" rows="2" maxlength="300">' . e($a['lead'] ?? '') . '</textarea></label><fieldset><legend>PDF para baixar</legend><p class="s">' . (!empty($a['pdf_enviado']) ? 'Está valendo o PDF que você enviou.' : 'É feito sozinho com o texto do artigo.') . ' Se preferir, envie o seu:</p><input type="file" name="pdf" accept="application/pdf" aria-label="Enviar PDF próprio">' . (!empty($a['pdf_enviado']) ? '<label class="ck"><input type="checkbox" name="pdf_auto" value="1">Voltar a usar o PDF feito com o texto</label>' : '') . '</fieldset>';
  echo '<div class="pe"><p id="msg" role="status" aria-live="polite"></p><button type="submit" class="b v" name="acao" value="previa" formtarget="_blank" formnovalidate>Ver como fica</button>' . ($no ? '' : '<button type="button" class="b v" data-s="rascunho">Salvar rascunho</button>') . '<button type="button" class="b" data-s="publicado">' . ($no ? 'Salvar e publicar' : 'Publicar no site') . '</button></div></form>';
} elseif ($p === 'acessos') {
  topo('Acessos', $eu, 'acessos'); $l = $_SESSION['link'] ?? ''; unset($_SESSION['link']);
  echo '<div class="cab"><div><h1>Acessos</h1><p class="s">Quem pode entrar neste painel.</p></div><form method="post" action="/painel/">' . $T . '<input type="hidden" name="acao" value="convidar"><button class="b">Convidar alguém</button></form></div>' . ($l !== '' ? '<div class="av k">Envie este link só para a pessoa. Ele vale por 7 dias e funciona uma vez:<input class="ln" readonly value="' . e($l) . '" aria-label="Link do convite"></div>' : '') . '<div class="lista">';
  foreach ($A['usuarios'] as $u) echo '<article class="it"><div><h2>' . e($u['nome']) . '</h2><p>' . e($u['email']) . '</p></div><div class="ac">' . ($u['email'] === $eu['email'] ? '<span class="et on">Você</span>' : $bt('remover', 'email', $u['email'], 'Remover', 'Esta pessoa deixa de entrar no painel.')) . '</div></article>';
  echo '</div><h2 class="t2">Trocar minha senha</h2><form class="ed cu" method="post" action="/painel/">' . $T . '<input type="hidden" name="acao" value="senha"><input type="hidden" autocomplete="username" value="' . e($eu['email']) . '"><label>Senha atual<input type="password" name="atual" required autocomplete="current-password"></label><label>Senha nova <small>(pelo menos 10 caracteres)</small><input type="password" name="nova" required minlength="10" maxlength="72" autocomplete="new-password"></label><label>Repita a senha nova<input type="password" name="nova2" required minlength="10" maxlength="72" autocomplete="new-password"></label><button class="b">Trocar senha</button></form>';
} else {
  $c = contatos(); $n = count($c); topo('Contatos', $eu, 'contatos');
  echo '<div class="cab"><div><h1>Contatos da newsletter</h1><p class="s">' . ($n ? $n . ($n > 1 ? ' pessoas se cadastraram' : ' pessoa se cadastrou') . ' pelo site.' : 'Ninguém se cadastrou ainda. Quando alguém preencher o formulário do site, aparece aqui.') . '</p></div>' . ($n ? '<a class="b" href="?p=baixar">Baixar para Excel</a>' : '') . '</div>';
  if ($n) { echo '<input id="bu" type="search" placeholder="Procurar por e-mail, telefone ou CNPJ" aria-label="Procurar contato"><div class="lista" id="co">'; foreach ($c as $x) { $z = preg_replace('/\D/', '', $x['fone']); echo '<article class="it"><div><h2><a href="mailto:' . e($x['email']) . '">' . e($x['email']) . '</a></h2><p><a href="https://wa.me/55' . $z . '" target="_blank" rel="noopener">' . e($x['fone']) . '</a>' . ($x['cnpj'] !== '' ? ' · CNPJ ' . e(preg_replace('/^(.{2})(.{3})(.{3})(.{4})(.{2})$/', '$1.$2.$3/$4-$5', $x['cnpj'])) : '') . ' · ' . e($x['data']) . '</p></div><div class="ac">' . $bt('excluir_contato', 'id', $x['id'], 'Excluir', 'Apagar este contato? Não dá para desfazer.') . '</div></article>'; } echo '</div><p id="nada" class="s" hidden>Nenhum contato encontrado.</p>'; }
}
fim_pagina();
} catch (Throwable $x) {
  $meu = $x instanceof RuntimeException; if (!$meu) error_log('painel: ' . $x->getMessage() . ' linha ' . $x->getLine());
  $m = $meu ? $x->getMessage() : 'Algo deu errado. Tente de novo em instantes.';
  if ($json) responde(['ok' => false, 'erro' => $m], 500);
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $meu && session_status() === PHP_SESSION_ACTIVE) { $_SESSION['aviso'] = ['e', $m]; ir('?p=artigos'); }
  http_response_code(500); echo '<!doctype html><meta charset="utf-8"><p style="font:17px Arial;padding:40px">' . e($m) . '</p>';
}

function topo(string $t, ?array $eu, string $m): void {
  $v = fn(string $f) => $f . '?v=' . substr((string)md5_file(__DIR__ . '/' . $f), 0, 8);
  echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#06170D"><title>' . e($t) . ' | Painel Perennia</title><link rel="icon" href="/assets/favicon-perennia.svg" type="image/svg+xml"><link rel="stylesheet" href="/painel/' . $v('painel.css') . '"><script src="/painel/' . $v('painel.js') . '" defer></script></head><body><header class="tp"><a class="mc" href="/painel/"><img src="/assets/perennia-p.webp" alt="" width="26" height="34"><b>Perennia</b><span>Painel</span></a>';
  if ($eu) { echo '<nav aria-label="Painel">'; foreach (['contatos' => 'Contatos', 'artigos' => 'Artigos', 'acessos' => 'Acessos'] as $k => $r) echo '<a href="?p=' . $k . '"' . ($k === $m ? ' aria-current="page"' : '') . '>' . $r . '</a>'; echo '<a href="/" target="_blank" rel="noopener">Ver site</a><form method="post" action="/painel/"><input type="hidden" name="t" value="' . e($_SESSION['t']) . '"><input type="hidden" name="acao" value="sair"><button class="lk">Sair</button></form></nav>'; }
  echo '</header><main>'; if (isset($_SESSION['aviso'])) { [$c, $x] = $_SESSION['aviso']; unset($_SESSION['aviso']); echo '<div class="av ' . $c . '" role="status">' . e($x) . '</div>'; }
}
function fim_pagina(): void { echo '</main></body></html>'; }
