<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/enseignes.php';
require_once __DIR__ . '/includes/barcode.php';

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

// Bascule d'épinglage de l'enseigne
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_pin') {
    csrf_check();
    $eidPin = (int)($_POST['enseigne_id'] ?? 0);
    if ($eidPin > 0) {
        toggle_enseigne_active((int)$user['id'], $eidPin);
    }
    header('Location: enseigne.php?id=' . $eidPin);
    exit;
}

$eid = (int)($_GET['id'] ?? 0);
$enseigne = null;
$cartes = [];
$cartesTerminees = [];
$economiesEnseigne = 0.0;
$depenseEnseigne = 0.0;
$soldeTotal = 0.0;
$uid = (int)$user['id'];

if ($eid > 0) {
    $st = db()->prepare('SELECT * FROM enseignes WHERE id = :i');
    $st->execute([':i' => $eid]);
    $enseigne = $st->fetch();

    if ($enseigne) {
        // Cartes actives VISIBLES par l'utilisateur : triées par solde croissant
        $st = db()->prepare(
            'SELECT * FROM cartes
             WHERE enseigne_id = :e AND archive = 0
               AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))
             ORDER BY solde ASC, id ASC'
        );
        $st->execute([':e' => $eid, ':u' => $uid]);
        $cartes = $st->fetchAll();

        foreach ($cartes as $c) {
            $soldeTotal += (float)$c['solde'];
        }

        // Cartes terminées (solde épuisé) visibles par l'utilisateur
        $st = db()->prepare(
            'SELECT * FROM cartes
             WHERE enseigne_id = :e AND archive = 1
               AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))
             ORDER BY COALESCE(fin_validite, date_achat) DESC, id DESC'
        );
        $st->execute([':e' => $eid, ':u' => $uid]);
        $cartesTerminees = $st->fetchAll();

        // Statistiques de l'enseigne pour cet utilisateur
        $st = db()->prepare(
            'SELECT COALESCE(SUM(valeur_faciale - prix_achat), 0) FROM cartes
             WHERE enseigne_id = :e
               AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))'
        );
        $st->execute([':e' => $eid, ':u' => $uid]);
        $economiesEnseigne = (float)$st->fetchColumn();

        $st = db()->prepare(
            'SELECT COALESCE(SUM(m.montant), 0) FROM mouvements m
             JOIN cartes c ON c.id = m.carte_id
             WHERE c.enseigne_id = :e AND m.type = \'debit\'
               AND (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))'
        );
        $st->execute([':e' => $eid, ':u' => $uid]);
        $depenseEnseigne = (float)$st->fetchColumn();
    }
}

if (!$enseigne) {
    header('Location: index.php');
    exit;
}

