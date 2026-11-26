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

// Bascule d'épinglage d'une enseigne
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_pin') {
    csrf_check();
    $eidPin = (int)($_POST['enseigne_id'] ?? 0);
    if ($eidPin > 0) {
        toggle_enseigne_active((int)$user['id'], $eidPin);
    }
    header('Location: enseignes-toutes.php');
    exit;
}

// Liste de toutes les enseignes
$enseignes = db()->query('SELECT * FROM enseignes ORDER BY nom ASC')->fetchAll();
$uid = (int)$user['id'];
$data = [];
foreach ($enseignes as $e) {
    $eid = (int)$e['id'];
    $data[] = [
        'id' => $eid,
        'nom' => $e['nom'],
        'logo' => logo_enseigne($e),
        'solde' => solde_enseigne($eid, $uid),
        'auto' => enseigne_auto_active($eid, $uid),
        'epinglee' => enseigne_togglee_active($uid, $eid),
    ];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Toutes les enseignes - Cartes Cadeaux</title>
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
  <p class="section-head"><a class="back-link" href="index.php">← Accueil</a></p>
  <h1>Toutes les enseignes</h1>
  <p class="sub">Épinglez les enseignes que vous utilisez pour les afficher en haut de l'accueil.</p>

  <ul class="enseigne-list">
    <?php foreach ($data as $d): ?>
    <li>
      <div class="enseigne-item" style="display:flex;align-items:center;gap:14px;">
        <span class="enseigne-logo">
          <?php if ($d['logo'] !== ''): ?>
            <img src="<?= htmlspecialchars($d['logo']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
          <?php endif; ?>
        </span>
        <span style="flex-grow:1;">
          <span class="enseigne-nom" style="display:block;"><?= htmlspecialchars($d['nom']) ?></span>
          <span class="sous" style="color:var(--muted);font-size:.8rem;">
            <?= euros($d['solde']) ?>
            <?php if ($d['auto']): ?> · <span style="color:#86efac;">cartes actives</span><?php endif; ?>
          </span>
        </span>
        <form method="post" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle_pin">
          <input type="hidden" name="enseigne_id" value="<?= $d['id'] ?>">
          <button class="btn-small <?= $d['epinglee'] ? 'primary' : '' ?>" type="submit">
            <?= $d['epinglee'] ? '📌 Épinglée' : 'Épingler' ?>
          </button>
        </form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</main>
</body>
</html>