<?php
// Envoi des mails (confirmation d'inscription, réinitialisation, récap de mouvement, alerte seuil)
// config.php est placé HORS du webroot (sécurité)
require_once __DIR__ . '/../../../config-cartes/config.php';

// Expéditeur et destinataire : définis dans config-cartes/config.php (hors dépôt).
// Les valeurs de repli servent à une installation neuve, à personnaliser ensuite.
if (!defined('MAIL_FROM')) {
    define('MAIL_FROM', 'no-reply@example.com');
}
if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', 'Cartes Cadeaux');
}
// Destinataire des mails des cartes COMMUNES (les cartes personnelles sont
// notifiées à l'adresse de leur propriétaire).
if (!defined('MAIL_TO')) {
    define('MAIL_TO', '');
}

function _html_link(string $url, string $texte = ''): string {
    $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $texte = $texte !== '' ? $texte : $url;
    return '<a href="' . $url . '" style="color:#2563eb;text-decoration:underline;">' . htmlspecialchars($texte, ENT_QUOTES, 'UTF-8') . '</a>';
}

// Envoie un mail au format multipart/alternative (texte + HTML)
function _envoyer_mail(string $email, string $sujet, string $texte, string $html): bool {
    $boundary = 'b' . bin2hex(random_bytes(8));

    $headers = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>' . "\r\n"
        . 'Reply-To: ' . MAIL_FROM . "\r\n"
        . 'MIME-Version: 1.0' . "\r\n"
        . 'Content-Type: multipart/alternative; boundary="' . $boundary . '"' . "\r\n"
        . 'X-Mailer: PHP/' . phpversion();

    $message = "--" . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $texte . "\r\n\r\n"
        . "--" . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $html . "\r\n\r\n"
        . "--" . $boundary . "--\r\n";

    return @mail($email, $sujet, $message, $headers);
}

// Assemble une liste de prénoms pour une formule d'appel (ex. « Christophe et Marie-Claire »)
function prenoms_lies(array $prenoms): string {
    $liste = [];
    foreach ($prenoms as $p) {
        $p = trim((string)$p);
        if ($p !== '') {
            $liste[] = $p;
        }
    }
    $n = count($liste);
    if ($n === 0) {
        return '';
    }
    if ($n === 1) {
        return $liste[0];
    }
    $dernier = array_pop($liste);
    return implode(', ', $liste) . ' et ' . $dernier;
}

