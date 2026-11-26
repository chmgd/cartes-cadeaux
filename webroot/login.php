<?php
// La page de connexion reste accessible même quand l'interrupteur d'urgence
// coupe le site : un admin doit pouvoir se reconnecter pour rouvrir le site.

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/webauthn.php';

function connecter_utilisateur(array $user): void {
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $exp = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 60);
    $st = db()->prepare(
        'INSERT INTO sessions (user_id, token_hash, expires_at, last_seen_at, user_agent, ip)
         VALUES (:u, :h, :e, NOW(), :ua, :ip)'
    );
    $st->execute([
        ':u' => $user['id'],
        ':h' => $hash,
        ':e' => $exp,
        ':ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ':ip' => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
    ]);
    nettoyer_sessions_expirees();
    $_SESSION['token'] = $token;
    session_regenerate_id(true);
}

// Première connexion sans empreinte enregistrée : on propose l'enregistrement
// une seule fois, pour ne pas rebondir sur cette page à chaque connexion.
function destination_apres_connexion(int $userId): string {
    if (!empty($_COOKIE['bio_nudge'])) {
        return 'index.php';
    }
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM webauthn_keys WHERE user_id = :u');
        $st->execute([':u' => $userId]);
        if ((int)$st->fetchColumn() === 0) {
            return 'biometrie.php?bienvenue=1';
        }
    } catch (Throwable $e) {
    }
    return 'index.php';
}

start_session();
if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

