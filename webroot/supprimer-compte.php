<?php
require_once __DIR__ . '/includes/db.php';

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

$done = false;

// Suppression définitive du compte et de toutes ses données
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirmer'])) {
    csrf_check();
    $st = db()->prepare('DELETE FROM users WHERE id = :id');
    $st->execute([':id' => $user['id']]);

    // Purge de la session
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();

    $done  = true;
}

if (!empty($done)) {
    header('Location: compte-supprime.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Supprimer mon compte - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Supprimer mon compte</h1>
  <p class="sub">Votre compte et toutes vos données seront <strong>définitivement effacés</strong>. Cette action est irréversible.</p>

  <form method="post">
    <?= csrf_field() ?>
    <button class="btn danger-btn" type="submit" name="confirmer" value="1"
            onclick="return confirm('Confirmer la suppression définitive de votre compte ?');">
      Supprimer définitivement mon compte
    </button>
  </form>

  <p class="muted"><a href="index.php">← Annuler et revenir</a></p>
</main>
</body>
</html>