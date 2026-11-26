<?php
// Genere les SVG de test (nouveau generateur + ancien depuis le zip de deploiement)
$outDir = '/var/folders/3p/3bfmwrj96nzcp2s_wdl9z0t40000gn/T/opencode/barcode-test';
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}
foreach (glob($outDir . '/*') as $f) {
    unlink($f);
}

require __DIR__ . '/../webroot/includes/barcode.php';

// Ancien generateur (avant correctif) extrait du zip de deploiement
$oldZip = __DIR__ . '/../cartes-cadeaux-deploy.zip';
$oldFile = $outDir . '/old_barcode.php';
exec('unzip -p ' . escapeshellarg($oldZip) . ' webroot/includes/barcode.php > ' . escapeshellarg($oldFile));

$expected = [];

function save_svg(string $name, string $svg, string $outDir, string $expectedVal, array &$expected): void
{
    // largeur explicite pour un rendu PNG fiable (geometrie identique a la production)
    $svg = str_replace(
        'style="width:100%;max-width:420px;display:block;background:#fff;"',
        'width="840" style="background:#fff;"',
        $svg
    );
    file_put_contents($outDir . '/' . $name . '.svg', $svg);
    $expected[$name] = $expectedVal;
}

// Nouveau generateur
save_svg('new_ean13_valide', barcode_svg('4006381333931'), $outDir, '4006381333931', $expected);
save_svg('new_ean13_12chiffres', barcode_svg('234567890123'), $outDir, '2345678901234', $expected);
save_svg('new_c128_cle_invalide', barcode_svg('4006381333932'), $outDir, '4006381333932', $expected);
save_svg('new_c128_19chiffres', barcode_svg('1234567890123456789'), $outDir, '1234567890123456789', $expected);
save_svg('new_c128_15chiffres', barcode_svg('123456789012345'), $outDir, '123456789012345', $expected);
save_svg('new_c128_alpha', barcode_svg('X1Y2Z3'), $outDir, 'X1Y2Z3', $expected);

// Ancien generateur (doit echouer au scan)
require $oldFile;
$expected['old_ean13_valide'] = '4006381333931';
file_put_contents($outDir . '/old_ean13_valide.svg', str_replace(
    'style="width:100%;max-width:420px;display:block;background:#fff;"',
    'width="840" style="background:#fff;"',
    barcode_svg('4006381333931')
));
$expected['old_c128_valide'] = '4006381333931';
file_put_contents($outDir . '/old_c128_valide.svg', str_replace(
    'style="width:100%;max-width:420px;display:block;background:#fff;"',
    'width="840" style="background:#fff;"',
    barcode_svg('4006381333931')
));

file_put_contents($outDir . '/expected.json', json_encode($expected, JSON_PRETTY_PRINT));
echo "SVG generes dans $outDir\n";
foreach ($expected as $k => $v) {
    echo "  $k => $v\n";
}
