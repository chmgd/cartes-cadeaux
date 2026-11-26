<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/enseignes.php';
require_once __DIR__ . '/includes/barcode.php';
require_once __DIR__ . '/includes/email.php';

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
$uid = (int)$user['id'];

if ($cid > 0) {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i AND archive = 0');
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
if (!carte_visible($carte, $uid)) {
    header('Location: index.php');
    exit;
}

$erreur = '';
$succes = '';
$carteSuivanteId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $montantBrut = trim((string)($_POST['montant'] ?? ''));
    $montant = (float)str_replace(',', '.', $montantBrut);
    $soldeAvant = (float)$carte['solde'];
    $type = ($_POST['type'] ?? '') === 'personnel' ? 'personnel' : 'commun';

    if ($montant <= 0.0) {
        $erreur = 'Saisissez un montant supérieur à zéro.';
    } elseif ($montant > $soldeAvant + 0.001) {
        $erreur = 'Le montant dépasse le solde de la carte.';
    } else {
        $nouveauSolde = $soldeAvant - $montant;
        if ($nouveauSolde < 0) {
            $nouveauSolde = 0.0;
        }

        $st = db()->prepare('UPDATE cartes SET solde = :s WHERE id = :i');
        $st->execute([':s' => $nouveauSolde, ':i' => $cid]);

        $st = db()->prepare(
            'INSERT INTO mouvements (carte_id, user_id, type, montant, solde_apres)
             VALUES (:c,:u,:t,:m,:s)'
        );
        $st->execute([
            ':c' => $cid,
            ':u' => $user['id'],
            ':t' => 'debit',
            ':m' => $montant,
            ':s' => $nouveauSolde,
        ]);

        // Si solde à zéro : archiver la carte
        if ($nouveauSolde <= 0.001) {
            $st = db()->prepare('UPDATE cartes SET archive = 1 WHERE id = :i');
            $st->execute([':i' => $cid]);
        }

        journaliser((int)$user['id'], 'paiement', 'carte', $cid,
            $enseigne['nom'] . ' · ' . num_short((string)$carte['num_carte']) . ' · ' . euros($montant));

        // Mail récapitulatif : un seul mail.
        // Carte personnelle : au propriétaire de la carte.
        // Carte commune : à l'adresse commune, avec les prénoms de tous les comptes actifs.
        if ($carte['type'] === 'personnel') {
            $st = db()->prepare('SELECT email, prenom FROM users WHERE id = :o AND active = 1');
            $st->execute([':o' => $carte['owner_user_id']]);
            $d = $st->fetch();
            if ($d) {
                envoi_mail_mouvement($d['email'], $d['prenom'], [
                    'montant' => $montant,
                    'solde_apres' => $nouveauSolde,
                ], $carte, $enseigne['nom']);
            }
        } else {
            $st = db()->prepare('SELECT prenom FROM users WHERE active = 1');
            $st->execute();
            $prenoms = prenoms_lies(array_column($st->fetchAll(), 'prenom'));
            if ($prenoms !== '') {
                envoi_mail_mouvement(MAIL_TO, $prenoms, [
                    'montant' => $montant,
                    'solde_apres' => $nouveauSolde,
                ], $carte, $enseigne['nom']);
            }
        }

        // Alerte seuil : si le solde max VISIBLE de l'enseigne passe sous son seuil.
        // Pour une carte perso : on n'alerte que le propriétaire.
        $eid = (int)$enseigne['id'];
        $seuil = seuil_enseigne($eid);

        if ($carte['type'] === 'personnel') {
            $sousSeuil = solde_max_enseigne($eid, (int)$carte['owner_user_id']) < $seuil;
        } else {
            $sousSeuil = enseigne_sous_seuil($eid, $uid, $seuil);
        }
        if ($sousSeuil) {
            if ($carte['type'] === 'personnel') {
                $st = db()->prepare('SELECT email, prenom FROM users WHERE id = :o AND active = 1');
                $st->execute([':o' => $carte['owner_user_id']]);
                $d = $st->fetch();
                $soldeMax = solde_max_enseigne($eid, (int)$carte['owner_user_id']);
                if ($d) {
                    envoi_mail_alerte_seuil($d['email'], $d['prenom'], $enseigne['nom'], (string)$soldeMax, $seuil);
                }
            } else {
                $st = db()->prepare('SELECT prenom FROM users WHERE active = 1');
                $st->execute();
                $prenoms = prenoms_lies(array_column($st->fetchAll(), 'prenom'));
                $soldeMax = solde_max_enseigne($eid, $uid);
                if ($prenoms !== '') {
                    envoi_mail_alerte_seuil(MAIL_TO, $prenoms, $enseigne['nom'], (string)$soldeMax, $seuil);
                }
            }
        }

        // Carte suivante positive de la même enseigne (visible par l'utilisateur)
        $st = db()->prepare(
            'SELECT id FROM cartes
             WHERE enseigne_id = :e AND archive = 0 AND id <> :i
               AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))
             ORDER BY solde ASC, id ASC LIMIT 1'
        );
        $st->execute([':e' => $eid, ':i' => $cid, ':u' => $uid]);
        $carteSuivanteId = $st->fetchColumn();
        $carteSuivanteId = $carteSuivanteId !== false ? (int)$carteSuivanteId : null;

        $succes = 'Paiement enregistré. Solde mis à jour.';
    }
}

