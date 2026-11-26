<?php
require_once __DIR__ . '/includes/db.php';
$contactEmail = defined('CONTACT_EMAIL') ? CONTACT_EMAIL : 'contact@example.com';
if (!site_ouvert()) {
    http_response_code(503);
    exit('Le site est temporairement fermé.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Politique de confidentialité - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth">
<main class="card card-wide">
  <h1>Politique de confidentialité</h1>
  <p class="sub">Dernière mise à jour : 30 août 2026.</p>

  <h2>1. Responsable du traitement</h2>
  <p>Ce service est géré par la famille utilisatrice de l'application. Pour toute question concernant vos données : <strong><?= htmlspecialchars($contactEmail) ?></strong></p>

  <h2>2. Données collectées</h2>
  <p>À la création de votre compte, nous collectons : votre <strong>prénom</strong>, votre <strong>email</strong> et un <strong>mot de passe</strong> (stocké de façon sécurisée, haché).</p>
  <p>Lors de l'utilisation, nous enregistrons les <strong>cartes-cadeaux</strong> que vous ajoutez (numéro, montants, dates) et les <strong>mouvements</strong> de paiement.</p>

  <h2>3. Finalités</h2>
  <ul>
    <li>Permettre à la famille de suivre les cartes-cadeaux et leur solde.</li>
    <li>Envoyer des mails récapitulatifs des mouvements et des alertes de réapprovisionnement.</li>
    <li>Conserver un historique des transactions par carte.</li>
  </ul>

  <h2>4. Base légale</h2>
  <p>Votre consentement (accepté lors de l'inscription) et l'intérêt légitime de la famille pour gérer ses cartes-cadeaux.</p>

  <h2>5. Conservation</h2>
  <p>Les données de compte(prénom, email) sont conservées le temps que dure le service. Les mouvements sont conservés tant que la carte existe. Vous pouvez demander la suppression de vos données à tout moment.</p>

  <h2>6. Vos droits</h2>
  <p>Vous disposez d'un droit d'accès, de rectification, d'effacement, de limitation et de portabilité de vos données, ainsi que d'un droit d'opposition. Pour les exercer, écrivez à : <strong><?= htmlspecialchars($contactEmail) ?></strong></p>

  <?php
  start_session();
  $connecte = current_user() !== null;
  ?>
  <p class="muted"><a href="<?= $connecte ? 'index.php' : 'inscription.php' ?>">← Retour</a></p>
</main>
</body>
</html>