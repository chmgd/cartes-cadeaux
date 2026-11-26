<?php
// Generation de codes-barres en SVG (aucune image a stocker)
// - EAN-13 si le code fait 12 ou 13 chiffres (cle de controle calculee si absente)
// - Code 128 sinon (Start C pour les codes 100% numeriques, Start B sinon)

function _digits_only(string $s): string
{
    return preg_replace('/\D/', '', $s) ?? '';
}

function ean13_checksum(string $d12): string
{
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $v = (int)$d12[$i];
        $sum += $i % 2 === 0 ? $v : $v * 3;
    }
    $m = $sum % 10;
    return (string)(($m === 0) ? 0 : 10 - $m);
}

function _ean_patterns(): array
{
    $L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
    $G = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
    $R = ['1110010','1100110','1101100','1000010','1011100','1001110','1010000','1000100','1001000','1110100'];
    return [$L, $G, $R];
}

// Symbole EAN-13 complet : chaine binaire de 95 modules
// (garde gauche 0-2, chiffres 3-44, garde centrale 45-49 = 01010,
//  chiffres 50-91, garde droite 92-94)
function ean13_modules(string $d13): string
{
    list($L, $G, $R) = _ean_patterns();
    $structure = [
        '0' => 'LLLLLLRRRRRR',
        '1' => 'LLGLGGRRRRRR',
        '2' => 'LLGGLGRRRRRR',
        '3' => 'LLGGGLRRRRRR',
        '4' => 'LGLLGGRRRRRR',
        '5' => 'LGGLLGRRRRRR',
        '6' => 'LGGGLLRRRRRR',
        '7' => 'LGLGLGRRRRRR',
        '8' => 'LGLGGLRRRRRR',
        '9' => 'LGGLGLRRRRRR',
    ];

    $pat = '';
    for ($i = 0; $i < 12; $i++) {
        $part = $structure[$d13[0]][$i];
        $digit = (int)$d13[$i + 1];
        $pat .= $part === 'L' ? $L[$digit] : ($part === 'G' ? $G[$digit] : $R[$digit]);
    }

    $sym = str_repeat('0', 95);
    $sym[0] = '1';
    $sym[2] = '1';
    $sym[46] = '1';
    $sym[48] = '1';
    $sym[92] = '1';
    $sym[94] = '1';
    for ($i = 0; $i < 42; $i++) {
        $sym[3 + $i] = $pat[$i];
        $sym[50 + $i] = $pat[42 + $i];
    }
    return $sym;
}

function ean13_svg(string $code): string
{
    $d13 = _digits_only($code);
    if (strlen($d13) === 12) {
        $d13 .= ean13_checksum($d13);
    }

    $sym = ean13_modules($d13);

    $w = 2;
    $h = 60;
    $hg = 70;
    $quietL = 11;
    $quietR = 7;
    $off = $quietL * $w;
    $totalW = ($quietL + 95 + $quietR) * $w;
    $totalH = $hg + 24;

    $parts = '';
    $run = 0;
    $bit = '0';
    for ($i = 0; $i <= 95; $i++) {
        $b = $i < 95 ? $sym[$i] : '0';
        if ($b === $bit) {
            $run++;
            continue;
        }
        if ($bit === '1' && $run > 0) {
            $x = $off + ($i - $run) * $w;
            $parts .= '<rect x="' . $x . '" y="0" width="' . ($run * $w) . '" height="' . $h . '" fill="#000"/>';
        }
        $bit = $b;
        $run = 1;
    }

    // Gardes redessinees plus longues (comme sur les codes EAN imprimes)
    foreach ([0, 2, 46, 48, 92, 94] as $m) {
        $parts .= '<rect x="' . ($off + $m * $w) . '" y="0" width="' . $w . '" height="' . $hg . '" fill="#000"/>';
    }

    $label = htmlspecialchars($d13, ENT_QUOTES, 'UTF-8');
    $fontSize = max(14, (int)($totalW / 14));
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalW . ' ' . $totalH . '" style="width:100%;max-width:420px;display:block;background:#fff;" shape-rendering="crispEdges">'
        . $parts
        . '<text x="' . ($totalW / 2) . '" y="' . ($hg + 18) . '" font-family="monospace" font-size="' . $fontSize . '" letter-spacing="2" text-anchor="middle" fill="#000">' . $label . '</text>'
        . '</svg>';
}

// Table officielle Code 128 (source python-barcode / ISO 15417) :
// valeurs 0-102, Start A/B/C (103-105), Stop (106, 13 modules)
function _code128_patterns(): array
{
    return [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232',
        '2331112'
    ];
}

// Sequence de valeurs Code 128 pour un code donne (sans checksum ni stop)
function code128_values(string $code): array
{
    $values = [];
    if (preg_match('/^\d+$/', $code) && strlen($code) >= 2) {
        $n = strlen($code);
        if ($n % 2 === 0) {
            $values[] = 105; // Start C : 2 chiffres par symbole
            for ($i = 0; $i < $n; $i += 2) {
                $values[] = (int)substr($code, $i, 2);
            }
        } else {
            // longueur impaire : Start B pour le 1er chiffre, bascule unique vers Code C
            $values[] = 104;
            $values[] = ord($code[0]) - 32;
            $values[] = 99;
            for ($i = 1; $i < $n; $i += 2) {
                $values[] = (int)substr($code, $i, 2);
            }
        }
        return $values;
    }

    $values[] = 104; // Start B
    foreach (str_split($code) as $c) {
        $ord = ord($c);
        if ($ord < 32 || $ord > 126) {
            $c = ' ';
        }
        $values[] = ord($c) - 32;
    }
    return $values;
}

function code128_svg(string $code): string
{
    $patterns = _code128_patterns();
    $values = code128_values($code);

    $sum = $values[0];
    foreach (array_slice($values, 1) as $i => $v) {
        $sum += $v * ($i + 1);
    }
    $values[] = $sum % 103;
    $values[] = 106; // Stop

    $w = 2;
    $h = 60;
    $quiet = 10 * $w;
    $x = $quiet;
    $parts = '';
    foreach ($values as $v) {
        $isBar = true;
        foreach (str_split($patterns[$v]) as $d) {
            if ($isBar) {
                $parts .= '<rect x="' . $x . '" y="0" width="' . ($d * $w) . '" height="' . $h . '" fill="#000"/>';
            }
            $x += $d * $w;
            $isBar = !$isBar;
        }
    }

    $totalW = $x + $quiet;
    $totalH = $h + 24;
    $label = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $fontSize = max(14, (int)($totalW / 14));
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalW . ' ' . $totalH . '" style="width:100%;max-width:420px;display:block;background:#fff;" shape-rendering="crispEdges">'
        . $parts
        . '<text x="' . ($totalW / 2) . '" y="' . ($h + 18) . '" font-family="monospace" font-size="' . $fontSize . '" text-anchor="middle" fill="#000">' . $label . '</text>'
        . '</svg>';
}

function barcode_svg(string $code): string
{
    $d = _digits_only($code);
    if (strlen($d) === 12) {
        return ean13_svg($d);
    }
    if (strlen($d) === 13) {
        // EAN-13 uniquement si la cle de controle est valide ;
        // sinon Code 128 (decode exactement les 13 chiffres, sans contrainte de cle)
        if (ean13_checksum(substr($d, 0, 12)) === $d[12]) {
            return ean13_svg($d);
        }
        return code128_svg($d);
    }
    return code128_svg($code);
}
