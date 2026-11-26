<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/email.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

start_session();
if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreur = 'Adresse email invalide.';
    } else {
        // On vérifie si le compte existe (même inactif) pour générer un token
        $st = db()->prepare('SELECT id, prenom FROM users WHERE email = :e');
        $st->execute([':e' => $email]);
        $user = $st->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $exp   = date('Y-m-d H:i:s', time() + 60 * 60); // 1 heure

            $st = db()->prepare(
                'UPDATE users SET reset_token = :t, reset_expires = :x WHERE id = :u'
            );
            $st->execute([':t' => $token, ':x' => $exp, ':u' => $user['id']]);

            envoi_mail_reset($email, $user['prenom'], $token);
        }

        // Toujours le même message (évite de révéler si l'email existe)

        $succes = 'Si un compte existe avec cette adresse, un email de réinitialisation vient d\'être envoyé.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Mot de passe oublié - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Mot de passe oublié</h1>
  <p class="sub">Saisissez votre email pour recevoir un lien de réinitialisation.</p>

  <?php if ($succes): ?>
    <p class="ok"><?= htmlspecialchars($succes) ?></p>
    <p><a class="btn" href="login.php">Retour à la connexion</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <label>Email
        <input type="email" name="email" required autocomplete="email">
      </label>
      <button class="btn primary" type="submit">Envoyer le lien</button>
    </form>
    <p class="muted">Retour à la <a href="login.php">connexion</a></p>
  <?php endif; ?>
</main>
</body>
</html>