<?php
// Tests du generateur de codes-barres
require_once __DIR__ . '/../webroot/includes/barcode.php';

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) $fail++;
}

// 1. Checksum EAN-13
check('EAN check digit 400638133393 -> 1', ean13_checksum('400638133393') === '1');
check('EAN check digit 234567890123 -> 4', ean13_checksum('234567890123') === '4');

// 2. Structure du symbole EAN-13 (95 modules, gardes bien places)
$sym = ean13_modules('4006381333931');
check('EAN symbole 95 modules', strlen($sym) === 95);
check('EAN garde gauche (0,2)', $sym[0] === '1' && $sym[1] === '0' && $sym[2] === '1');
check('EAN chiffres gauche des module 3', $sym[3] === '1' && $sym[4] === '0' && $sym[5] === '0');
check('EAN garde centrale (45,47,49)', $sym[45] === '1' && $sym[46] === '0' && $sym[47] === '1' && $sym[48] === '0' && $sym[49] === '1');
check('EAN chiffres droits des module 50', $sym[50] === '1' && $sym[51] === '0' && $sym[52] === '0');
check('EAN garde droite (92,94)', $sym[92] === '1' && $sym[93] === '0' && $sym[94] === '1');

// Reference independante : codage du chiffre 4 (4006381333931)
// structure LGLLGG pour 0,0,6,3,8,1 puis RRRRRR pour 3,3,9,3,9,1 attendu en modules
list($L, $G, $R) = _ean_patterns();
$ref = '101'
    . $L[0] . $G[0] . $L[6] . $L[3] . $G[8] . $G[1]
    . '01010'
    . $R[3] . $R[3] . $R[9] . $R[3] . $R[9] . $R[1]
    . '101';
check('EAN symbole = reference 4006381333931', $sym === $ref);

// 3. Table Code 128 : largeurs de symboles valides
$patterns = _code128_patterns();
check('Code128 table 107 entrees', count($patterns) === 107);
$badWidths = [];
foreach ($patterns as $v => $p) {
    $sum = array_sum(str_split($p));
    $expected = ($v === 106) ? 13 : 11;
    if ($sum !== $expected) $badWidths[] = "$v($p=$sum)";
}
check('Code128 tous symboles 11 modules (stop 13)', $badWidths === []);
check('Code128 Start B = 211214', $patterns[104] === '211214');
check('Code128 Start C = 211232', $patterns[105] === '211232');
check('Code128 Start A = 211412', $patterns[103] === '211412');
check('Code128 Stop = 2331112', $patterns[106] === '2331112');

// 4. Decodeur Code 128 independant : redecode la sequence de barres
function code128_decode_runs(array $runs, array $patterns): array
{
    // runs = largeurs successives barre/espace/barre/...
    $mods = [];
    foreach ($runs as $i => $w) {
        for ($k = 0; $k < $w; $k++) $mods[] = ($i % 2 === 0) ? '1' : '0';
    }
    $s = implode('', $mods);
    $rev = array_flip($patterns);
    $values = [];
    $pos = 0;
    $total = strlen($s);
    while ($pos < $total) {
        $remaining = $total - $pos;
        $width = ($remaining === 13) ? 13 : 11;
        $chunk = substr($s, $pos, $width);
        if (!isset($rev[$chunk])) return ['erreur' => "symbole inconnu a $pos: $chunk"];
        $values[] = $rev[$chunk];
        $pos += $width;
    }
    return ['values' => $values];
}

function code128_roundtrip(string $code): bool
{
    global $patterns;
    $values = code128_values($code);
    $sum = $values[0];
    foreach (array_slice($values, 1) as $i => $v) $sum += $v * ($i + 1);
    $full = array_merge($values, [$sum % 103, 106]);

    // Rebuild runs from patterns
    $runs = [];
    foreach ($full as $v) {
        foreach (str_split($patterns[$v]) as $j => $d) {
            if ($j % 2 === 0) $runs[] = (int)$d;
            else $runs[count($runs) - 1] += (int)$d;
        }
    }
    $res = code128_decode_runs($runs, $patterns);
    if (isset($res['erreur'])) return false;
    $dec = $res['values'];
    if (count($dec) !== count($full)) return false;
    foreach ($dec as $i => $v) {
        if ($v !== $full[$i]) return false;
    }
    return true;
}

foreach (['2345678901234', '12345678901234567', '123456789012345', 'ABC-123-x', '99999', '1', '3760123456789'] as $c) {
    check("Code128 roundtrip [$c]", code128_roundtrip($c));
}

// 5. Choix de symbologie dans barcode_svg
check('barcode_svg 12 chiffres -> EAN-13 (contient 95 modules implicites, label 13 chiffres)', strpos(barcode_svg('400638133393'), '>4006381333931<') !== false);
check('barcode_svg 13 chiffres cle valide -> EAN-13', strpos(barcode_svg('4006381333931'), '>4006381333931<') !== false);
check('barcode_svg 13 chiffres cle invalide -> Code 128 (texte identique)', strpos(barcode_svg('4006381333932'), '>4006381333932<') !== false);
check('barcode_svg alphanumerique -> Code 128', strpos(barcode_svg('X1Y2Z3'), '>X1Y2Z3<') !== false);

echo $fail === 0 ? "TOUS OK" : "$fail ECHEC(S)";
exit($fail === 0 ? 0 : 1);
