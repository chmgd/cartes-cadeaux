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
$q = '';
$typeF = '';
$du = '';
$au = '';
$totauxFiltre = ['nb' => 0, 'depense' => 0.0];

if ($cid > 0) {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $cid]);
    $carte = $st->fetch();
    if ($carte) {
        $st = db()->prepare('SELECT * FROM enseignes WHERE id = :i');
        $st->execute([':i' => $carte['enseigne_id']]);
        $enseigne = $st->fetch();

        // Filtres de recherche
        $q = trim((string)($_GET['q'] ?? ''));
        $typeF = (string)($_GET['type'] ?? '');
        $du = trim((string)($_GET['du'] ?? ''));
        $au = trim((string)($_GET['au'] ?? ''));

        $conditions = ['m.carte_id = :c'];
        $parametres = [':c' => $cid];
        if ($q !== '') {
            $conditions[] = 'm.note LIKE :q';
            $parametres[':q'] = '%' . $q . '%';
        }
        if (in_array($typeF, ['debit', 'recharge', 'creation'], true)) {
            $conditions[] = 'm.type = :t';
            $parametres[':t'] = $typeF;
        }
        if ($du !== '') {
            $conditions[] = 'm.created_at >= :du';
            $parametres[':du'] = $du . ' 00:00:00';
        }
        if ($au !== '') {
            $conditions[] = 'm.created_at <= :au';
            $parametres[':au'] = $au . ' 23:59:59';
        }

        $st = db()->prepare(
            'SELECT m.*, u.prenom AS qui
             FROM mouvements m
             LEFT JOIN users u ON u.id = m.user_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY m.created_at DESC, m.id DESC'
        );
        $st->execute($parametres);
        $mouvements = $st->fetchAll();

        // Totaux sur la sélection filtrée
        $st = db()->prepare(
            'SELECT COUNT(*) AS nb, COALESCE(SUM(CASE WHEN m.type = \'debit\' THEN m.montant ELSE 0 END), 0) AS depense
             FROM mouvements m
             WHERE ' . implode(' AND ', $conditions)
        );
        $st->execute($parametres);
        $totauxFiltre = $st->fetch();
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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Historique - Cartes Cadeaux</title>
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

<main class="home" style="max-width:560px;">
  <p class="section-head"><a class="back-link" href="enseigne.php?id=<?= $enseigne['id'] ?>">← <?= htmlspecialchars($enseigne['nom']) ?></a></p>

  <h1>Historique — <?= num_short($carte['num_carte']) ?></h1>
  <p class="sub">
    Valeur faciale : <?= euros((float)$carte['valeur_faciale']) ?> ·
    achetée <?= euros((float)$carte['prix_achat']) ?> ·
    remise <?= euros((float)$carte['valeur_faciale'] - (float)$carte['prix_achat']) ?><br>
    Solde actuel : <strong><?= euros((float)$carte['solde']) ?></strong>
  </p>

  <?php if (isset($_GET['del']) && $_GET['del'] === 'ok'): ?>
    <p class="ok">Mouvement supprimé, solde recalculé.</p>
  <?php endif; ?>

  <form method="get" class="filtres">
    <input type="hidden" name="carte" value="<?= $cid ?>">
    <label>Recherche dans les notes
      <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Ex: courses, essence…">
    </label>
    <div style="display:flex;gap:8px;">
      <label style="flex:1;">Type
        <select name="type">
          <option value="">Tous</option>
          <option value="debit" <?= $typeF === 'debit' ? 'selected' : '' ?>>Débit</option>
          <option value="recharge" <?= $typeF === 'recharge' ? 'selected' : '' ?>>Recharge</option>
          <option value="creation" <?= $typeF === 'creation' ? 'selected' : '' ?>>Création</option>
        </select>
      </label>
      <label style="flex:1;">Du
        <input type="date" name="du" value="<?= htmlspecialchars($du) ?>">
      </label>
      <label style="flex:1;">Au
        <input type="date" name="au" value="<?= htmlspecialchars($au) ?>">
      </label>
    </div>
    <div style="display:flex;gap:8px;">
      <button class="btn-small primary" type="submit">Filtrer</button>
      <a class="btn-small" href="historique.php?carte=<?= $cid ?>">Réinitialiser</a>
    </div>
  </form>

  <p class="muted" style="text-align:left;">
    <?= (int)$totauxFiltre['nb'] ?> mouvement(s) affiché(s) ·
    dépenses : <strong><?= euros((float)$totauxFiltre['depense']) ?></strong>
  </p>

  <div style="display:flex;gap:8px;margin-bottom:12px;">
    <a class="btn-small primary" href="ajuster-solde.php?carte=<?= $cid ?>">✏️ Ajuster le solde</a>
    <a class="btn-small" href="paiement.php?carte=<?= $cid ?>">💳 Payer</a>
  </div>

  <?php if (empty($mouvements)): ?>
    <p class="muted">Aucun mouvement pour cette carte.</p>
  <?php else: ?>
  <div style="margin-top:16px;">
    <?php foreach ($mouvements as $m): ?>
    <div class="carte-item" style="padding:12px 14px;">
      <div class="ligne1">
        <span>
          <?php if ($m['type'] === 'debit'): ?>
            <span style="color:#fca5a5;">−<?= euros((float)$m['montant']) ?></span>
          <?php elseif ($m['type'] === 'creation'): ?>
            <span style="color:#86efac;">+<?= euros((float)$m['montant']) ?></span>
          <?php else: ?>
            <span style="color:#86efac;">+<?= euros((float)$m['montant']) ?></span>
          <?php endif; ?>
        </span>
        <span class="carte-solde" style="font-size:1rem;"><?= euros((float)$m['solde_apres']) ?></span>
      </div>
      <div class="carte-meta">
        <?= date('d/m/Y H:i', strtotime($m['created_at'])) ?> ·
        <?= htmlspecialchars($m['qui'] ?? '—') ?>
        <?php if (!empty($m['note'])): ?> · <em><?= htmlspecialchars($m['note']) ?></em><?php endif; ?>
        <br>
        <a class="btn-small" href="mouvement.php?mouvement=<?= $m['id'] ?>" style="margin-top:6px;">✏️ Modifier</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
</body>
</html>