// Mail de confirmation d'inscription (double opt-in, activation directe)
function envoi_mail_confirmation(string $email, string $prenom, string $token): bool {
    $lienConfirmation = BASE_URL . '/confirmer.php?token=' . urlencode($token);

    $sujet = 'Confirmez votre inscription - Cartes Cadeaux';

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Merci de vous être inscrit à l'application de gestion des cartes-cadeaux de la famille.\n\n"
        . "Pour activer votre compte, cliquez sur le lien ci-dessous :\n"
        . $lienConfirmation . "\n\n"
        . "Si vous n'êtes pas à l'origine de cette inscription, ignorez ce message.\n\n"
        . "À bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p>Merci de vous être inscrit à l'application de gestion des cartes-cadeaux de la famille.</p>"
        . "<p>Pour activer votre compte, cliquez sur le lien ci-dessous :</p>"
        . "<p>" . _html_link($lienConfirmation) . "</p>"
        . "<p>Si vous n'êtes pas à l'origine de cette inscription, ignorez ce message.</p>"
        . "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}

// Mail de réinitialisation de mot de passe (lien à durée limitée)
function envoi_mail_reset(string $email, string $prenom, string $token): bool {
    $lienReset = BASE_URL . '/reinitialiser-mot-de-passe.php?token=' . urlencode($token);

    $sujet = 'Réinitialisez votre mot de passe - Cartes Cadeaux';

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Vous avez demandé la réinitialisation de votre mot de passe pour l'application de gestion des cartes-cadeaux de la famille.\n\n"
        . "Pour choisir un nouveau mot de passe, cliquez sur le lien ci-dessous (valable 1 heure) :\n"
        . $lienReset . "\n\n"
        . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n\n"
        . "À bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p>Vous avez demandé la réinitialisation de votre mot de passe pour l'application de gestion des cartes-cadeaux de la famille.</p>"
        . "<p>Pour choisir un nouveau mot de passe, cliquez sur le lien ci-dessous (valable 1 heure) :</p>"
        . "<p>" . _html_link($lienReset) . "</p>"
        . "<p>Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.</p>"
        . "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}

// Mail récapitulatif envoyé après chaque saisie de solde
function envoi_mail_mouvement(string $email, string $prenom, array $mouvement, array $carte, string $enseigne): bool {
    $sujet = 'Récap : ' . $enseigne . ' - carte ··· ' . substr($carte['num_carte'], -4) . ' - ' . number_format((float)$mouvement['montant'], 2, ',', ' ') . ' €';

    $montantF = number_format((float)$mouvement['montant'], 2, ',', ' ');
    $soldeF   = number_format((float)$mouvement['solde_apres'], 2, ',', ' ');
    $finValidite = !empty($carte['fin_validite']) ? date('d/m/Y', strtotime($carte['fin_validite'])) : '—';

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Un mouvement vient d'être enregistré :\n\n"
        . "Enseigne : " . $enseigne . "\n"
        . "Carte : ··· " . substr($carte['num_carte'], -4) . "\n"
        . "Montant débité : " . $montantF . " €\n"
        . "Solde restant : " . $soldeF . " €\n"
        . "Fin de validité : " . $finValidite . "\n\n"
        . "Merci de saisir le solde après chaque achat pour garder l'appli à jour.\n\n"
        . "À bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p>Un mouvement vient d'être enregistré :</p>"
        . "<table cellpadding=\"4\" style=\"border-collapse:collapse;margin:10px 0;\">"
        . "<tr><td style=\"padding:4px 12px 4px 0;color:#6b7280;\">Enseigne</td><td style=\"padding:4px;\"><strong>" . htmlspecialchars($enseigne) . "</strong></td></tr>"
        . "<tr><td style=\"padding:4px 12px 4px 0;color:#6b7280;\">Carte</td><td style=\"padding:4px;\">··· " . htmlspecialchars(substr($carte['num_carte'], -4)) . "</td></tr>"
        . "<tr><td style=\"padding:4px 12px 4px 0;color:#6b7280;\">Montant débité</td><td style=\"padding:4px;\"><strong>" . $montantF . " €</strong></td></tr>"
        . "<tr><td style=\"padding:4px 12px 4px 0;color:#6b7280;\">Solde restant</td><td style=\"padding:4px;\">" . $soldeF . " €</td></tr>"
        . "<tr><td style=\"padding:4px 12px 4px 0;color:#6b7280;\">Fin de validité</td><td style=\"padding:4px;\">" . $finValidite . "</td></tr>"
        . "</table>"
        . "<p>Merci de saisir le solde après chaque achat pour garder l'appli à jour.</p>"
        . "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}

// Alerte : le solde max disponible d'une enseigne passe sous le seuil de réapprovisionnement
function envoi_mail_alerte_seuil(string $email, string $prenom, string $enseigne, string $soldeMax, float $seuil): bool {
    $sujet = '⚠️ ' . $enseigne . ' : pensez à racheter des cartes (solde < ' . number_format($seuil, 0) . ' €)';

    $soldeF = number_format((float)$soldeMax, 2, ',', ' ');
    $seuilF = number_format($seuil, 0, ',', ' ');

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Attention : le solde total encore disponible chez " . $enseigne . " est de " . $soldeF . " €,\n"
        . "soit en dessous du seuil de " . $seuilF . " €. Pensez à racheter des cartes pour ne jamais être à court.\n\n"
        . "À bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p>Attention : le solde total encore disponible chez <strong>" . htmlspecialchars($enseigne, ENT_QUOTES, 'UTF-8') . "</strong> est de <strong>" . $soldeF . " €</strong>,<br>"
        . "soit en dessous du seuil de <strong>" . $seuilF . " €</strong>. Pensez à racheter des cartes pour ne jamais être à court.</p>"
        . "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}
// Mail de rappel : cartes dont la validité arrive à échéance.
// $cartes : liste de tableaux avec enseigne, num, solde, fin, jours.
function envoi_mail_validite(string $email, string $prenom, array $cartes): bool {
    $n = count($cartes);
    $sujet = ($n === 1)
        ? 'Une carte-cadeau arrive à expiration'
        : $n . ' cartes-cadeaux arrivent à expiration';

    $lignesTexte = '';
    $lignesHtml = '';
    foreach ($cartes as $c) {
        $quand = $c['jours'] < 0
            ? 'expirée depuis ' . abs((int)$c['jours']) . ' jour(s)'
            : ($c['jours'] === 0 ? 'expire aujourd\'hui' : 'expire dans ' . (int)$c['jours'] . ' jour(s)');
        $solde = number_format((float)$c['solde'], 2, ',', ' ') . ' €';
        $date = date('d/m/Y', strtotime($c['fin']));
        $lignesTexte .= '- ' . $c['enseigne'] . ' ' . $c['num'] . ' : ' . $solde
            . ', ' . $quand . ' (' . $date . ")\n";
        $lignesHtml .= '<li><strong>' . htmlspecialchars($c['enseigne'], ENT_QUOTES, 'UTF-8') . '</strong> '
            . htmlspecialchars($c['num'], ENT_QUOTES, 'UTF-8') . ' : '
            . '<strong>' . $solde . '</strong>, ' . htmlspecialchars($quand, ENT_QUOTES, 'UTF-8')
            . ' (' . $date . ')</li>';
    }

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Voici les cartes-cadeaux à utiliser avant leur expiration :\n\n"
        . $lignesTexte . "\n"
        . "Pensez à les dépenser, une carte expirée ne peut plus servir.\n\n"
        . "À bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p>Voici les cartes-cadeaux à utiliser avant leur expiration :</p>"
        . "<ul>" . $lignesHtml . "</ul>"
        . "<p>Pensez à les dépenser, une carte expirée ne peut plus servir.</p>"
        . "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}

// Bilan mensuel envoyé le 1er de chaque mois.
// $bilan : mois (libellé), depense, nb, top (nom, depense), solde, expirent (enseigne, num, solde, fin).
function envoi_mail_bilan(string $email, string $prenom, array $bilan): bool {
    $sujet = 'Votre bilan de ' . $bilan['mois'] . ' - Cartes Cadeaux';

    $depense = number_format((float)$bilan['depense'], 2, ',', ' ');
    $solde = number_format((float)$bilan['solde'], 2, ',', ' ');

    $texte = "Bonjour " . $prenom . ",\n\n"
        . "Bilan de " . $bilan['mois'] . " :\n"
        . "- Dépenses : " . $depense . " € sur " . (int)$bilan['nb'] . " paiement(s)\n"
        . "- Solde disponible aujourd'hui : " . $solde . " €\n";
    if (!empty($bilan['top'])) {
        $texte .= "\nOù l'argent est allé :\n";
        foreach ($bilan['top'] as $t) {
            $texte .= '- ' . $t['nom'] . ' : ' . number_format((float)$t['depense'], 2, ',', ' ') . " €\n";
        }
    }
    if (!empty($bilan['expirent'])) {
        $texte .= "\nCartes à utiliser bientôt :\n";
        foreach ($bilan['expirent'] as $c) {
            $texte .= '- ' . $c['enseigne'] . ' ' . $c['num'] . ' : '
                . number_format((float)$c['solde'], 2, ',', ' ') . ' €, expire le '
                . date('d/m/Y', strtotime($c['fin'])) . "\n";
        }
    }
    $texte .= "\nÀ bientôt !\n\nL'équipe Cartes Cadeaux";

    $html = "<p>Bonjour " . htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') . ",</p>"
        . "<p><strong>Bilan de " . htmlspecialchars($bilan['mois'], ENT_QUOTES, 'UTF-8') . "</strong></p>"
        . "<ul>"
        . "<li>Dépenses : <strong>" . $depense . " €</strong> sur " . (int)$bilan['nb'] . " paiement(s)</li>"
        . "<li>Solde disponible aujourd'hui : <strong>" . $solde . " €</strong></li>"
        . "</ul>";
    if (!empty($bilan['top'])) {
        $html .= "<p>Où l'argent est allé :</p><ul>";
        foreach ($bilan['top'] as $t) {
            $html .= '<li>' . htmlspecialchars($t['nom'], ENT_QUOTES, 'UTF-8') . ' : '
                . number_format((float)$t['depense'], 2, ',', ' ') . ' €</li>';
        }
        $html .= "</ul>";
    }
    if (!empty($bilan['expirent'])) {
        $html .= "<p>Cartes à utiliser bientôt :</p><ul>";
        foreach ($bilan['expirent'] as $c) {
            $html .= '<li>' . htmlspecialchars($c['enseigne'], ENT_QUOTES, 'UTF-8') . ' '
                . htmlspecialchars($c['num'], ENT_QUOTES, 'UTF-8') . ' : '
                . number_format((float)$c['solde'], 2, ',', ' ') . ' €, expire le '
                . date('d/m/Y', strtotime($c['fin'])) . '</li>';
        }
        $html .= "</ul>";
    }
    $html .= "<p>À bientôt !</p>\n        <p><strong>L'équipe Cartes Cadeaux</strong></p>";

    return _envoyer_mail($email, $sujet, $texte, $html);
}
