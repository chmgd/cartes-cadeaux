<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/enseignes.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

start_session();
$user = current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}

$uid = (int)$user['id'];
$visibilite = '(c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))';

// Six derniers mois, du plus ancien au plus récent
$nomsMois = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
    'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$mois = [];
$premier = new DateTimeImmutable('first day of this month');
for ($i = 5; $i >= 0; $i--) {
    $d = $premier->modify('-' . $i . ' month');
    $mois[$d->format('Y-m')] = [
        'label' => $nomsMois[(int)$d->format('n')] . ' ' . $d->format('Y'),
        'depense' => 0.0,
        'nb' => 0,
    ];
}

$st = db()->prepare(
    'SELECT DATE_FORMAT(m.created_at, \'%Y-%m\') AS mois, SUM(m.montant) AS depense, COUNT(*) AS nb
     FROM mouvements m
     JOIN cartes c ON c.id = m.carte_id
     WHERE m.type = \'debit\'
       AND m.created_at >= :debut
       AND ' . $visibilite . '
     GROUP BY mois'
);
$st->execute([':debut' => $premier->modify('-5 month')->format('Y-m-01'), ':u' => $uid]);
foreach ($st->fetchAll() as $ligne) {
    if (isset($mois[$ligne['mois']])) {
        $mois[$ligne['mois']]['depense'] = (float)$ligne['depense'];
        $mois[$ligne['mois']]['nb'] = (int)$ligne['nb'];
    }
}

$maxMois = 0.0;
foreach ($mois as $m) {
    $maxMois = max($maxMois, $m['depense']);
}

// Top enseignes sur la même période
$st = db()->prepare(
    'SELECT e.nom, SUM(m.montant) AS depense, COUNT(*) AS nb
     FROM mouvements m
     JOIN cartes c ON c.id = m.carte_id
     JOIN enseignes e ON e.id = c.enseigne_id
     WHERE m.type = \'debit\'
       AND m.created_at >= :debut
       AND ' . $visibilite . '
     GROUP BY e.id, e.nom
     ORDER BY depense DESC
     LIMIT 5'
);
$st->execute([':debut' => $premier->modify('-5 month')->format('Y-m-01'), ':u' => $uid]);
$topEnseignes = $st->fetchAll();
$maxEnseigne = 0.0;
foreach ($topEnseignes as $t) {
    $maxEnseigne = max($maxEnseigne, (float)$t['depense']);
}

// Totaux courants
$st = db()->prepare(
    'SELECT COALESCE(SUM(solde), 0) AS solde,
            COALESCE(SUM(valeur_faciale - prix_achat), 0) AS economies
     FROM cartes c
     WHERE c.archive = 0 AND ' . $visibilite
);
$st->execute([':u' => $uid]);
$courant = $st->fetch();

$totalPeriode = 0.0;
$nbPeriode = 0;
foreach ($mois as $m) {
    $totalPeriode += $m['depense'];
    $nbPeriode += $m['nb'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Bilan - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
  <div class="who"><?= htmlspecialchars($user['prenom']) ?></div>
  <div class="header-actions">
    <a class="logout" href="index.php">Accueil</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="home" style="max-width:560px;">
  <p class="section-head"><a class="back-link" href="index.php">← Accueil</a></p>

  <h1>Bilan</h1>
  <p class="sub">Six derniers mois, cartes que vous pouvez voir.</p>

  <ul class="stats-list">
    <li><span>Dépensé sur la période</span><strong><?= euros($totalPeriode) ?></strong></li>
    <li><span>Paiements enregistrés</span><strong><?= $nbPeriode ?></strong></li>
    <li><span>Solde disponible aujourd'hui</span><strong><?= euros((float)$courant['solde']) ?></strong></li>
    <li><span>Économies sur les cartes actives</span><strong><?= euros((float)$courant['economies']) ?></strong></li>
  </ul>

  <h2 style="margin-top:28px;">Dépenses par mois</h2>
  <ul class="barres">
    <?php foreach ($mois as $m): ?>
    <li>
      <span class="barre-libelle"><?= $m['label'] ?></span>
      <span class="barre-piste">
        <span class="barre-valeur" style="width: <?= $maxMois > 0 ? round($m['depense'] / $maxMois * 100) : 0 ?>%;"></span>
      </span>
      <span class="barre-montant"><?= euros($m['depense']) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>

  <h2 style="margin-top:28px;">Où l'argent est dépensé</h2>
  <?php if (count($topEnseignes) === 0): ?>
    <p class="muted">Aucun débit sur la période.</p>
  <?php else: ?>
  <ul class="barres">
    <?php foreach ($topEnseignes as $t): ?>
    <li>
      <span class="barre-libelle"><?= htmlspecialchars($t['nom']) ?></span>
      <span class="barre-piste">
        <span class="barre-valeur" style="width: <?= $maxEnseigne > 0 ? round((float)$t['depense'] / $maxEnseigne * 100) : 0 ?>%;"></span>
      </span>
      <span class="barre-montant"><?= euros((float)$t['depense']) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <p class="muted" style="margin-top:22px;"><a href="historique-global.php">Voir tous les mouvements</a></p>
</main>
<script src="assets/app.js" defer></script>
</body>
</html>
