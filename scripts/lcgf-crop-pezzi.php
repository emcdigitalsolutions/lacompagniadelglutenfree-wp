<?php
/**
 * Toglie la riga "N PEZZI PER CARTONE" dalle foto prodotto (sfondo bianco).
 * Uso: wp eval-file lcgf-crop-pezzi.php  (backup già fatto a parte)
 * Trova l'ultima riga di testo scuro nel 25% basso dell'immagine e la copre di bianco.
 */
$ids = array(1930, 1927, 1931, 1932); // base pizza, pinsa, filoncino, rosetta
$dry = getenv('DRY') === '1';
foreach ($ids as $id) {
    $file = get_attached_file($id);
    $im = imagecreatefromwebp($file);
    $w = imagesx($im); $h = imagesy($im);
    $rows = array();
    for ($y = $h - 1; $y >= (int) ($h * 0.70); $y--) {
        $dark = 0;
        for ($x = 0; $x < $w; $x += 1) {
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            if (($r + $g + $b) / 3 < 110) $dark++;
        }
        $rows[$y] = $dark;
    }
    // cluster più in basso di righe con testo
    $bottom = null; $top = null;
    for ($y = $h - 1; $y >= (int) ($h * 0.70); $y--) {
        if ($rows[$y] >= 2) { if ($bottom === null) $bottom = $y; $top = $y; }
        elseif ($bottom !== null && $bottom - $y > 3 && $rows[$y] < 2) {
            // fine cluster se 4 righe vuote consecutive
            $empty = true;
            for ($k = $y; $k > $y - 4 && $k >= 0; $k--) if (isset($rows[$k]) && $rows[$k] >= 2) $empty = false;
            if ($empty) break;
        }
    }
    if ($bottom === null) { echo "#$id nessuna riga trovata\n"; continue; }
    $y1 = max(0, $top - 4); $y2 = min($h - 1, $bottom + 4);
    echo "#$id " . basename($file) . " {$w}x{$h} riga testo y=$top..$bottom → bianco $y1..$y2\n";
    if ($dry) continue;
    $white = imagecolorallocate($im, 255, 255, 255);
    imagefilledrectangle($im, 0, $y1, $w - 1, $y2, $white);
    imagewebp($im, $file, 82);
    $jpg = preg_replace('/\.webp$/', '.jpg', $file);
    if (file_exists($jpg)) imagejpeg($im, $jpg, 85);
    imagedestroy($im);
}
