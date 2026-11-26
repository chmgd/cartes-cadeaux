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

$q = trim((string)($_GET['q'] ?? ''));
$typeF = (string)($_GET['type'] ?? '');
$du = trim((string)($_GET['du'] ?? ''));
$au = trim((string)($_GET['au'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$parPage = 30;

$conditions = ['(c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))'];
$parametres = [':u' => $uid];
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
$where = implode(' AND ', $conditions);

$st = db()->prepare(
    'SELECT COUNT(*) AS nb,
            COALESCE(SUM(CASE WHEN m.type = \'debit\' THEN m.montant ELSE 0 END), 0) AS depense
     FROM mouvements m
     JOIN cartes c ON c.id = m.carte_id
     WHERE ' . $where
);
$st->execute($parametres);
$totaux = $st->fetch();
$total = (int)$totaux['nb'];
$nbPages = max(1, (int)ceil($total / $parPage));
if ($page > $nbPages) {
    $page = $nbPages;
}
$offset = ($page - 1) * $parPage;

$st = db()->prepare(
    'SELECT m.*, c.enseigne_id, e.nom AS enseigne_nom, c.num_carte, u.prenom AS qui
     FROM mouvements m
     JOIN cartes c ON c.id = m.carte_id
     JOIN enseignes e ON e.id = c.enseigne_id
     LEFT JOIN users u ON u.id = m.user_id
     WHERE ' . $where . '
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT ' . (int)$parPage . ' OFFSET ' . (int)$offset
);
$st->execute($parametres);
$mouvements = $st->fetchAll();

$libelles = ['creation' => 'Création', 'recharge' => 'Recharge', 'debit' => 'Débit'];

function lien_page(int $p, array $filtres): string {
    $filtres['page'] = $p;
    return 'historique-global.php?' . http_build_query($filtres);
}
$filtresActifs = array_filter([
    'q' => $q,
    'type' => $typeF,
    'du' => $du,
    'au' => $au,
], static fn($v) => $v !== '');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Derniers mouvements - Cartes Cadeaux</title>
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

<main class="home" style="max-width:560px;">
  <p class="section-head"><a class="back-link" href="index.php">← Accueil</a></p>

  <h1>Derniers mouvements</h1>
  <p class="sub">Toutes vos cartes, du plus récent au plus ancien.</p>

  <form method="get" class="filtres">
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
      <a class="btn-small" href="historique-global.php">Réinitialiser</a>
    </div>
  </form>

  <p class="muted" style="text-align:left;">
    <?= $total ?> mouvement(s) · dépenses : <strong><?= euros((float)$totaux['depense']) ?></strong>
  </p>

  <?php if (count($mouvements) === 0): ?>
    <p class="muted">Aucun mouvement pour cette sélection.</p>
  <?php else: ?>
  <div style="margin-top:8px;">
    <?php foreach ($mouvements as $m): ?>
    <div class="carte-item" style="padding:12px 14px;">
      <div class="ligne1">
        <span>
          <?php if ($m['type'] === 'debit'): ?>
            <span style="color:#fca5a5;">−<?= euros((float)$m['montant']) ?></span>
          <?php else: ?>
            <span style="color:#86efac;">+<?= euros((float)$m['montant']) ?></span>
          <?php endif; ?>
          <span class="badge-perso"><?= $libelles[$m['type']] ?? $m['type'] ?></span>
        </span>
        <span class="carte-solde" style="font-size:1rem;"><?= euros((float)$m['solde_apres']) ?></span>
      </div>
      <div class="carte-meta">
        <?= date('d/m/Y H:i', strtotime($m['created_at'])) ?> ·
        <a href="enseigne.php?id=<?= (int)$m['enseigne_id'] ?>"><?= htmlspecialchars($m['enseigne_nom']) ?></a>
        · <?= num_short((string)$m['num_carte']) ?>
        <?= $m['qui'] !== null ? ' · ' . htmlspecialchars($m['qui']) : '' ?>
        <?php if (!empty($m['note'])): ?> · <em><?= htmlspecialchars($m['note']) ?></em><?php endif; ?>
        <br>
        <a class="btn-small" href="historique.php?carte=<?= (int)$m['carte_id'] ?>" style="margin-top:6px;">Historique de la carte</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php if ($nbPages > 1): ?>
  <nav class="pagination">
    <?php if ($page > 1): ?>
      <a class="btn-small" href="<?= htmlspecialchars(lien_page($page - 1, $filtresActifs)) ?>">← Précédent</a>
    <?php endif; ?>
    <span class="muted">Page <?= $page ?> sur <?= $nbPages ?></span>
    <?php if ($page < $nbPages): ?>
      <a class="btn-small" href="<?= htmlspecialchars(lien_page($page + 1, $filtresActifs)) ?>">Suivant →</a>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</main>
<script src="assets/app.js" defer></script>
</body>
</html>