// Épinglée par l'utilisateur ?
$epinglee = enseigne_togglee_active((int)$user['id'], $eid);
// Accès à la carte prioritaire : la première carte visible
$cartePrioritaire = null;
if (count($cartes) > 0) {
    $cartePrioritaire = $cartes[0];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= htmlspecialchars($enseigne['nom']) ?> - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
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

<main class="home">
  <p class="section-head"><a class="back-link" href="index.php">← Toutes les enseignes</a></p>

  <?php if (($_GET['modifiee'] ?? '') === '1'): ?>
  <p class="ok">Carte modifiée.</p>
  <?php endif; ?>
  <?php if (($_GET['supprimee'] ?? '') === '1'): ?>
  <p class="ok">Carte supprimée. Une copie a été conservée en base.</p>
  <?php endif; ?>

  <div class="enseigne-head">
    <div class="logo-big">
      <?php $logo = logo_enseigne($enseigne); ?>
      <?php if ($logo !== ''): ?>
        <img src="<?= htmlspecialchars($logo) ?>" alt="" referrerpolicy="no-referrer">
      <?php endif; ?>
    </div>
    <div class="infos">
      <h1><?= htmlspecialchars($enseigne['nom']) ?></h1>
      <div class="total">Solde total : <strong><?= euros($soldeTotal) ?></strong></div>
      <div class="total"><?= count($cartes) ?> carte(s) active(s)</div>
      <form method="post" style="margin:8px 0 0;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="toggle_pin">
        <input type="hidden" name="enseigne_id" value="<?= $eid ?>">
        <button class="btn-small <?= $epinglee ? 'primary' : '' ?>" type="submit">
          <?= $epinglee ? '📌 Épinglée' : 'Épingler' ?>
        </button>
      </form>
    </div>
  </div>

  <?php if (count($cartes) === 0): ?>
    <p class="muted">Aucune carte active pour cette enseigne. Ajoutez-en une, ou achetez des cartes.</p>
  <?php else: ?>

    <?php foreach ($cartes as $i => $c): ?>
    <div class="carte-item">
      <div class="ligne1">
        <span class="carte-num">
          <?= num_short($c['num_carte']) ?>
          <?php if ($i === 0): ?><span class="badge-prio">Prioritaire</span><?php endif; ?>
          <?php if ($c['type'] === 'personnel'): ?><span class="badge-perso">Perso</span><?php endif; ?>
        </span>
        <span class="carte-solde"><?= euros((float)$c['solde']) ?></span>
      </div>
      <?php $j = jours_restants($c['fin_validite']); ?>
      <div class="carte-meta">
        Achetée le <?= !empty($c['date_achat']) ? date('d/m/Y', strtotime($c['date_achat'])) : '—' ?>
        · fin de validité <?= !empty($c['fin_validite']) ? date('d/m/Y', strtotime($c['fin_validite'])) : '—' ?>
        <?php if ($j <= 30): ?>
        <span class="badge-validite<?= $j < 0 ? ' expiree' : '' ?>">
          <?= $j < 0 ? 'Expirée' : ($j === 0 ? "Expire aujourd'hui" : 'Expire dans ' . $j . ' j') ?>
        </span>
        <?php endif; ?>
      </div>
      <div class="carte-actions">
        <a class="btn-small primary" href="paiement.php?carte=<?= $c['id'] ?>">💳 Afficher pour payer</a>
        <a class="btn-small" href="historique.php?carte=<?= $c['id'] ?>">Historique</a>
        <a class="btn-small" href="modifier-carte.php?carte=<?= $c['id'] ?>">Modifier</a>
      </div>
    </div>
    <?php endforeach; ?>

  <?php endif; ?>

  <a class="big-btn" href="ajout-carte.php?enseigne=<?= $eid ?>">+ Ajouter une carte</a>

  <h2 style="margin-top:28px;">Statistiques</h2>
  <ul class="stats-list">
    <li><span>Économies réalisées</span><strong><?= euros($economiesEnseigne) ?></strong></li>
    <li><span>Total dépensé</span><strong><?= euros($depenseEnseigne) ?></strong></li>
    <li><span>Cartes en cours</span><strong><?= count($cartes) ?></strong></li>
    <li><span>Cartes terminées</span><strong><?= count($cartesTerminees) ?></strong></li>
  </ul>

  <?php if (count($cartesTerminees) > 0): ?>
  <details class="terminees">
    <summary>Voir les cartes terminées (<?= count($cartesTerminees) ?>)</summary>
    <ul>
      <?php foreach ($cartesTerminees as $c): ?>
      <li>
        <span><?= num_short($c['num_carte']) ?>
          <?php if ($c['type'] === 'personnel'): ?><span class="badge-perso">Perso</span><?php endif; ?>
          <?php if (!empty($c['fin_validite'])): ?> · fin <?= date('d/m/Y', strtotime($c['fin_validite'])) ?><?php endif; ?>
        </span>
        <span>
          <a href="historique.php?carte=<?= (int)$c['id'] ?>">Historique</a>
          <a href="ajout-carte.php?renouveler=<?= (int)$c['id'] ?>">Renouveler</a>
        </span>
      </li>
      <?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>

</main>
<script src="assets/app.js" defer></script>
</body>
</html>