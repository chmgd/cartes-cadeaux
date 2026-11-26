<?php
// Déverrouillage après une période d'inactivité.
define('SANS_VERROU', true);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/webauthn.php';

start_session();
$user = current_user();
if ($user === null) {
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['verrouille'])) {
    header('Location: index.php');
    exit;
}

// Défi WebAuthn pour cet utilisateur
if (($_GET['action'] ?? '') === 'challenge') {
    header('Content-Type: application/json');
    try {
        $challenge = wb_challenge();
        $_SESSION['verrou_challenge'] = $challenge;
        $st = db()->prepare('SELECT credential_id FROM webauthn_keys WHERE user_id = :u');
        $st->execute([':u' => (int)$user['id']]);
        $creds = [];
        foreach ($st->fetchAll() as $r) {
            $bin = base64_decode((string)$r['credential_id'], true);
            if ($bin !== false) {
                $creds[] = wb_b64url_encode($bin);
            }
        }
        echo json_encode([
            'challenge' => wb_b64url_encode($challenge),
            'rpId' => wb_rp_id(),
            'credentials' => $creds,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['error' => 'Déverrouillage par empreinte indisponible.']);
    }
    exit;
}

function deverrouiller(): void {
    $_SESSION['verrouille'] = false;
    $_SESSION['derniere_activite'] = time();
    unset($_SESSION['verrou_challenge']);
    session_regenerate_id(true);
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'passkey') {
        $challenge = $_SESSION['verrou_challenge'] ?? '';
        unset($_SESSION['verrou_challenge']);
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
        if ($res['ok'] && (int)($res['user_id'] ?? 0) === (int)$user['id']) {
            deverrouiller();
            echo json_encode(['ok' => true]);
            exit;
        }
        if (!empty($_POST['ajax'])) {
            echo json_encode(['ok' => false, 'error' => $res['error'] ?? 'Empreinte refusée.']);
            exit;
        }
        $erreur = $res['error'] ?? 'Empreinte refusée.';
    } elseif ($action === 'motdepasse') {
        $mdp = (string)($_POST['mdp'] ?? '');
        if (password_verify($mdp, (string)$user['password_hash'])) {
            deverrouiller();
            header('Location: index.php');
            exit;
        }
        $erreur = 'Mot de passe incorrect.';
    }
}

$st = db()->prepare('SELECT COUNT(*) FROM webauthn_keys WHERE user_id = :u');
$st->execute([':u' => (int)$user['id']]);
$aEmpreinte = (int)$st->fetchColumn() > 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Déverrouillage - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192-v2.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card">
  <h1>Session verrouillée</h1>
  <p class="sub">Par sécurité après une période d'inactivité.</p>

  <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

  <?php if ($aEmpreinte): ?>
  <button class="btn primary" type="button" id="pk-btn" style="width:100%;padding:16px;font-size:1.05rem;">Déverrouiller avec mon empreinte</button>
  <p class="status" id="pk-status" style="display:none;"></p>
  <p class="muted" style="margin:18px 0 10px;">ou avec votre mot de passe</p>
  <?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="motdepasse">
    <label>Mot de passe
      <input type="password" name="mdp" required autocomplete="current-password" autofocus>
    </label>
    <button class="btn" type="submit">Déverrouiller</button>
  </form>

  <p class="muted" style="margin-top:16px;"><a href="deconnexion.php">Se déconnecter</a></p>
</main>

<?php if ($aEmpreinte): ?>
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
const bouton = document.getElementById('pk-btn');
const statut = document.getElementById('pk-status');
function dire(texte, genre) {
  statut.style.display = '';
  statut.textContent = texte;
  statut.className = 'status ' + (genre || 'wait');
}
bouton.addEventListener('click', async function () {
  bouton.disabled = true;
  dire('Demande d\'autorisation…');
  try {
    if (!window.PublicKeyCredential) {
      dire('Ce navigateur ne gère pas l\'empreinte. Utilisez le mot de passe.', 'err');
      bouton.disabled = false;
      return;
    }
    const r = await fetch('verrou.php?action=challenge');
    const data = await r.json();
    if (data.error) {
      dire(data.error, 'err');
      bouton.disabled = false;
      return;
    }
    dire('Confirmez avec votre empreinte (ou Face ID)…');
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
    const resp = await fetch('verrou.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    });
    const out = await resp.json();
    if (out.ok) {
      dire('Déverrouillé.', 'ok');
      location.href = 'index.php';
      return;
    }
    dire(out.error || 'Empreinte refusée.', 'err');
    bouton.disabled = false;
  } catch (err) {
    dire('Déverrouillage impossible. Utilisez le mot de passe.', 'err');
    bouton.disabled = false;
  }
});
</script>
<?php endif; ?>
</body>
</html>
