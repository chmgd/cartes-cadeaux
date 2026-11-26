<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/email.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}

if (!inscriptions_ouvertes()) {
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Inscription - Cartes Cadeaux</title>
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#1e1e2e">
    <link rel="stylesheet" href="assets/style.css">
    </head>
    <body class="auth">
    <main class="card">
      <h1>Créer un compte</h1>
      <p class="sub">Les inscriptions sont temporairement fermées. Revenez plus tard.</p>
    </main>
    </body>
    </html>
    <?php
    exit;
}

start_session();

// Si déjà connecté, rediriger vers l'accueil
if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $mdp      = $_POST['mdp'] ?? '';
    $mdp2     = $_POST['mdp2'] ?? '';
    $prenom   = trim($_POST['prenom'] ?? '');
    $rgpd     = isset($_POST['rgpd']);

    if ($email === '' || $mdp === '' || $prenom === '') {
        $erreur = 'Merci de remplir tous les champs.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreur = 'Adresse email invalide.';
    } elseif (strlen($mdp) < 8) {
        $erreur = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($mdp !== $mdp2) {
        $erreur = 'Les deux mots de passe ne correspondent pas.';
    } elseif (!$rgpd) {
        $erreur = 'Vous devez accepter la politique de confidentialité pour créer un compte.';
    } else {
        try {
            $hash  = password_hash($mdp, PASSWORD_DEFAULT);
            $token = bin2hex(random_bytes(32));
            $exp   = date('Y-m-d H:i:s', time() + 60 * 60 * 24); // 24h

            // Compte créé INACTIF (active=0) + token de confirmation
            // L'activation se fait par le clic de confirmation (double opt-in, directe)
            $st = db()->prepare(
                'INSERT INTO users (email, password_hash, prenom, active, confirm_token, confirm_expires)
                 VALUES (:e, :h, :p, 0, :t, :x)'
            );
            $st->execute([
                ':e' => strtolower($email),
                ':h' => $hash,
                ':p' => $prenom,
                ':t' => $token,
                ':x' => $exp,
            ]);

            // Envoi du mail de confirmation
            $mailOk = envoi_mail_confirmation(strtolower($email), $prenom, $token);

            if ($mailOk) {
                $succes = 'Un mail de confirmation vient d\'être envoyé à <strong>' . htmlspecialchars(strtolower($email)) . '</strong>. Cliquez sur le lien qu\'il contient pour activer votre compte.';
            } else {
                $succes = 'Compte créé. ⚠️ L\'envoi du mail de confirmation a échoué. Contactez un administrateur.';
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $erreur = 'Un compte existe déjà avec cet email.';
            } else {
                $erreur = 'Erreur lors de la création du compte.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Inscription - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Créer un compte</h1>
  <p class="sub">Pour gérer les cartes-cadeaux de la famille.</p>

  <?php if ($succes): ?>
    <p class="ok"><?= $succes ?></p>
    <p class="muted">Vous pourrez vous connecter dès que votre compte sera confirmé.</p>
    <p><a class="btn" href="login.php">Aller à la connexion</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post" autocomplete="on">
      <?= csrf_field() ?>
      <label>Prénom
        <input type="text" name="prenom" required value="<?= htmlspecialchars($prenom ?? '') ?>">
      </label>
      <label>Email
        <input type="email" name="email" required value="<?= htmlspecialchars($email ?? '') ?>">
      </label>
      <label>Mot de passe
        <input type="password" name="mdp" required minlength="8">
      </label>
      <label>Confirmer le mot de passe
        <input type="password" name="mdp2" required minlength="8">
      </label>
      <label class="check">
        <input type="checkbox" name="rgpd" required <?= !empty($rgpd) ? 'checked' : '' ?>>
        <span>J'accepte la <a href="confidentialite.php">politique de confidentialité</a> (traitement de mes données dans le cadre de ce service).</span>
      </label>
      <button class="btn primary" type="submit">Créer mon compte</button>
    </form>
    <p class="muted">Déjà inscrit ? <a href="login.php">Se connecter</a></p>
  <?php endif; ?>
</main>
</body>
</html>