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

$uid = (int)$user['id'];
$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'infos') {
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $actuel = (string)($_POST['motdepasse_actuel'] ?? '');

        if ($prenom === '' || $email === '') {
            $erreur = 'Le prénom et l\'adresse email sont requis.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Adresse email invalide.';
        } elseif ($actuel === '' || !password_verify($actuel, (string)$user['password_hash'])) {
            $erreur = 'Mot de passe actuel incorrect.';
        } else {
            try {
                $st = db()->prepare('UPDATE users SET prenom = :p, email = :e WHERE id = :u');
                $st->execute([':p' => $prenom, ':e' => $email, ':u' => $uid]);
                journaliser($uid, 'profil_modifie', 'user', $uid, $prenom . ' · ' . $email);
                $succes = 'Informations mises à jour.';
            } catch (PDOException $e) {
                $erreur = 'Cette adresse email est déjà utilisée par un autre compte.';
            }
        }
    } elseif ($action === 'motdepasse') {
        $actuel = (string)($_POST['motdepasse_actuel'] ?? '');
        $nouveau = (string)($_POST['nouveau'] ?? '');
        $confirmation = (string)($_POST['confirmation'] ?? '');

        if (!password_verify($actuel, (string)$user['password_hash'])) {
            $erreur = 'Mot de passe actuel incorrect.';
        } elseif (strlen($nouveau) < 8) {
            $erreur = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($nouveau !== $confirmation) {
            $erreur = 'Les deux saisies du nouveau mot de passe diffèrent.';
        } else {
            $st = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :u');
            $st->execute([':h' => password_hash($nouveau, PASSWORD_DEFAULT), ':u' => $uid]);

            // Ferme les autres sessions : le changement de mot de passe les invalide.
            $st = db()->prepare('DELETE FROM sessions WHERE user_id = :u AND token_hash <> :t');
            $st->execute([':u' => $uid, ':t' => hash('sha256', (string)($_SESSION['token'] ?? ''))]);

            journaliser($uid, 'mot_de_passe_modifie', 'user', $uid, 'autres sessions fermées');
            session_regenerate_id(true);
            $succes = 'Mot de passe modifié. Les autres appareils ont été déconnectés.';
        }
    } elseif ($action === 'fermer_session' && isset($_POST['session_id'])) {
        $idSession = (int)$_POST['session_id'];
        $st = db()->prepare(
            'DELETE FROM sessions WHERE id = :i AND user_id = :u AND token_hash <> :t'
        );
        $st->execute([
            ':i' => $idSession,
            ':u' => $uid,
            ':t' => hash('sha256', (string)($_SESSION['token'] ?? '')),
        ]);
        if ($st->rowCount() > 0) {
            journaliser($uid, 'session_fermee', 'user', $uid, 'session ' . $idSession);
            $succes = 'Appareil déconnecté.';
        } else {
            $erreur = 'Session introuvable ou déjà fermée.';
        }
    } elseif ($action === 'fermer_sessions') {
        if (strtoupper(trim((string)($_POST['confirmation'] ?? ''))) !== 'OUI') {
            $erreur = 'Fermeture annulée : il fallait taper OUI.';
        } else {
            $st = db()->prepare('DELETE FROM sessions WHERE user_id = :u AND token_hash <> :t');
            $st->execute([':u' => $uid, ':t' => hash('sha256', (string)($_SESSION['token'] ?? ''))]);
            journaliser($uid, 'sessions_fermees', 'user', $uid, '');
            $succes = 'Les autres appareils ont été déconnectés.';
        }
    }
}

// Recharger l'utilisateur après modification
$st = db()->prepare('SELECT * FROM users WHERE id = :u');
$st->execute([':u' => $uid]);
$user = $st->fetch();