// Rafraîchir la carte (le solde peut avoir changé après le POST)
if ($succes !== '') {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $cid]);
    $carte = $st->fetch();
}

$codeBarres = barcode_svg((string)$carte['num_carte']);
$logo = logo_enseigne($enseigne);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= htmlspecialchars($enseigne['nom']) ?> - Caisse</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="caisse-body" style="background:#0f0f1a;">
<main class="caisse-main">
  <p style="text-align:left;"><a class="back-link" href="enseigne.php?id=<?= $enseigne['id'] ?>">← Retour</a></p>

  <div class="caisse-logo">
    <div class="logo-big">
      <?php if ($logo !== ''): ?>
        <img src="<?= htmlspecialchars($logo) ?>" alt="" referrerpolicy="no-referrer">
      <?php endif; ?>
    </div>
  </div>
  <h1 style="font-size:1.3rem;margin:6px 0;"><?= htmlspecialchars($enseigne['nom']) ?></h1>

  <div class="caisse-solde"><?= euros((float)$carte['solde']) ?></div>

  <div id="caisse-content">

  <div class="caisse-num"><?= htmlspecialchars($carte['num_carte']) ?></div>
  <?php if (!empty($carte['code_pin'])): ?>
  <div class="caisse-pin">PIN : <?= htmlspecialchars($carte['code_pin']) ?></div>
  <?php endif; ?>

  <div class="caisse-barcode"><?= $codeBarres ?></div>
  </div>

  <?php if ($succes): ?>
    <p class="ok"><?= $succes ?></p>
    <?php if ($carteSuivanteId !== null): ?>
      <a class="big-btn" href="paiement.php?carte=<?= $carteSuivanteId ?>">Carte suivante →</a>
    <?php else: ?>
      <a class="btn" href="enseigne.php?id=<?= $enseigne['id'] ?>">Retour à l'enseigne</a>
    <?php endif; ?>
  <?php else: ?>
    <?php if ($erreur): ?><p class="err"><?= htmlspecialchars($erreur) ?></p><?php endif; ?>

    <form method="post" class="pay-form" id="pay-form">
      <?= csrf_field() ?>
      <label>Montant débité (€)
        <input class="pay-input" type="text" name="montant" required inputmode="decimal" placeholder="0,00" autofocus>
      </label>
      <div style="text-align:center;margin-top:6px;">
        <button type="button" class="btn-small" id="btn-solde">Utiliser tout le solde (<?= euros((float)$carte['solde']) ?>)</button>
      </div>

      <button class="btn primary" type="submit" style="padding:18px;font-size:1.2rem;margin-top:14px;">Enregistrer le paiement</button>
    </form>
    <?php endif; ?>
</main>
<script>
  const montantInput = document.querySelector('input[name="montant"]');
  const btnSolde = document.getElementById('btn-solde');
  if (btnSolde && montantInput) {
    btnSolde.addEventListener('click', function () {
      montantInput.value = Number(<?= json_encode((float)$carte['solde']) ?>).toFixed(2).replace('.', ',');
      montantInput.focus();
    });
  }

  // Garde l'écran allumé pendant la présentation du code-barres
  let verrouEcran = null;
  async function garderEcranAllume() {
    try {
      if ('wakeLock' in navigator) {
        verrouEcran = await navigator.wakeLock.request('screen');
      }
    } catch (e) {}
  }
  garderEcranAllume();
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      garderEcranAllume();
    }
  });
</script>
<script src="assets/app.js" defer></script>
</body>
</html>