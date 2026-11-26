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
$estAdmin = ($user['role'] ?? '') === 'admin';
$cid = (int)($_GET['carte'] ?? 0);

$st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
$st->execute([':i' => $cid]);
$carte = $st->fetch();

if (!$carte || !carte_visible($carte, $uid)) {
    header('Location: index.php');
    exit;
}

$enseignes = db()->query('SELECT id, nom FROM enseignes ORDER BY nom ASC')->fetchAll();
$membres = db()->query('SELECT id, prenom FROM users WHERE active = 1 ORDER BY prenom ASC')->fetchAll();

$erreur = '';
$saisie = [
    'enseigne_id' => (int)$carte['enseigne_id'],
    'num_carte' => (string)$carte['num_carte'],
    'code_pin' => (string)($carte['code_pin'] ?? ''),
    'valeur_faciale' => (string)$carte['valeur_faciale'],
    'prix_achat' => (string)$carte['prix_achat'],
    'date_achat' => (string)($carte['date_achat'] ?? ''),
    'fin_validite' => (string)($carte['fin_validite'] ?? ''),
    'type' => (string)$carte['type'],
    'owner_id' => (string)($carte['owner_user_id'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? 'modifier');

    if ($action === 'supprimer') {
        if (!$estAdmin) {
            http_response_code(403);
            exit('Seul un administrateur peut supprimer une carte.');
        }
        $confirmation = preg_replace('/\s+/', '', (string)($_POST['confirmation'] ?? ''));
        if ($confirmation === '' || $confirmation !== num_last4((string)$carte['num_carte'])) {
            $erreur = 'Confirmation incorrecte : saisissez les 4 derniers chiffres du numéro.';
        } else {
            try {
                sauvegarder_carte_supprimee($cid);
                $st = db()->prepare('DELETE FROM cartes WHERE id = :i');
                $st->execute([':i' => $cid]);
                journaliser($uid, 'carte_supprimee', 'carte', $cid, num_short((string)$carte['num_carte']) . ' · ' . euros((float)$carte['solde']));
                header('Location: enseigne.php?id=' . (int)$carte['enseigne_id'] . '&supprimee=1');
                exit;
            } catch (PDOException $e) {
                $erreur = 'Erreur lors de la suppression de la carte.';
            }
        }
    } else {
        $saisie['enseigne_id']    = (int)($_POST['enseigne_id'] ?? 0);
        $saisie['num_carte']      = trim((string)($_POST['num_carte'] ?? ''));
        $saisie['code_pin']       = trim((string)($_POST['code_pin'] ?? ''));
        $saisie['valeur_faciale'] = trim((string)($_POST['valeur_faciale'] ?? ''));
        $saisie['prix_achat']     = trim((string)($_POST['prix_achat'] ?? ''));
        $saisie['date_achat']     = trim((string)($_POST['date_achat'] ?? ''));
        $saisie['fin_validite']   = trim((string)($_POST['fin_validite'] ?? ''));
        $saisie['type']           = (($_POST['type'] ?? '') === 'personnel') ? 'personnel' : 'commun';
        $saisie['owner_id']       = (int)($_POST['owner_id'] ?? 0);

        $valeurFaciale = (float)str_replace(',', '.', $saisie['valeur_faciale']);
        $prixAchat = (float)str_replace(',', '.', $saisie['prix_achat']);
        $ownerId = $saisie['type'] === 'personnel' ? (int)$saisie['owner_id'] : 0;

        if ($saisie['enseigne_id'] <= 0 || $saisie['num_carte'] === '') {
            $erreur = 'Merci de choisir une enseigne et de saisir le numéro de la carte.';
        } elseif ($valeurFaciale <= 0.0) {
            $erreur = 'La valeur faciale doit être supérieure à zéro.';
        } elseif ($prixAchat <= 0.0) {
            $erreur = 'Le prix d\'achat doit être supérieur à zéro.';
        } elseif ($prixAchat > $valeurFaciale) {
            $erreur = 'Le prix d\'achat ne peut pas dépasser la valeur faciale.';
        } elseif ($saisie['type'] === 'personnel' && $ownerId <= 0) {
            $erreur = 'Choisissez à qui appartient cette carte personnelle.';
        } else {
            try {
                $st = db()->prepare(
                    'UPDATE cartes SET
                       enseigne_id = :e, num_carte = :n, code_pin = :pin, valeur_faciale = :v, prix_achat = :p,
                       date_achat = :a, fin_validite = :f, type = :t, owner_user_id = :o,
                       alerte_validite_envoyee = NULL
                     WHERE id = :i'
                );
                $st->execute([
                    ':e' => $saisie['enseigne_id'],
                    ':n' => $saisie['num_carte'],
                    ':pin' => $saisie['code_pin'] !== '' ? $saisie['code_pin'] : null,
                    ':v' => $valeurFaciale,
                    ':p' => $prixAchat,
                    ':a' => $saisie['date_achat'] !== '' ? $saisie['date_achat'] : null,
                    ':f' => $saisie['fin_validite'] !== '' ? $saisie['fin_validite'] : null,
                    ':t' => $saisie['type'],
                    ':o' => $ownerId > 0 ? $ownerId : null,
                    ':i' => $cid,
                ]);
                journaliser($uid, 'carte_modifiee', 'carte', $cid, num_short((string)$saisie['num_carte']) . ' · ' . euros($valeurFaciale));
                header('Location: enseigne.php?id=' . $saisie['enseigne_id'] . '&modifiee=1');
                exit;
            } catch (PDOException $e) {
                $erreur = 'Erreur lors de l\'enregistrement de la carte.';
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
<title>Modifier une carte - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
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
  <p class="section-head"><a class="back-link" href="enseigne.php?id=<?= (int)$carte['enseigne_id'] ?>">← Retour</a></p>

  <h1>Modifier la carte</h1>
  <p class="sub">Solde actuel : <?= euros((float)$carte['solde']) ?>. Pour corriger le solde, utilisez l'historique et l'ajustement.</p>

  <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="modifier">

    <label>Enseigne
      <select name="enseigne_id" required>
        <option value="">Choisir…</option>
        <?php foreach ($enseignes as $e): ?>
        <option value="<?= (int)$e['id'] ?>" <?= $saisie['enseigne_id'] === (int)$e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Numéro de la carte
      <input type="text" name="num_carte" required value="<?= htmlspecialchars($saisie['num_carte']) ?>">
    </label>
    <button type="button" class="btn-small" data-scan data-cible="num_carte" style="margin-bottom:10px;">📷 Scanner le code-barres</button>

    <label>Code PIN (optionnel)
      <input type="text" name="code_pin" inputmode="numeric" maxlength="20" value="<?= htmlspecialchars($saisie['code_pin']) ?>" placeholder="Affiché seulement en mode caisse">
    </label>

    <div style="display:flex;gap:10px;">
      <label style="flex:1;">Valeur faciale (€)
        <input type="text" name="valeur_faciale" required inputmode="decimal" value="<?= htmlspecialchars($saisie['valeur_faciale']) ?>">
      </label>
      <label style="flex:1;">Prix d'achat réel (€)
        <input type="text" name="prix_achat" required inputmode="decimal" value="<?= htmlspecialchars($saisie['prix_achat']) ?>">
      </label>
    </div>

    <div style="display:flex;gap:10px;">
      <label style="flex:1;">Date d'achat
        <input type="date" name="date_achat" value="<?= htmlspecialchars($saisie['date_achat']) ?>">
      </label>
      <label style="flex:1;">Fin de validité
        <input type="date" name="fin_validite" value="<?= htmlspecialchars($saisie['fin_validite']) ?>">
      </label>
    </div>

    <label>Type de carte
      <select name="type" id="type-select">
        <option value="commun" <?= $saisie['type'] === 'commun' ? 'selected' : '' ?>>Commun (partagée par la famille)</option>
        <option value="personnel" <?= $saisie['type'] === 'personnel' ? 'selected' : '' ?>>Personnel</option>
      </select>
    </label>

    <label id="owner-wrap" <?= $saisie['type'] === 'personnel' ? '' : 'style="display:none;"' ?>>Carte personnelle pour
      <select name="owner_id" id="owner-select">
        <option value="">Choisir…</option>
        <?php foreach ($membres as $m): ?>
        <option value="<?= (int)$m['id'] ?>" <?= $saisie['owner_id'] === (string)$m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['prenom']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <button class="btn primary" type="submit" style="padding:16px;font-size:1.1rem;">Enregistrer les modifications</button>
  </form>

  <?php if ($estAdmin): ?>
  <form method="post" style="margin-top:28px;" onsubmit="return confirm('Supprimer définitivement cette carte et son historique ?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="supprimer">
    <label>Supprimer la carte. Saisissez les 4 derniers chiffres du numéro pour confirmer
      <input type="text" name="confirmation" inputmode="numeric" maxlength="4" required placeholder="1234">
    </label>
    <button class="btn" type="submit" style="border-color:var(--red);color:#fca5a5;">Supprimer cette carte</button>
    <p class="muted" style="margin-top:8px;">Une copie de la carte et de son historique est conservée en base avant la suppression.</p>
  </form>
  <?php endif; ?>

  <p class="muted" style="margin-top:14px;"><a href="enseigne.php?id=<?= (int)$carte['enseigne_id'] ?>">← Annuler</a></p>
</main>

<script>
  const typeSelect = document.getElementById('type-select');
  const ownerWrap = document.getElementById('owner-wrap');
  const ownerSelect = document.getElementById('owner-select');
  typeSelect.addEventListener('change', () => {
    const perso = typeSelect.value === 'personnel';
    ownerWrap.style.display = perso ? '' : 'none';
    ownerSelect.required = perso;
  });
</script>
<script src="assets/app.js" defer></script>
<script src="assets/scan.js" defer></script>
</body>
</html>
