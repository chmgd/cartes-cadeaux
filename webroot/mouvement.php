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

$mid = (int)($_GET['mouvement'] ?? 0);
$mouvement = null;
$carte = null;
$enseigne = null;

if ($mid > 0) {
    $st = db()->prepare('SELECT * FROM mouvements WHERE id = :i');
    $st->execute([':i' => $mid]);
    $mouvement = $st->fetch();
    if ($mouvement) {
        $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
        $st->execute([':i' => $mouvement['carte_id']]);
        $carte = $st->fetch();
        if ($carte) {
            $st = db()->prepare('SELECT * FROM enseignes WHERE id = :i');
            $st->execute([':i' => $carte['enseigne_id']]);
            $enseigne = $st->fetch();
        }
    }
}

if (!$mouvement || !$carte || !$enseigne) {
    header('Location: index.php');
    exit;
}

// Garde : une carte personnelle n'est accessible qu'à son propriétaire
if (!carte_visible($carte, (int)$user['id'])) {
    header('Location: index.php');
    exit;
}

$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Suppression du mouvement (avec confirmation) → recalcul des soldes
    if (($_POST['action'] ?? '') === 'delete') {
        $conf = trim((string)($_POST['confirmer'] ?? ''));
        if (strtoupper($conf) === 'OUI') {
            $detailsMvt = $mouvement['type'] . ' · ' . euros((float)$mouvement['montant'])
                . ' · ' . date('d/m/Y', strtotime($mouvement['created_at']));
            $st = db()->prepare('DELETE FROM mouvements WHERE id = :i');
            $st->execute([':i' => $mid]);
            recalculer_soldes_carte((int)$carte['id']);
            journaliser((int)$user['id'], 'mouvement_supprime', 'mouvement', $mid, $detailsMvt);
            header('Location: historique.php?carte=' . $carte['id'] . '&del=ok');
            exit;
        }
        $erreur = 'Suppression annulée : il fallait taper OUI.';
    }

    $type = ($_POST['type'] ?? '');
    if (!in_array($type, ['debit', 'recharge', 'creation'], true)) {
        $type = 'debit';
    }
    $montant = (float)str_replace(',', '.', trim((string)($_POST['montant'] ?? '')));
    $dateBrut = trim((string)($_POST['date_mouvement'] ?? ''));
    $note = trim((string)($_POST['note'] ?? ''));

    if ($montant <= 0.0) {
        $erreur = 'Le montant doit être supérieur à zéro.';
    } elseif ($dateBrut === '') {
        $erreur = 'La date est requise.';
    } else {
        // Format datetime-local "YYYY-MM-DDTHH:MM" → "YYYY-MM-DD HH:MM:00"
        $dateSql = str_replace('T', ' ', $dateBrut) . ':00';

        $st = db()->prepare(
            'UPDATE mouvements SET type = :t, montant = :m, created_at = :d, note = :n WHERE id = :i'
        );
        $st->execute([
            ':t' => $type,
            ':m' => $montant,
            ':d' => $dateSql,
            ':n' => $note !== '' ? $note : null,
            ':i' => $mid,
        ]);

        recalculer_soldes_carte((int)$carte['id']);
        journaliser((int)$user['id'], 'mouvement_modifie', 'mouvement', $mid,
            $type . ' · ' . euros($montant) . ' · ' . date('d/m/Y', strtotime($dateSql)));
        $succes = 'Mouvement modifié, soldes recalculés.';
    }
}

// Rafraîchir le mouvement après édition
if ($succes !== '') {
    $st = db()->prepare('SELECT * FROM mouvements WHERE id = :i');
    $st->execute([':i' => $mid]);
    $mouvement = $st->fetch();
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $carte['id']]);
    $carte = $st->fetch();
}

$types = ['creation' => 'Création (montant de départ)', 'recharge' => 'Recharge / ajout', 'debit' => 'Débit (paiement)'];
$dateLocale = date('Y-m-d\TH:i', strtotime($mouvement['created_at']));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Modifier un mouvement - Cartes Cadeaux</title>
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
  <p class="section-head"><a class="back-link" href="historique.php?carte=<?= $carte['id'] ?>">← Historique — <?= num_short($carte['num_carte']) ?></a></p>

  <h1>Modifier le mouvement</h1>
  <p class="sub">
    <?= htmlspecialchars($enseigne['nom']) ?> — carte <?= num_short($carte['num_carte']) ?>
    · Solde actuel : <strong><?= euros((float)$carte['solde']) ?></strong>
  </p>

  <?php if ($succes): ?>
    <p class="ok"><?= $succes ?></p>
    <p><a class="btn" href="historique.php?carte=<?= $carte['id'] ?>">Retour à l'historique</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label>Type
        <select name="type">
          <?php foreach ($types as $val => $label): ?>
          <option value="<?= $val ?>" <?= $mouvement['type'] === $val ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Montant (€)
        <input type="text" name="montant" required inputmode="decimal" value="<?= number_format((float)$mouvement['montant'], 2, ',', '') ?>">
      </label>

      <label>Date et heure
        <input type="datetime-local" name="date_mouvement" required value="<?= $dateLocale ?>">
      </label>

      <label>Note (optionnel)
        <input type="text" name="note" value="<?= htmlspecialchars((string)$mouvement['note']) ?>" placeholder="Ex: correction, achat en ligne…">
      </label>

      <button class="btn primary" type="submit">Enregistrer les modifications</button>
    </form>

    <hr style="border:none;border-top:1px solid var(--border);margin:20px 0;">

    <details style="margin-bottom:14px;">
      <summary class="btn danger-btn" style="cursor:pointer;">🗑 Supprimer ce mouvement</summary>
      <form method="post" style="margin-top:10px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <p class="muted" style="text-align:left;">Suppression <strong>définitive</strong> de ce mouvement. Le solde de la carte sera recalculé. Tapez <strong>OUI</strong> pour confirmer :</p>
        <input type="text" name="confirmer" required placeholder="OUI">
        <button class="btn danger-btn" type="submit">Supprimer définitivement</button>
      </form>
    </details>

    <p class="muted" style="margin-top:14px;"><a href="historique.php?carte=<?= $carte['id'] ?>">← Annuler</a></p>
  <?php endif; ?>
</main>
</body>
</html>