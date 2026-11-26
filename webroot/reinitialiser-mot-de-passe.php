<?php
require_once __DIR__ . '/includes/db.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

start_session();

$token = trim($_GET['token'] ?? '');
$valid = false;
$email = '';
$uid = null;

if ($token !== '') {
    $st = db()->prepare(
        'SELECT id, email, prenom FROM users
         WHERE reset_token = :t AND reset_expires > NOW()'
    );
    $st->execute([':t' => $token]);
    $user = $st->fetch();
    if ($user) {
        $valid = true;
        $email = $user['email'];
        $uid = (int)$user['id'];
    }
}

$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
    csrf_check();
    $mdp  = $_POST['mdp'] ?? '';
    $mdp2 = $_POST['mdp2'] ?? '';

    if (strlen($mdp) < 8) {
        $erreur = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($mdp !== $mdp2) {
        $erreur = 'Les deux mots de passe ne correspondent pas.';
    } else {
        $hash = password_hash($mdp, PASSWORD_DEFAULT);
        $st = db()->prepare(
            'UPDATE users SET password_hash = :h, reset_token = NULL, reset_expires = NULL WHERE id = :u'
        );
        $st->execute([':h' => $hash, ':u' => $uid]);

        // Invalider les sessions existantes du compte
        $st = db()->prepare('DELETE FROM sessions WHERE user_id = :u');
        $st->execute([':u' => $uid]);

        $succes = 'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Réinitialiser le mot de passe - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Réinitialiser le mot de passe</h1>

  <?php if ($succes): ?>
    <p class="ok"><?= htmlspecialchars($succes) ?></p>
    <p><a class="btn" href="login.php">Aller à la connexion</a></p>
  <?php elseif (!$valid): ?>
    <p class="err">Ce lien de réinitialisation est invalide ou a expiré.</p>
    <p class="muted"><a href="mot-de-passe-oublie.php">Demander un nouveau lien</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <label>Nouveau mot de passe
        <input type="password" name="mdp" required minlength="8" autocomplete="new-password">
      </label>
      <label>Confirmer le mot de passe
        <input type="password" name="mdp2" required minlength="8" autocomplete="new-password">
      </label>
      <button class="btn primary" type="submit">Changer le mot de passe</button>
    </form>
    <p class="muted">Retour à la <a href="login.php">connexion</a></p>
  <?php endif; ?>
</main>
</body>
</html>