<?php
require_once __DIR__ . '/includes/db.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

$token = $_GET['token'] ?? '';
$message = '';
$type = 'err';

if ($token === '') {
    $message = 'Lien de confirmation invalide.';
} else {
    $st = db()->prepare(
        'SELECT id, email, prenom FROM users
         WHERE confirm_token = :t AND active = 0 AND confirm_expires > NOW()'
    );
    $st->execute([':t' => $token]);
    $user = $st->fetch();

    if ($user) {
        // Activation directe du compte (double opt-in par email)
        $up = db()->prepare(
            'UPDATE users SET active = 1, confirm_token = NULL, confirm_expires = NULL WHERE id = :id'
        );
        $up->execute([':id' => $user['id']]);

        $message = 'Votre email est confirmé. Votre compte est actif. Vous pouvez vous connecter.';
        $type = 'ok';
    } else {
        $message = 'Ce lien est invalide, expiré, ou le compte est déjà confirmé.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Confirmation - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Confirmation</h1>
  <p class="<?= $type ?>"><?= htmlspecialchars($message) ?></p>
  <p><a class="btn primary" href="login.php">Se connecter</a></p>
</main>
</body>
</html>