$hashCourant = hash('sha256', (string)($_SESSION['token'] ?? ''));
$st = db()->prepare(
    'SELECT id, token_hash, created_at, last_seen_at, user_agent
     FROM sessions
     WHERE user_id = :u AND expires_at > NOW()
     ORDER BY COALESCE(last_seen_at, created_at) DESC, id DESC'
);
$st->execute([':u' => $uid]);
$sessions = $st->fetchAll();
$nbSessions = count($sessions);
$nbAutresSessions = 0;
foreach ($sessions as $sess) {
    if (!hash_equals($sess['token_hash'], $hashCourant)) {
        $nbAutresSessions++;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Mon compte - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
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

<main class="home" style="max-width:520px;">
  <p class="section-head"><a class="back-link" href="index.php">← Accueil</a></p>

  <h1>Mon compte</h1>
  <p class="sub">Compte créé le <?= date('d/m/Y', strtotime($user['created_at'])) ?><?= ($user['role'] ?? '') === 'admin' ? ' · administrateur' : '' ?>.</p>

  <?php if ($succes): ?><p class="ok"><?= htmlspecialchars($succes) ?></p><?php endif; ?>
  <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="infos">
    <label>Prénom
      <input type="text" name="prenom" required value="<?= htmlspecialchars($user['prenom']) ?>">
    </label>
    <label>Adresse email
      <input type="email" name="email" required value="<?= htmlspecialchars($user['email']) ?>">
    </label>
    <label>Mot de passe actuel (pour confirmer)
      <input type="password" name="motdepasse_actuel" required autocomplete="current-password">
    </label>
    <button class="btn primary" type="submit">Enregistrer</button>
  </form>

  <h2 style="margin-top:28px;">Changer le mot de passe</h2>
  <p class="sub">Le changement déconnecte les autres appareils.</p>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="motdepasse">
    <label>Mot de passe actuel
      <input type="password" name="motdepasse_actuel" required autocomplete="current-password">
    </label>
    <label>Nouveau mot de passe (8 caractères minimum)
      <input type="password" name="nouveau" required minlength="8" autocomplete="new-password">
    </label>
    <label>Confirmation
      <input type="password" name="confirmation" required minlength="8" autocomplete="new-password">
    </label>
    <button class="btn primary" type="submit">Changer le mot de passe</button>
  </form>

  <h2 style="margin-top:28px;">Appareils connectés</h2>
  <p class="sub">
    <?= $nbSessions ?> session(s) enregistrée(s)<?= $nbAutresSessions > 0 ? ', dont ' . $nbAutresSessions . ' autre(s) que cet appareil' : '' ?>.
    Une session s'ouvre à chaque connexion ; les anciennes restent valides soixante jours.
  </p>

  <ul class="sessions">
    <?php foreach ($sessions as $sess): ?>
    <?php $estCourante = hash_equals($sess['token_hash'], $hashCourant); ?>
    <li>
      <div>
        <strong><?= htmlspecialchars(appareil_lisible($sess['user_agent'])) ?></strong>
        <?php if ($estCourante): ?><span class="badge-prio">Cet appareil</span><?php endif; ?>
        <br>
        <span class="muted" style="text-align:left;">
          Ouverte le <?= date('d/m/Y', strtotime($sess['created_at'])) ?>
          <?php if (!empty($sess['last_seen_at'])): ?>
          · dernière activité le <?= date('d/m/Y à H:i', strtotime($sess['last_seen_at'])) ?>
          <?php else: ?>
          · jamais utilisée depuis
          <?php endif; ?>
        </span>
      </div>
      <?php if (!$estCourante): ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="fermer_session">
        <input type="hidden" name="session_id" value="<?= (int)$sess['id'] ?>">
        <button class="btn-small" type="submit" style="border-color:var(--red);color:#fca5a5;">Fermer</button>
      </form>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($nbAutresSessions > 0): ?>
  <form method="post" onsubmit="return confirm('Déconnecter les autres appareils ?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="fermer_sessions">
    <label>Tapez OUI pour confirmer
      <input type="text" name="confirmation" required>
    </label>
    <button class="btn" type="submit" style="border-color:var(--red);color:#fca5a5;">Déconnecter les autres appareils</button>
  </form>
  <?php endif; ?>

  <p class="muted" style="margin-top:24px;"><a href="supprimer-compte.php">Supprimer mon compte</a></p>
</main>
<script src="assets/app.js" defer></script>
</body>
</html>
