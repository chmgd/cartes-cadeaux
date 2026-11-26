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

$cid = (int)($_GET['carte'] ?? 0);
$carte = null;
$enseigne = null;

if ($cid > 0) {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $cid]);
    $carte = $st->fetch();
    if ($carte) {
        $st = db()->prepare('SELECT * FROM enseignes WHERE id = :i');
        $st->execute([':i' => $carte['enseigne_id']]);
        $enseigne = $st->fetch();
    }
}

if (!$carte || !$enseigne) {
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
$soldeAvant = (float)$carte['solde'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nouveauSolde = (float)str_replace(',', '.', trim((string)($_POST['solde'] ?? '')));
    $note = trim((string)($_POST['note'] ?? ''));
    $note = $note !== '' ? $note : 'Ajustement manuel';

    if ($nouveauSolde < 0) {
        $erreur = 'Le solde ne peut pas être négatif.';
    } else {
        $delta = $nouveauSolde - $soldeAvant;
        if (abs($delta) < 0.001) {
            $succes = 'Le solde est déjà à ' . euros($nouveauSolde) . '. Aucune modification.';
        } else {
            $type = $delta > 0 ? 'recharge' : 'debit';
            $montant = abs($delta);
            $st = db()->prepare(
                'INSERT INTO mouvements (carte_id, user_id, type, montant, solde_apres, note)
                 VALUES (:c,:u,:t,:m,:s,:n)'
            );
            $st->execute([
                ':c' => $cid,
                ':u' => $user['id'],
                ':t' => $type,
                ':m' => $montant,
                ':s' => $nouveauSolde,
                ':n' => $note,
            ]);

            recalculer_soldes_carte($cid);
            journaliser((int)$user['id'], 'solde_ajuste', 'carte', $cid, euros($soldeAvant) . ' → ' . euros($nouveauSolde) . ' · ' . $note);
            $succes = 'Solde ajusté à ' . euros($nouveauSolde) . ' (' . $note . ').';
        }
    }
}

// Rafraîchir le solde après ajustement
if ($succes !== '') {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $cid]);
    $carte = $st->fetch();
    $soldeAvant = (float)$carte['solde'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Ajuster le solde - Cartes Cadeaux</title>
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
  <p class="section-head"><a class="back-link" href="historique.php?carte=<?= $cid ?>">← Historique — <?= num_short($carte['num_carte']) ?></a></p>

  <h1>Ajuster le solde</h1>
  <p class="sub">
    <?= htmlspecialchars($enseigne['nom']) ?> — carte <?= num_short($carte['num_carte']) ?><br>
    Solde actuel : <strong><?= euros($soldeAvant) ?></strong>
  </p>

  <?php if ($succes): ?>
    <p class="ok"><?= $succes ?></p>
    <p><a class="btn" href="historique.php?carte=<?= $cid ?>">Retour à l'historique</a></p>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label>Nouveau solde de la carte (€)
        <input type="text" name="solde" required inputmode="decimal" value="<?= number_format($soldeAvant, 2, ',', '') ?>" placeholder="Ex: 15,00">
      </label>

      <label>Motif (optionnel)
        <input type="text" name="note" placeholder="Ex: solde corrigé, carte rechargée…">
      </label>

      <p class="muted" style="text-align:left;">Utile pour corriger une erreur de saisie, ou pour démarrer une carte avec un montant exact. Un mouvement d'ajustement sera ajouté à l'historique.</p>

      <button class="btn primary" type="submit">Enregistrer le nouveau solde</button>
    </form>

    <p class="muted" style="margin-top:14px;"><a href="historique.php?carte=<?= $cid ?>">← Annuler</a></p>
  <?php endif; ?>
</main>
</body>
</html>