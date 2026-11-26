<?php
require_once __DIR__ . '/includes/db.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

start_session();
$user = current_user();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Installer l'application - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php if ($user !== null): ?>
<header>
  <div class="who"><?= htmlspecialchars($user['prenom']) ?></div>
  <a class="logout" href="index.php">Retour</a>
</header>
<?php endif; ?>

<main class="home">
  <h1>Installer l'application</h1>
  <p class="sub">Ajoutez l'application à votre écran d'accueil pour l'ouvrir comme une vraie appli, en un clic, sans passer par le navigateur.</p>

  <button id="install-btn" class="btn primary" hidden>Installer l'application</button>

  <div class="steps">
    <h2>Sur Android (Chrome)</h2>
    <ol>
      <li>Ouvrez le site <strong><?= htmlspecialchars(BASE_URL) ?></strong> dans Chrome.</li>
      <li>Touchez le menu <strong>⋮</strong> (en haut à droite).</li>
      <li>Touchez <strong>« Ajouter à l'écran d'accueil »</strong> ou <strong>« Installer l'application »</strong>.</li>
      <li>Confirmez. Une icône apparaît sur votre écran d'accueil.</li>
    </ol>

    <h2>Sur iPhone (Safari)</h2>
    <ol>
      <li>Ouvrez le site <strong><?= htmlspecialchars(BASE_URL) ?></strong> dans Safari.</li>
      <li>Touchez le bouton <strong>Partager</strong> <span class="share">(carré avec flèche ↑)</span>.</li>
      <li>Touchez <strong>« Sur l'écran d'accueil »</strong>.</li>
      <li>Touchez <strong>« Ajouter »</strong>. Une icône apparaît sur votre écran d'accueil.</li>
    </ol>
  </div>

  <div class="notice">
    Vos informations (prénom, email, cartes, mouvements) ne servent qu'au fonctionnement de l'application.

    Elles ne sont jamais revendues, ni partagées à des tiers, ni utilisées à d'autres fins.

  </div>

  <p class="muted"><a href="index.php">← Retour</a></p>
</main>

<script>
let deferredPrompt = null;
const installBtn = document.getElementById('install-btn');

window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  deferredPrompt = e;
  installBtn.hidden = false;
});

installBtn.addEventListener('click', async () => {
  if (!deferredPrompt) return;
  deferredPrompt.prompt();
  const { outcome } = await deferredPrompt.userChoice;
  if (outcome === 'accepted') {
    installBtn.hidden = true;
  }
  deferredPrompt = null;
});
</script>
</body>
</html>