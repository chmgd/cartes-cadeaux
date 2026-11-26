<?php
// Modèle de configuration pour Cartes Cadeaux.
// À copier en config.php dans ce même dossier, puis à compléter.
// Ce dossier doit rester HORS du webroot et config.php ne doit jamais être versionné.

define('DB_HOST', 'localhost');
define('DB_NAME', 'cartes_cadeaux');
define('DB_USER', 'cartes_cadeaux');
define('DB_PASS', 'MOT_DE_PASSE_ICI');

// URL publique complète, sans barre oblique finale.
define('BASE_URL', 'https://exemple.fr/cartes');

// Emails
define('MAIL_FROM', 'no-reply@exemple.fr');
define('MAIL_FROM_NAME', 'Cartes Cadeaux');

// Destinataire des mails des cartes communes. Vide : aucun envoi groupé.
// Les cartes personnelles sont notifiées à l'adresse de leur propriétaire.
define('MAIL_TO', '');

// Contact affiché dans la politique de confidentialité.
define('CONTACT_EMAIL', 'contact@exemple.fr');

// Optionnel : sauvegardes et journaux des tâches planifiées.
// Laisser vide si les tâches ne sont pas installées.
define('SAUVEGARDES_DIR', '');
define('LOG_SAUVEGARDE', '');
define('LOG_VALIDITE', '');
