<?php
// Gera o PDF do artigo a partir do texto, sem depender de nada de fora.
declare(strict_types=1);
if (!defined('PERENNIA')) { http_response_code(404); exit; }
final class Pdf {
  private array $pag = []; private string $o = ''; private float $y = 0; private array $L; private const E = 62.0; private const W = 595.0 - 124.0;
  public function __construct(private array $a) { $this->L = require __DIR__ . '/larguras.php'; }
  private static function cp(string $s): string { $s = strtr($s, ['→' => '->', '≥' => '>=', '≤' => '<=', '−' => '-', "\u{00A0}" => ' ', '✓' => '-', '✔' => '-', '☐' => '-', "\u{2011}" => '-', "\u{202F}" => ' ']); $a = mb_substitute_character(); mb_substitute_character('none'); $r = mb_convert_encoding($s, 'Windows-1252', 'UTF-8'); mb_substitute_character($a); return $r; }
  private function larg(string $s, float $t, bool $n): float { $w = 0; for ($i = 0, $l = strlen($s); $i < $l; $i++) $w += $this->L[$n ? 1 : 0][ord($s[$i]) - 32] ?? 0; return $w * $t / 1000; }
  private function nova(): void { if ($this->o !== '') $this->pag[] = $this->o; $this->o = "0.722 0.584 0.373 RG 1 w 62 792 m 533 792 l S\n"; $this->texto(62, 800, 'PERENNIA', 9, true, '0.078 0.22 0.165'); $this->texto(118, 800, 'Consultoria empresarial', 9, false, '0.36 0.42 0.38'); $this->y = 764; }
  private function texto(float $x, float $y, string $s, float $t, bool $n, string $c): void { $s = strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']); $this->o .= sprintf("BT /F%d %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $n ? 2 : 1, $t, $c, $x, $y, $s); }
  private function cabe(float $h): void { if ($this->y - $h < 66) $this->nova(); }
  /** @return list<array{0:string,1:bool}> palavras com ou sem negrito */
  private function palavras(DOMNode $n, bool $b): array { $r = []; foreach ($n->childNodes as $c) { if ($c instanceof DOMText) { foreach (preg_split('/(\s+)/u', $c->data, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $p) $r[] = [trim($p) === '' ? ' ' : self::cp($p), $b]; } elseif ($c->nodeName === 'br') $r[] = ["\n", $b]; elseif ($c instanceof DOMElement && !in_array($c->nodeName, ['ul', 'ol'], true)) $r = array_merge($r, $this->palavras($c, $b || in_array($c->nodeName, ['strong', 'b'], true))); } return $r; }
  private function linhas(array $ps, float $t, float $w): array {
    $ls = []; $l = []; $x = 0.0;
    foreach ($ps as [$p, $b]) { if ($p === "\n") { $ls[] = $l; $l = []; $x = 0; continue; } if ($p === ' ' && !$l) continue; $k = $this->larg($p, $t, $b);
      while ($k > $w) { $i = 1; while ($i < strlen($p) && $this->larg(substr($p, 0, $i + 1), $t, $b) <= $w - $x) $i++; if ($x > 0 && $i <= 1) { $ls[] = $l; $l = []; $x = 0; continue; } $l[] = [substr($p, 0, $i), $b]; $ls[] = $l; $l = []; $x = 0; $p = substr($p, $i); $k = $this->larg($p, $t, $b); }
      if ($x + $k > $w && $p !== ' ') { $ls[] = $l; $l = []; $x = 0; } $l[] = [$p, $b]; $x += $k; }
    if ($l) $ls[] = $l; return $ls;
  }
  private function linha(array $l, float $x, float $t, string $c): void { $s = ''; $n = null; $x0 = $x; foreach ($l as [$p, $b]) { if ($n !== null && $b !== $n) { $this->texto($x0, $this->y, $s, $t, $n, $c); $x0 = $x; $s = ''; } $n = $b; $s .= $p; $x += $this->larg($p, $t, $b); } if ($s !== '') $this->texto($x0, $this->y, $s, $t, (bool)$n, $c); }
  private function bloco(array $ps, float $t, float $alt, string $c = '0.24 0.314 0.275', float $rec = 0, float $depois = 9, bool $junto = false, string $marca = '', bool $barra = false): void {
    $ls = $this->linhas($ps, $t, self::W - $rec); if (!$ls) return; $this->cabe($junto ? count($ls) * $alt + 44 : min(2, count($ls)) * $alt);
    foreach ($ls as $i => $l) { $this->cabe($alt); $this->y -= $alt; if ($i === 0 && $marca !== '') $this->texto(self::E + $rec - 15, $this->y, self::cp($marca), $t, false, '0.659 0.514 0.294'); if ($barra) $this->o .= sprintf("0.788 0.659 0.416 RG 2.5 w 63 %.2F m 63 %.2F l S\n", $this->y - 4, $this->y + $alt - 4); $this->linha($l, self::E + $rec, $t, $c); }
    $this->y -= $depois;
  }
  private function tabela(DOMElement $tb): void {
    $rs = []; foreach ($tb->getElementsByTagName('tr') as $tr) { $r = []; foreach ($tr->childNodes as $c) if (in_array($c->nodeName, ['td', 'th'], true)) $r[] = $c; if ($r) $rs[] = $r; } if (!$rs) return;
    $n = max(array_map('count', $rs)); $w1 = $n > 1 ? self::W * ($n > 3 ? .3 : .42) : self::W; $w = $n > 1 ? (self::W - $w1) / ($n - 1) : 0; $t = $n > 4 ? 8.0 : 9.5; $alt = $t * 1.4;
    foreach ($rs as $i => $r) { $cs = []; $m = 1; foreach ($r as $k => $c) { $cs[$k] = $this->linhas($this->palavras($c, $c->nodeName === 'th' && $i === 0), $t, ($k ? $w : $w1) - 10); $m = max($m, count($cs[$k])); }
      if ($i === 0) $this->y -= 4; $this->cabe($m * $alt + ($i === 0 ? 60 : 12)); $topo = $this->y;
      foreach ($cs as $k => $ls) { $this->y = $topo - 4; foreach ($ls as $l) { $this->y -= $alt; $this->linha($l, self::E + ($k ? $w1 + ($k - 1) * $w : 0) + 3, $t, $i === 0 ? '0.078 0.188 0.122' : '0.24 0.314 0.275'); } }
      $this->y = $topo - $m * $alt - 10; $this->o .= sprintf("%s RG %s w 62 %.2F m 533 %.2F l S\n", $i === 0 ? '0.722 0.584 0.373' : '0.85 0.87 0.85', $i === 0 ? '1' : '0.5', $this->y, $this->y); }
    $this->y -= 14;
  }
  private function anda(DOMNode $n): void {
    foreach ($n->childNodes as $c) { if (!$c instanceof DOMElement) continue; $ps = fn(bool $b = false) => $this->palavras($c, $b);
      switch ($c->nodeName) {
        case 'h2': $this->y -= 8; $this->bloco($ps(true), 15, 19, '0.078 0.188 0.122', 0, 6, true); break;
        case 'h3': $this->y -= 4; $this->bloco($ps(true), 12, 16, '0.122 0.353 0.243', 0, 4, true); break;
        case 'p': $d = str_contains($c->getAttribute('class'), 'nx-dest'); $this->bloco($ps($d), $d ? 12 : 11, $d ? 17 : 16.5, $d ? '0.078 0.188 0.122' : '0.24 0.314 0.275', $d ? 16 : 0, $d ? 14 : 9, false, '', $d); break;
        case 'ul': case 'ol': $i = 0; foreach ($c->childNodes as $li) if ($li->nodeName === 'li') { $i++; $this->bloco($this->palavras($li, false), 11, 16, '0.24 0.314 0.275', 18, 4, false, $c->nodeName === 'ol' ? $i . '.' : '•'); } $this->y -= 6; break;
        case 'table': $this->tabela($c); break;
        case 'figcaption': $this->bloco($ps(), 9, 13, '0.36 0.42 0.38', 0, 12); break;
        case 'div': if (preg_match('/nx-bar/', $c->getAttribute('class'))) $this->bloco($ps(), 11, 16, '0.24 0.314 0.275', 18, 4, false, '•'); else $this->anda($c); break;
        case 'figure': $this->anda($c); break;
      } }
  }
  public function gerar(): string {
    $a = $this->a; $this->nova(); $d = new DOMDocument(); $k = libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="utf-8"?><body>' . str_replace(['</b><small>', '</span><b>'], ['</b> <small>', '</span> <b>'], $a['corpo']) . '</body>', LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($k);
    $f = fn(string $s, bool $b) => array_map(fn($p) => [trim($p) === '' ? ' ' : self::cp($p), $b], preg_split('/(\s+)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: []);
    $this->bloco($f(mb_strtoupper($a['tema']), true), 9, 14, '0.659 0.514 0.294', 0, 4); $this->bloco($f($a['titulo'], true), 22, 27, '0.078 0.188 0.122', 0, 8); $this->bloco($f(($a['lead'] ?? '') ?: $a['resumo'], false), 12.5, 18, '0.36 0.42 0.38', 0, 8); $this->bloco($f('Por ' . $a['autor'] . ' · ' . data_br($a['data']), false), 9.5, 14, '0.36 0.42 0.38', 0, 16);
    if ($b = $d->getElementsByTagName('body')->item(0)) $this->anda($b);
    $this->y -= 10; $this->bloco($f('Conteúdo informativo, que não substitui a análise do caso concreto. Perennia Consultoria Empresarial · perenniaconsultoria.com.br', false), 9, 13, '0.36 0.42 0.38'); $this->pag[] = $this->o;
    $n = count($this->pag); $ob = ['<< /Type /Catalog /Pages 2 0 R /Lang (pt-BR) >>', '<< /Type /Pages /Count ' . $n . ' /Kids [' . implode(' ', array_map(fn($i) => (6 + $i * 2) . ' 0 R', range(0, $n - 1))) . '] >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>', '<< /Title <FEFF' . strtoupper(bin2hex(mb_convert_encoding($a['titulo'], 'UTF-16BE', 'UTF-8'))) . '> /Author <FEFF' . strtoupper(bin2hex(mb_convert_encoding($a['autor'], 'UTF-16BE', 'UTF-8'))) . '> >>'];
    foreach ($this->pag as $i => $o) { $this->o = $o; $this->texto(62, 40, 'perenniaconsultoria.com.br', 8.5, false, '0.36 0.42 0.38'); $q = ($i + 1) . ' / ' . $n; $this->texto(533 - $this->larg($q, 8.5, false), 40, $q, 8.5, false, '0.36 0.42 0.38'); $z = (string)gzcompress($this->o); $ob[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . (7 + $i * 2) . ' 0 R >>'; $ob[] = '<< /Length ' . strlen($z) . " /Filter /FlateDecode >>\nstream\n$z\nendstream"; }
    $s = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $x = []; foreach ($ob as $i => $o) { $x[] = strlen($s); $s .= ($i + 1) . " 0 obj\n$o\nendobj\n"; } $p = strlen($s); $s .= 'xref' . "\n0 " . (count($ob) + 1) . "\n0000000000 65535 f \n"; foreach ($x as $v) $s .= sprintf("%010d 00000 n \n", $v);
    return $s . 'trailer << /Size ' . (count($ob) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n$p\n%%EOF";
  }
}
