<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/enseignes.php';

start_session();
$user = current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

$uid = (int)$user['id'];
$type = (($_GET['type'] ?? '') === 'mouvements') ? 'mouvements' : 'cartes';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="cartes-' . $type . '-' . date('Ymd') . '.csv"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Neutralise les débuts de formule interprétés par les tableurs
function csv_texte($valeur): string {
    $texte = (string)$valeur;
    if ($texte !== '' && in_array($texte[0], ['=', '+', '-', '@'], true)) {
        return "'" . $texte;
    }
    return $texte;
}

function csv_montant($valeur): string {
    return number_format((float)$valeur, 2, ',', '');
}

$sortie = fopen('php://output', 'w');
fwrite($sortie, "\xEF\xBB\xBF");

if ($type === 'cartes') {
    fputcsv($sortie, ['Enseigne', 'Numéro', 'Valeur faciale', 'Prix d\'achat', 'Solde',
        'Date d\'achat', 'Fin de validité', 'Type', 'Propriétaire', 'État'], ';');

    $st = db()->prepare(
        'SELECT c.*, e.nom AS enseigne_nom, u.prenom AS proprietaire
         FROM cartes c
         JOIN enseignes e ON e.id = c.enseigne_id
         LEFT JOIN users u ON u.id = c.owner_user_id
         WHERE (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))
         ORDER BY e.nom ASC, c.id ASC'
    );
    $st->execute([':u' => $uid]);

    foreach ($st->fetchAll() as $c) {
        fputcsv($sortie, [
            csv_texte($c['enseigne_nom']),
            csv_texte($c['num_carte']),
            csv_montant($c['valeur_faciale']),
            csv_montant($c['prix_achat']),
            csv_montant($c['solde']),
            (string)($c['date_achat'] ?? ''),
            (string)($c['fin_validite'] ?? ''),
            $c['type'] === 'personnel' ? 'Personnel' : 'Commun',
            csv_texte($c['proprietaire'] ?? ''),
            ((int)$c['archive'] === 1) ? 'Terminée' : 'En cours',
        ], ';');
    }
} else {
    fputcsv($sortie, ['Date', 'Enseigne', 'Numéro', 'Type', 'Montant', 'Solde après', 'Note', 'Utilisateur'], ';');

    $st = db()->prepare(
        'SELECT m.*, e.nom AS enseigne_nom, c.num_carte, u.prenom AS qui
         FROM mouvements m
         JOIN cartes c ON c.id = m.carte_id
         JOIN enseignes e ON e.id = c.enseigne_id
         LEFT JOIN users u ON u.id = m.user_id
         WHERE (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))
         ORDER BY m.created_at DESC, m.id DESC'
    );
    $st->execute([':u' => $uid]);

    $libelles = ['creation' => 'Création', 'recharge' => 'Recharge', 'debit' => 'Débit'];
    foreach ($st->fetchAll() as $m) {
        fputcsv($sortie, [
            date('d/m/Y H:i', strtotime($m['created_at'])),
            csv_texte($m['enseigne_nom']),
            csv_texte(num_short((string)$m['num_carte'])),
            $libelles[$m['type']] ?? $m['type'],
            csv_montant($m['montant']),
            csv_montant($m['solde_apres']),
            csv_texte($m['note'] ?? ''),
            csv_texte($m['qui'] ?? ''),
        ], ';');
    }
}

fclose($sortie);
