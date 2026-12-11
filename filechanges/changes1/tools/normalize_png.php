<?php
// Re-encode image/invoice-te/*.png as plain 8-bit RGB (drops the alpha channel Chromium adds) so PdfDocument can embed them.
foreach (array_merge(glob(dirname(__DIR__).'/image/invoice-te/*.png') ?: [], glob(dirname(__DIR__).'/image/invoice-icons/*.png') ?: []) as $f) {
    $raw = file_get_contents($f);
    $pos = 8; $idat = '';
    while ($pos + 8 <= strlen($raw)) {
        $n = unpack('N', substr($raw, $pos, 4))[1]; $name = substr($raw, $pos + 4, 4); $d = substr($raw, $pos + 8, $n); $pos += 12 + $n;
        if ($name === 'IHDR') { [$w, $h] = array_values(unpack('N2', substr($d, 0, 8))); $type = ord($d[9]); }
        if ($name === 'IDAT') $idat .= $d;
    }
    if ($type === 2) { echo basename($f)." already RGB\n"; continue; }
    if ($type !== 6) { echo basename($f)." unsupported type $type\n"; continue; }
    $bpp = 4; $stride = $w * $bpp; $data = gzuncompress($idat); $prev = str_repeat("\0", $stride); $out = '';
    for ($y = 0; $y < $h; $y++) {
        $ft = ord($data[$y * ($stride + 1)]); $row = substr($data, $y * ($stride + 1) + 1, $stride); $cur = '';
        for ($i = 0; $i < $stride; $i++) {
            $a = $i >= $bpp ? ord($cur[$i - $bpp]) : 0; $b = ord($prev[$i]); $c = $i >= $bpp ? ord($prev[$i - $bpp]) : 0; $x = ord($row[$i]);
            switch ($ft) {
                case 1: $v = $x + $a; break;
                case 2: $v = $x + $b; break;
                case 3: $v = $x + intdiv($a + $b, 2); break;
                case 4: $p = $a + $b - $c; $pa = abs($p - $a); $pb = abs($p - $b); $pc = abs($p - $c); $v = $x + ($pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c)); break;
                default: $v = $x;
            }
            $cur .= chr($v & 255);
        }
        $prev = $cur; $out .= "\0";
        for ($i = 0; $i < $w; $i++) $out .= substr($cur, $i * 4, 3);
    }
    $chunk = static fn(string $t, string $d): string => pack('N', strlen($d)).$t.$d.pack('N', crc32($t.$d));
    file_put_contents($f, "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress($out, 9)).$chunk('IEND', ''));
    echo basename($f)." -> RGB {$w}x{$h}\n";
}
