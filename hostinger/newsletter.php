<?php
// Cadastro da newsletter. Os contatos ficam FORA da pasta pública, em
// domains/perenniaconsultoria.com.br/newsletter-perennia/contatos.csv (abre no Excel pelo Gerenciador de arquivos da Hostinger).
declare(strict_types=1);
ini_set('display_errors', '0');
date_default_timezone_set('America/Sao_Paulo');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$json = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
function fim(int $c, bool $ok, string $erro = ''): void {
  global $json;
  http_response_code($c);
  if ($json) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'erro' => $erro], JSON_UNESCAPED_UNICODE); }
  else { header('Content-Type: text/plain; charset=utf-8'); echo $ok ? 'Inscrição recebida. Obrigado!' : $erro; }
  exit;
}
function campo(string $n): string { $v = $_POST[$n] ?? ''; return is_string($v) ? trim($v) : ''; }
function cnpjValido(string $c): bool { // aceita o CNPJ só com números e o novo, com letras
  if (!preg_match('/^[0-9A-Z]{12}\d{2}$/', $c) || preg_match('/^(.)\1+$/', $c)) return false;
  foreach ([12, 13] as $t) {
    $s = 0; $p = $t - 7;
    for ($i = 0; $i < $t; $i++) { $s += (ord($c[$i]) - 48) * $p; $p = $p === 2 ? 9 : $p - 1; }
    $r = $s % 11;
    if ((int)$c[$t] !== ($r < 2 ? 0 : 11 - $r)) return false;
  }
  return true;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); fim(405, false, 'Método não permitido.'); }
$o = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($o !== '' && parse_url($o, PHP_URL_HOST) !== 'perenniaconsultoria.com.br') fim(403, false, 'Origem não autorizada.');
if (campo('site') !== '') fim(422, false, 'Não foi possível concluir o cadastro.');
$email = strtolower(campo('email'));
if (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/^[=+\-@]/', $email)) fim(422, false, 'Confira o e-mail informado.');
$tel = preg_replace('/\D/', '', campo('whatsapp'));
if (preg_match('/^55\d{10,11}$/', $tel)) $tel = substr($tel, 2);
if (!preg_match('/^[1-9]\d(9\d{8}|[2-5]\d{7})$/', $tel)) fim(422, false, 'Confira o WhatsApp: informe o DDD e o número.');
$cnpj = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', campo('cnpj')));
if ($cnpj !== '' && !cnpjValido($cnpj)) fim(422, false, 'Confira o CNPJ ou deixe o campo em branco.');
if (campo('aceite') !== '1') fim(422, false, 'Marque o aceite para receber a newsletter.');

$dir = dirname((string)$_SERVER['DOCUMENT_ROOT']) . '/newsletter-perennia';
if (!is_dir($dir) && !@mkdir($dir, 0700)) fim(500, false, 'Não foi possível concluir agora. Tente novamente mais tarde.');
$lock = @fopen($dir . '/trava', 'c');
if (!$lock || !flock($lock, LOCK_EX)) fim(500, false, 'Não foi possível concluir agora. Tente novamente mais tarde.');
// no máximo 5 envios por hora de cada endereço; guarda só um código, apagado depois de uma hora
$lim = $dir . '/limite.json';
$h = json_decode((string)@file_get_contents($lim), true); $h = is_array($h) ? $h : [];
$agora = time();
foreach ($h as $k => $v) { $h[$k] = array_values(array_filter((array)$v, fn($t) => $t > $agora - 3600)); if (!$h[$k]) unset($h[$k]); }
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . date('Y-m-d') . '|' . __FILE__);
if (count($h[$ip] ?? []) >= 5) fim(429, false, 'Muitas tentativas. Tente novamente mais tarde.');
$h[$ip][] = $agora;
file_put_contents($lim, json_encode($h));
$arq = $dir . '/contatos.csv';
clearstatcache();
$novo = !is_file($arq);
if (!$novo && filesize($arq) > 5000000) fim(500, false, 'Não foi possível concluir agora. Tente novamente mais tarde.');
$fone = '(' . substr($tel, 0, 2) . ') ' . substr($tel, 2, -4) . '-' . substr($tel, -4);
$dados = $email . ';' . $fone . ';' . $cnpj . ';';
if (!$novo && strpos((string)file_get_contents($arq), ';' . $dados) !== false) fim(200, true); // já estava na lista
$linha = ($novo ? "\xEF\xBB\xBFData;E-mail;WhatsApp;CNPJ;Aceite\r\n" : '') . date('d/m/Y H:i') . ';' . $dados . "Aceitou receber por e-mail e WhatsApp\r\n";
$ok = file_put_contents($arq, $linha, FILE_APPEND);
@chmod($arq, 0600);
if ($ok !== strlen($linha)) fim(500, false, 'Não foi possível concluir agora. Tente novamente mais tarde.');
fim(200, true);
