<?php
require_once __DIR__ . '/includes/db.php';
if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Compte supprimé - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Compte supprimé</h1>
  <p class="sub">Votre compte et vos données ont été définitivement supprimés. Merci.</p>
  <p><a class="btn primary" href="inscription.php">Retour à l'accueil</a></p>
</main>
</body>
</html>