<?php
// Empreintes (WebAuthn) : enregistrement sur un téléphone, pour ouvrir l'appli sans mot de passe.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/webauthn.php';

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

setcookie('bio_nudge', '1', [
    'expires' => time() + 60 * 60 * 24 * 365,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

$bienvenue = ($_GET['bienvenue'] ?? '') === '1';

// ------------------------------------------------------------------
// Endpoint JSON : défi + empreintes déjà enregistrées pour ce compte
// ------------------------------------------------------------------
if (($_GET['action'] ?? '') === 'challenge') {
    $purpose = (($_GET['purpose'] ?? '') === 'create') ? 'create' : 'get';
    $challenge = wb_challenge();
    $_SESSION['wa_challenge'] = $challenge;
    $_SESSION['wa_purpose'] = $purpose;

    $creds = [];
    if ($purpose === 'get') {
        $st = db()->prepare('SELECT credential_id FROM webauthn_keys WHERE user_id = :u');
        $st->execute([':u' => $uid]);
        foreach ($st->fetchAll() as $r) {
            $bin = base64_decode($r['credential_id'], true);
            if ($bin !== false) {
                $creds[] = wb_b64url_encode($bin);
            }
        }
    }

    header('Content-Type: application/json');
    echo json_encode([
        'challenge' => wb_b64url_encode($challenge),
        'rpId' => wb_rp_id(),
        'credentials' => $creds,
    ]);
    exit;
}

$message = '';
$messageType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // --- Enregistrement d'une empreinte ---
    if ($action === 'register') {
        try {
            $challenge = $_SESSION['wa_challenge'] ?? '';
            if (($_SESSION['wa_purpose'] ?? '') !== 'create' || $challenge === '') {
                throw new Exception('Session expirée. Rechargez la page.');
            }

            $clientDataJSON = wb_b64url_decode((string)($_POST['clientDataJSON'] ?? ''));
            $attObj = wb_b64url_decode((string)($_POST['attestationObject'] ?? ''));
            if ($clientDataJSON === '' || $attObj === '') {
                throw new Exception('Réponse biométrique invalide.');
            }

            $cd = json_decode($clientDataJSON, true);
            if (!is_array($cd) || ($cd['type'] ?? '') !== 'webauthn.create') {
                throw new Exception('Réponse invalide (type).');
            }
            if (!hash_equals(wb_b64url_encode($challenge), $cd['challenge'] ?? '')) {
                throw new Exception('Défi invalide.');
            }
            if (($cd['origin'] ?? '') !== wb_origin()) {
                throw new Exception('Origine invalide.');
            }

            [$credId, $cose, $signCount, $rpIdHash, $flags] = wb_parse_attestation($attObj);
            if (!hash_equals(wb_sha256(wb_rp_id()), $rpIdHash)) {
                throw new Exception('Site invalide.');
            }
            if (!($flags & 0x01)) {
                throw new Exception('Présence utilisateur non confirmée.');
            }
            if (!($flags & 0x04)) {
                throw new Exception('Vérification biométrique non confirmée.');
            }

            $label = trim((string)($_POST['label'] ?? ''));
            $label = $label !== '' ? $label : 'Téléphone';

            $export = wb_cose_export($cose);
            if ($export === '') {
                throw new Exception('Clé publique illisible. Réessayez.');
            }

            $st = db()->prepare(
                'INSERT INTO webauthn_keys (user_id, credential_id, public_key, sign_count, label)
                 VALUES (:u, :c, :p, :s, :l)
                 ON DUPLICATE KEY UPDATE public_key = :p, sign_count = :s, label = :l'
            );
            $st->execute([
                ':u' => $uid,
                ':c' => base64_encode($credId),
                ':p' => $export,
                ':s' => $signCount,
                ':l' => $label,
            ]);

            unset($_SESSION['wa_challenge'], $_SESSION['wa_purpose']);
            $message = 'Empreinte enregistrée avec succès.';
        } catch (Exception $e) {
            unset($_SESSION['wa_challenge'], $_SESSION['wa_purpose']);
            $message = $e->getMessage();
            $messageType = 'err';
        }
    }

    // --- Vérification (déverrouillage) ---
    elseif ($action === 'verify') {
        $challenge = $_SESSION['wa_challenge'] ?? '';
        $purpose = $_SESSION['wa_purpose'] ?? '';
        if ($purpose !== 'get' || $challenge === '') {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Session expirée. Réessayez.']);
            exit;
        }
        $res = wb_verify_assertion(
            $uid,
            (string)($_POST['id'] ?? ''),
            wb_b64url_decode((string)($_POST['clientDataJSON'] ?? '')),
            wb_b64url_decode((string)($_POST['authenticatorData'] ?? '')),
            wb_b64url_decode((string)($_POST['signature'] ?? '')),
            $challenge
        );
        unset($_SESSION['wa_challenge'], $_SESSION['wa_purpose']);
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }

    // --- Supprimer une empreinte ---
    elseif ($action === 'remove' && isset($_POST['key_id'])) {
        $kid = (int)$_POST['key_id'];
        $st = db()->prepare('DELETE FROM webauthn_keys WHERE id = :k AND user_id = :u');
        $st->execute([':k' => $kid, ':u' => $uid]);
        $message = 'Empreinte supprimée.';
    }
}

$st = db()->prepare('SELECT id, label, created_at, last_used FROM webauthn_keys WHERE user_id = :u ORDER BY created_at ASC');
$st->execute([':u' => $uid]);
$clefs = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Empreinte - Cartes Cadeaux</title>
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
  <h1>Empreinte &amp; Face ID</h1>
  <p class="sub">Votre empreinte remplace le mot de passe : elle ouvre l'appli, sans saisie.</p>

  <?php if ($bienvenue): ?>
    <div style="margin-bottom:14px;padding:12px 14px;border:1px solid var(--border);border-radius:10px;background:rgba(255,255,255,.03);color:var(--muted);font-size:.88rem;line-height:1.5;">
      <strong style="color:var(--fg);">Bienvenue.</strong> Enregistrez l'empreinte de ce téléphone une seule fois : vous n'aurez plus jamais à saisir de mot de passe.
    </div>
  <?php endif; ?>

  <?php if ($message !== ''): ?><p class="<?= $messageType === 'ok' ? 'ok' : 'err' ?>"><?= htmlspecialchars($message) ?></p><?php endif; ?>

  <h2 style="font-size:1.1rem;">Empreintes enregistrées</h2>
  <?php if (empty($clefs)): ?>
    <p class="muted">Aucune empreinte sur ce téléphone. Enregistrez-en une pour vous connecter sans mot de passe.</p>
  <?php else: ?>
    <ul style="list-style:none;padding:0;">
      <?php foreach ($clefs as $k): ?>
      <li class="carte-item" style="padding:12px 14px;">
        <div class="ligne1">
          <span>📱 <?= htmlspecialchars($k['label']) ?></span>
          <form method="post" style="margin:0;" onsubmit="return confirm('Supprimer cette empreinte ?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="key_id" value="<?= $k['id'] ?>">
            <button class="btn-small danger-btn" type="submit">Supprimer</button>
          </form>
        </div>
        <div class="carte-meta">
          Enregistrée le <?= date('d/m/Y', strtotime($k['created_at'])) ?>
          <?php if (!empty($k['last_used'])): ?> · dernière utilisation <?= date('d/m/Y H:i', strtotime($k['last_used'])) ?><?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <div class="carte-item" style="padding:14px;margin-top:10px;">
    <label>Nom de l'appareil (optionnel)
      <input type="text" id="bio-label" placeholder="Ex: Téléphone de Marie-Claire" style="margin-bottom:10px;">
    </label>
    <button class="btn primary" id="bio-register" style="width:100%;padding:14px;">📱 Enregistrer l'empreinte de ce téléphone</button>
    <p class="muted" id="bio-status" style="display:none;"></p>
  </div>

  <p class="muted" style="margin-top:14px;"><a href="index.php">← Retour</a></p>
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

document.getElementById('bio-register').addEventListener('click', async () => {
  const btn = document.getElementById('bio-register');
  const status = document.getElementById('bio-status');
  btn.disabled = true;
  status.style.display = '';
  status.textContent = 'Demande d\'enregistrement…';

  try {
    if (!window.PublicKeyCredential) {
      status.textContent = 'Votre navigateur ne supporte pas l\'empreinte (WebAuthn).';
      btn.disabled = false;
      return;
    }
    const r = await fetch('biometrie.php?action=challenge&purpose=create');
    const data = await r.json();

    const label = document.getElementById('bio-label').value.trim() || 'Téléphone';
    const userId = new TextEncoder().encode('<?= $uid ?>');
    const userName = '<?= htmlspecialchars($user['email'], ENT_QUOTES) ?>';
    const displayName = '<?= htmlspecialchars($user['prenom'], ENT_QUOTES) ?>';

    status.textContent = 'Confirmez avec votre empreinte (ou Face ID)…';

    const cred = await navigator.credentials.create({
      publicKey: {
        rp: { name: 'Cartes Cadeaux', id: data.rpId },
        user: { id: userId, name: userName, displayName: displayName },
        challenge: b64urlToBuf(data.challenge),
        pubKeyCredParams: [
          { alg: -7, type: 'public-key' },
          { alg: -257, type: 'public-key' }
        ],
        authenticatorSelection: {
          authenticatorAttachment: 'platform',
          userVerification: 'required',
          residentKey: 'preferred'
        },
        timeout: 60000
      }
    });

    const body = new URLSearchParams();
    body.set('action', 'register');
    body.set('csrf_token', CSRF_TOKEN);
    body.set('label', label);
    body.set('clientDataJSON', bufToB64url(cred.response.clientDataJSON));
    body.set('attestationObject', bufToB64url(cred.response.attestationObject));

    const resp = await fetch('biometrie.php', { method: 'POST', body });
    const text = await resp.text();
    if (text.indexOf('Empreinte enregistrée') !== -1) {
      location.reload();
    } else {
      status.textContent = text.replace(/<[^>]*>/g, '').trim() || 'Échec de l\'enregistrement.';
      btn.disabled = false;
    }
  } catch (err) {
    status.textContent = 'Enregistrement annulé ou refusé (' + err.message + ').';
    btn.disabled = false;
  }
});
</script>
</body>
</html>
