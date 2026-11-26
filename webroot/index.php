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

// Enseignes affichées : celles actives pour cet utilisateur (cartes à solde>0
// ou taggées "active" par l'utilisateur)
$enseignes = enseignes_actives((int)$user['id']);
$nbTotalEnseignes = (int)db()->query('SELECT COUNT(*) FROM enseignes')->fetchColumn();

$totalGlobal = 0.0;
$totalEconomies = 0.0;
$enseigneData = [];
$nbCartesParEnseigne = [];
$uid = (int)$user['id'];
foreach ($enseignes as $e) {
    $eid = (int)$e['id'];
    $solde = solde_enseigne($eid, $uid);
    $sousSeuil = enseigne_sous_seuil($eid, $uid);

    $st = db()->prepare('SELECT COALESCE(SUM(valeur_faciale - prix_achat),0) FROM cartes WHERE enseigne_id = :e AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))');
    $st->execute([':e' => $eid, ':u' => $uid]);
    $economies = (float)$st->fetchColumn();

    $st = db()->prepare('SELECT COUNT(*) FROM cartes WHERE enseigne_id = :e AND archive = 0 AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))');
    $st->execute([':e' => $eid, ':u' => $uid]);
    $nbCartes = (int)$st->fetchColumn();

    $totalGlobal += $solde;
    $totalEconomies += $economies;

    $enseigneData[] = [
        'id' => $eid,
        'nom' => $e['nom'],
        'logo' => logo_enseigne($e),
        'solde' => $solde,
        'nb_cartes' => $nbCartes,
        'sous_seuil' => $sousSeuil,
    ];

    $nbCartesParEnseigne[$eid] = $nbCartes;
}

$expirantes = cartes_expirantes($uid);

// Dépenses du mois en cours (cartes visibles)
$st = db()->prepare(
    'SELECT COALESCE(SUM(m.montant), 0) AS depense, COUNT(*) AS nb
     FROM mouvements m
     JOIN cartes c ON c.id = m.carte_id
     WHERE m.type = \'debit\'
       AND m.created_at >= DATE_FORMAT(CURDATE(), \'%Y-%m-01\')
       AND (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))'
);
$st->execute([':u' => $uid]);
$moisCourant = $st->fetch();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
  <div class="who"><?= htmlspecialchars($user['prenom']) ?></div>
  <div class="header-actions">
    <a class="logout" href="compte.php">Mon compte</a>
    <a class="logout" href="biometrie.php">Empreinte</a>
    <a class="logout" href="installer.php">Installer l'appli</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="home">
  <h1>Cartes Cadeaux</h1>
  <p class="sub">Vos cartes par enseigne. Touchez une enseigne pour payer.</p>

  <?php if (count($expirantes) > 0): ?>
  <section class="alerte-validite">
    <h2>À utiliser avant expiration</h2>
    <ul>
      <?php foreach ($expirantes as $c): ?>
      <?php $j = jours_restants($c['fin_validite']); ?>
      <li>
        <a href="paiement.php?carte=<?= (int)$c['id'] ?>">
          <?= htmlspecialchars($c['enseigne_nom']) ?> · <?= num_short($c['num_carte']) ?>
        </a>
        <span class="quand<?= $j < 0 ? ' expiree' : '' ?>">
          <?= $j < 0 ? 'Expirée depuis ' . abs($j) . ' j' : ($j === 0 ? "Expire aujourd'hui" : 'J-' . $j) ?>
          · <?= euros((float)$c['solde']) ?>
        </span>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <ul class="enseigne-list" id="list">
    <?php foreach ($enseigneData as $d): ?>
    <li>
      <a class="enseigne-item" href="enseigne.php?id=<?= $d['id'] ?>">
        <span class="enseigne-logo">
          <?php if ($d['logo'] !== ''): ?>
            <img src="<?= htmlspecialchars($d['logo']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
          <?php endif; ?>
        </span>
        <span class="enseigne-nom"><?= htmlspecialchars($d['nom']) ?></span>
        <span class="enseigne-solde">
          <span class="montant"><?= euros($d['solde']) ?></span>
          <br>
          <span class="sous"><?= $nbCartesParEnseigne[$d['id']] ?> carte(s)</span>
          <?php if ($d['sous_seuil']): ?>
            <br><span class="badge-reapro">À réapprovisionner</span>
          <?php endif; ?>
        </span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>

  <?php if (empty($enseigneData)): ?>
    <p class="muted">Aucune enseigne enregistrée. Ajoutez une carte pour commencer.</p>
  <?php endif; ?>

  <?php if (count($enseigneData) < $nbTotalEnseignes): ?>
    <p style="text-align:center;margin:8px 0;">
      <a href="enseignes-toutes.php">Voir toutes les enseignes (<?= $nbTotalEnseignes - count($enseigneData) ?> autres)</a>
    </p>
  <?php endif; ?>

  <div class="totaux">
    <div>Total des cartes<br><span class="val"><?= euros($totalGlobal) ?></span></div>
    <div>Économies réalisées<br><span class="val"><?= euros($totalEconomies) ?></span></div>
    <div>Dépensé ce mois-ci<br><span class="val"><?= euros((float)$moisCourant['depense']) ?></span>
      <br><span style="color:var(--muted);font-size:.78rem;"><?= (int)$moisCourant['nb'] ?> paiement(s)</span></div>
  </div>

  <a class="big-btn" href="ajout-carte.php">+ Ajouter une carte</a>
</main>

<footer class="site-footer">
  <a href="confidentialite.php">Politique de confidentialité</a>
  <span class="sep">·</span>
  <a href="bilan.php">Bilan</a>
  <span class="sep">·</span>
  <a href="historique-global.php">Derniers mouvements</a>
  <span class="sep">·</span>
  <a href="export.php?type=cartes">Exporter les cartes</a>
  <span class="sep">·</span>
  <a href="export.php?type=mouvements">Exporter les mouvements</a>
</footer>

<script src="assets/app.js" defer></script>
</body>
</html>