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

$enseignes = db()->query('SELECT id, nom FROM enseignes ORDER BY nom ASC')->fetchAll();
$membres = db()->query('SELECT id, prenom FROM users WHERE active = 1 ORDER BY prenom ASC')->fetchAll();

$preselect = (int)($_GET['enseigne'] ?? 0);
$renouveler = (int)($_GET['renouveler'] ?? 0);
$ancienne = null;
if ($renouveler > 0) {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $renouveler]);
    $candidate = $st->fetch();
    if ($candidate && carte_visible($candidate, (int)$user['id'])) {
        $ancienne = $candidate;
        $preselect = (int)$candidate['enseigne_id'];
    }
}

$erreur = '';
$succes = '';
$saisie = [
    'enseigne_id' => $preselect,
    'num_carte' => '',
    'code_pin' => '',
    'valeur_faciale' => $ancienne ? (string)$ancienne['valeur_faciale'] : '',
    'prix_achat' => $ancienne ? (string)$ancienne['prix_achat'] : '',
    'solde_initial' => '',
    'date_achat' => date('Y-m-d'),
    'fin_validite' => '',
    'type' => $ancienne ? (string)$ancienne['type'] : 'commun',
    'owner_id' => $ancienne && $ancienne['owner_user_id'] ? (string)$ancienne['owner_user_id'] : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $saisie['enseigne_id']  = (int)($_POST['enseigne_id'] ?? 0);
    $saisie['num_carte']     = trim((string)($_POST['num_carte'] ?? ''));
    $saisie['code_pin']      = trim((string)($_POST['code_pin'] ?? ''));
    $saisie['valeur_faciale'] = trim((string)($_POST['valeur_faciale'] ?? ''));
    $saisie['prix_achat']     = trim((string)($_POST['prix_achat'] ?? ''));
    $saisie['solde_initial']  = trim((string)($_POST['solde_initial'] ?? ''));
    $saisie['date_achat']     = trim((string)($_POST['date_achat'] ?? ''));
    $saisie['fin_validite']    = trim((string)($_POST['fin_validite'] ?? ''));
    $saisie['type']            = (($_POST['type'] ?? '') === 'personnel') ? 'personnel' : 'commun';
    $saisie['owner_id']        = (int)($_POST['owner_id'] ?? 0);

    $numCarte = $saisie['num_carte'];
    $valeurFaciale = (float)str_replace(',', '.', $saisie['valeur_faciale']);
    $prixAchat    = (float)str_replace(',', '.', $saisie['prix_achat']);
    $soldeInitial = ($saisie['solde_initial'] !== '')
        ? (float)str_replace(',', '.', $saisie['solde_initial'])
        : $valeurFaciale;
    $dateAchat    = $saisie['date_achat'];
    $finValidite  = $saisie['fin_validite'];
    $type         = $saisie['type'];
    $ownerId      = $saisie['owner_id'];

    if ($saisie['enseigne_id'] <= 0 || $numCarte === '') {
        $erreur = 'Merci de choisir une enseigne et de saisir le numéro de la carte.';
    } elseif ($valeurFaciale <= 0.0) {
        $erreur = 'La valeur faciale doit être supérieure à zéro.';
    } elseif ($prixAchat <= 0.0) {
        $erreur = 'Le prix d\'achat doit être supérieur à zéro.';
    } elseif ($prixAchat > $valeurFaciale) {
        $erreur = 'Le prix d\'achat ne peut pas dépasser la valeur faciale.';
    } elseif ($soldeInitial < 0.0 || $soldeInitial > $valeurFaciale) {
        $erreur = 'Le solde de départ doit être entre 0 et la valeur faciale.';
    } elseif ($type === 'personnel' && $ownerId <= 0) {
        $erreur = 'Choisissez à qui appartient cette carte personnelle.';
    } else {
        try {
            $st = db()->prepare(
                'INSERT INTO cartes
                 (enseigne_id, num_carte, code_pin, valeur_faciale, prix_achat, solde,
                  date_achat, fin_validite, type, owner_user_id, archive)
                 VALUES
                 (:e, :n, :pin, :v, :p, :s, :a, :f, :t, :o, 0)'
            );
            $st->execute([
                ':e' => $saisie['enseigne_id'],
                ':n' => $numCarte,
                ':pin' => $saisie['code_pin'] !== '' ? $saisie['code_pin'] : null,
                ':v' => $valeurFaciale,
                ':p' => $prixAchat,
                ':s' => $soldeInitial,
                ':a' => $dateAchat !== '' ? $dateAchat : null,
                ':f' => $finValidite !== '' ? $finValidite : null,
                ':t' => $type,
                ':o' => ($type === 'personnel') ? $ownerId : null,
            ]);
            $carteId = (int)db()->lastInsertId();

            $st = db()->prepare(
                'INSERT INTO mouvements
                 (carte_id, user_id, type, montant, solde_apres)
                 VALUES (:c,:u,:t,:m,:s)'
            );
            $st->execute([
                ':c' => $carteId,
                ':u' => $user['id'],
                ':t' => 'creation',
                ':m' => $soldeInitial,
                ':s' => $soldeInitial,
            ]);

            journaliser((int)$user['id'], 'carte_ajout', 'carte', $carteId, num_short($numCarte) . ' · ' . euros($valeurFaciale));
            $succes = 'Carte ajoutée. Vous pouvez maintenant la présenter en caisse.';
        } catch (PDOException $e) {
            $erreur = 'Erreur lors de l\'enregistrement de la carte.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Ajouter une carte - Cartes Cadeaux</title>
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
  <h1>Ajouter une carte</h1>
  <?php if ($ancienne): ?>
  <p class="sub">Renouvellement de la carte <?= num_short((string)$ancienne['num_carte']) ?> : mêmes réglages, nouveau numéro.</p>
  <?php else: ?>
  <p class="sub">Le code-barres sera généré automatiquement à partir du numéro.</p>
  <?php endif; ?>

  <?php if ($succes): ?>
    <p class="ok"><?= $succes ?></p>
    <p><a class="btn" href="index.php">Retour à l'accueil</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label>Enseigne
        <select name="enseigne_id" required>
          <option value="">Choisir…</option>
          <?php foreach ($enseignes as $e): ?>
          <option value="<?= $e['id'] ?>" <?= $saisie['enseigne_id'] === (int)$e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['nom']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Numéro de la carte
        <input type="text" name="num_carte" required value="<?= htmlspecialchars($saisie['num_carte']) ?>" placeholder="Ex: 2345678901234">
      </label>
      <button type="button" class="btn-small" data-scan data-cible="num_carte" style="margin-bottom:10px;">📷 Scanner le code-barres</button>

      <label>Code PIN (optionnel)
        <input type="text" name="code_pin" inputmode="numeric" maxlength="20" value="<?= htmlspecialchars($saisie['code_pin']) ?>" placeholder="Affiché seulement en mode caisse">
      </label>

      <div style="display:flex;gap:10px;">
        <label style="flex:1;">Valeur faciale (€)
          <input type="text" name="valeur_faciale" required inputmode="decimal" value="<?= htmlspecialchars($saisie['valeur_faciale']) ?>" placeholder="100,00">
        </label>
        <label style="flex:1;">Prix d'achat réel (€)
          <input type="text" name="prix_achat" required inputmode="decimal" value="<?= htmlspecialchars($saisie['prix_achat']) ?>" placeholder="90,00">
        </label>
      </div>

      <label>Solde de départ (€, optionnel)
        <input type="text" name="solde_initial" inputmode="decimal" value="<?= htmlspecialchars($saisie['solde_initial']) ?>" placeholder="Laissez vide = valeur faciale">
      </label>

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
          <option value="<?= $m['id'] ?>" <?= (string)$saisie['owner_id'] === (string)$m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['prenom']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <button class="btn primary" type="submit" style="padding:16px;font-size:1.1rem;">Enregistrer la carte</button>
    </form>

    <p class="muted" style="margin-top:14px;"><a href="index.php">← Annuler</a></p>
  <?php endif; ?>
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
<script src="assets/scan.js" defer></script>
</body>
</html>