// ------------------------------------------------------------------
// Défi WebAuthn, renvoyé en JSON au navigateur (connexion par empreinte)
// ------------------------------------------------------------------
if (($_GET['action'] ?? '') === 'passkey-challenge') {
    header('Content-Type: application/json');
    try {
        $email = strtolower(trim((string)($_GET['email'] ?? '')));
        $challenge = wb_challenge();
        $_SESSION['pk_challenge'] = $challenge;

        $creds = [];
        if ($email !== '') {
            $st = db()->prepare(
                'SELECT k.credential_id FROM webauthn_keys k
                 JOIN users u ON u.id = k.user_id
                 WHERE u.email = :e AND u.active = 1'
            );
            $st->execute([':e' => $email]);
            foreach ($st->fetchAll() as $r) {
                $bin = base64_decode($r['credential_id'], true);
                if ($bin !== false) {
                    $creds[] = wb_b64url_encode($bin);
                }
            }
            if (empty($creds)) {
                echo json_encode([
                    'error' => 'Aucune empreinte enregistrée pour cet email. Videz le champ, ou utilisez le mot de passe.',
                ]);
                exit;
            }
        }

        echo json_encode([
            'challenge' => wb_b64url_encode($challenge),
            'rpId' => wb_rp_id(),
            'credentials' => $creds,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['error' => 'Connexion par empreinte indisponible sur ce serveur.']);
    }
    exit;
}

$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $ajax = ($_POST['ajax'] ?? '') === '1';

    // --------------------------------------------------------------
    // Connexion par empreinte digitale
    // --------------------------------------------------------------
    if ($action === 'passkey') {
        $challenge = $_SESSION['pk_challenge'] ?? '';
        unset($_SESSION['pk_challenge']);

        $res = ['ok' => false, 'error' => 'Session expirée. Rechargez la page.'];
        if ($challenge !== '') {
            $res = wb_login_credential(
                (string)($_POST['id'] ?? ''),
                wb_b64url_decode((string)($_POST['clientDataJSON'] ?? '')),
                wb_b64url_decode((string)($_POST['authenticatorData'] ?? '')),
                wb_b64url_decode((string)($_POST['signature'] ?? '')),
                $challenge
            );
        }

        if ($res['ok']) {
            $st = db()->prepare('SELECT * FROM users WHERE id = :i AND active = 1');
            $st->execute([':i' => (int)($res['user_id'] ?? 0)]);
            $user = $st->fetch();
            if ($user) {
                connecter_utilisateur($user);
                nettoyer_tentatives($_SERVER['REMOTE_ADDR'] ?? '');
                if ($ajax) {
                    echo json_encode(['ok' => true, 'email' => $user['email']]);
                } else {
                    header('Location: index.php');
                }
                exit;
            }
            $res = ['ok' => false, 'error' => 'Compte introuvable ou désactivé.'];
        }

        if ($ajax) {
            echo json_encode(['ok' => false, 'error' => $res['error']]);
            exit;
        }
        $erreur = $res['error'];
    }

    // --------------------------------------------------------------
    // Connexion par mot de passe (repli)
    // --------------------------------------------------------------
    else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $mdp   = $_POST['mdp'] ?? '';
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '';

        if (tenter_login_verrouille($ip)) {
            $erreur = 'Trop de tentatives échouées. Réessayez dans 15 minutes.';
        } else {
            $st = db()->prepare('SELECT * FROM users WHERE email = :e AND active = 1');
            $st->execute([':e' => $email]);
            $user = $st->fetch();

            if ($user && password_verify($mdp, $user['password_hash'])) {
                connecter_utilisateur($user);
                nettoyer_tentatives($ip);
                header('Location: ' . destination_apres_connexion((int)$user['id']));
                exit;
            }
            enregistrer_tentative($email, $ip, false);
            $erreur = 'Email ou mot de passe incorrect.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Connexion - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Connexion</h1>
  <p class="sub">Gérer les cartes-cadeaux de la famille.</p>

  <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

  <button class="btn primary" type="button" id="passkey-btn" style="width:100%;padding:16px;font-size:1.05rem;">📱 Se connecter avec mon empreinte</button>
  <p class="status" id="passkey-status" style="display:none;"></p>

  <p class="muted" style="margin:18px 0 10px;">ou avec votre mot de passe</p>

  <form method="post">
    <?= csrf_field() ?>
    <label>Email
      <input type="email" name="email" required autocomplete="email">
    </label>
    <label>Mot de passe
      <input type="password" name="mdp" required autocomplete="current-password">
    </label>
    <button class="btn" type="submit">Se connecter</button>
  </form>
  <p class="muted"><a href="mot-de-passe-oublie.php">Mot de passe oublié ?</a></p>
  <p class="muted">Pas de compte ? <a href="inscription.php">S'inscrire</a></p>
</main>

<script>
const CSRF_TOKEN = '<?= csrf_token() ?>';

function b64urlToBuf(b64url) {
  const b64 = b64url.replace(/-/g, '+').replace(/_/g, '/');
  const bin = atob(b64);
  const bytes = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
  return bytes;
}
function bufToB64url(buf) {
  const bytes = new Uint8Array(buf);
  let bin = '';
  for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

const pkBtn = document.getElementById('passkey-btn');
const pkStatus = document.getElementById('passkey-status');
const emailInput = document.querySelector('input[name="email"]');

try {
  const saved = localStorage.getItem('cc_email');
  if (saved && !emailInput.value) emailInput.value = saved;
} catch (e) {}

function pkSay(text, kind) {
  pkStatus.style.display = '';
  pkStatus.textContent = text;
  pkStatus.className = 'status ' + (kind || 'wait');
}

pkBtn.addEventListener('click', async () => {
  const email = emailInput.value.trim();
  pkBtn.disabled = true;
  pkSay('Demande d\'autorisation…');

  try {
    if (!window.PublicKeyCredential) {
      pkSay('Ce navigateur ne gère pas l\'empreinte. Utilisez votre mot de passe.', 'err');
      pkBtn.disabled = false;
      return;
    }

    const r = await fetch('login.php?action=passkey-challenge&email=' + encodeURIComponent(email));
    const data = await r.json();
    if (data.error) {
      pkSay(data.error, 'err');
      pkBtn.disabled = false;
      return;
    }

    pkSay('Confirmez avec votre empreinte (ou Face ID)…');

    const cred = await navigator.credentials.get({
      publicKey: {
        challenge: b64urlToBuf(data.challenge),
        rpId: data.rpId,
        userVerification: 'required',
        timeout: 60000,
        allowCredentials: data.credentials.map(function (id) {
          return { id: b64urlToBuf(id), type: 'public-key' };
        })
      }
    });

    const body = new URLSearchParams();
    body.set('action', 'passkey');
    body.set('ajax', '1');
    body.set('csrf_token', CSRF_TOKEN);
    body.set('id', bufToB64url(cred.rawId));
    body.set('clientDataJSON', bufToB64url(cred.response.clientDataJSON));
    body.set('authenticatorData', bufToB64url(cred.response.authenticatorData));
    body.set('signature', bufToB64url(cred.response.signature));

    const resp = await fetch('login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    });
    const out = await resp.json();
    if (out.ok) {
      if (out.email) {
        try { localStorage.setItem('cc_email', out.email); } catch (e) {}
      }
      pkSay('Connecté.', 'ok');
      location.href = 'index.php';
      return;
    }
    pkSay(out.error || 'Connexion refusée.', 'err');
    pkBtn.disabled = false;
  } catch (err) {
    const nom = err && err.name ? err.name : '';
    if (nom === 'NotAllowedError' || nom === 'InvalidStateError' || nom === 'NotSupportedError') {
      pkSay('Aucune empreinte reconnue pour ce site. Connectez-vous une fois avec votre mot de passe, puis enregistrez votre empreinte.', 'err');
    } else {
      pkSay('Connexion impossible (' + (err && err.message ? err.message : err) + ').', 'err');
    }
    pkBtn.disabled = false;
  }
});
</script>
</body>
</html>
