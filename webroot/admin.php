<?php
// Page admin (accès réservé aux comptes role='admin')
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/enseignes.php';

start_session();
$user = current_user();

if ($user === null || $user['role'] !== 'admin') {
    http_response_code(403);
    exit('Accès réservé aux responsables.');
}

$msg = '';
$msgType = 'ok';

$ecartsIntegrite = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';

    // Créer un compte directement (inscriptions publiques fermées)
    if ($action === 'add_user') {
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $email  = strtolower(trim((string)($_POST['email'] ?? '')));
        $mdp    = (string)($_POST['mdp'] ?? '');
        $role   = (($_POST['role'] ?? '') === 'admin') ? 'admin' : 'user';

        if ($prenom === '' || $email === '' || $mdp === '') {
            $msg = 'Tous les champs sont requis.';
            $msgType = 'err';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = 'Adresse email invalide.';
            $msgType = 'err';
        } elseif (strlen($mdp) < 8) {
            $msg = 'Le mot de passe doit contenir au moins 8 caractères.';
            $msgType = 'err';
        } else {
            try {
                $st = db()->prepare(
                    'INSERT INTO users (email, password_hash, prenom, role, active)
                     VALUES (:e, :h, :p, :r, 1)'
                );
                $st->execute([
                    ':e' => $email,
                    ':h' => password_hash($mdp, PASSWORD_DEFAULT),
                    ':p' => $prenom,
                    ':r' => $role,
                ]);
                $newId = (int)db()->lastInsertId();
                journaliser((int)$user['id'], 'compte_ajoute', 'user', $newId, $prenom . ' · ' . $email);
                $msg = 'Compte de ' . htmlspecialchars($prenom) . ' créé. Il peut se connecter immédiatement.';
            } catch (PDOException $e) {
                $msg = $e->getCode() == 23000 ? 'Cet email est déjà utilisé.' : 'Erreur lors de la création du compte.';
                $msgType = 'err';
            }
        }
    }

    // Interrupteur d'urgence
    if ($action === 'toggle_site') {
        $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
        $st->execute([':c' => 'site_ouvert']);
        $v = $st->fetchColumn();
        $new = ($v === null || $v === '1') ? '0' : '1';
        $st = db()->prepare('INSERT INTO settings (cle, valeur) VALUES (:c,:v) ON DUPLICATE KEY UPDATE valeur = :v');
        $st->execute([':c' => 'site_ouvert', ':v' => $new]);
        $msg = $new === '1' ? 'Le site est rouvert.' : '🚨 Le site est FERMÉ (interrupteur d\'urgence activé).';
    }

    // Interrupteur des inscriptions
    elseif ($action === 'toggle_inscriptions') {
        $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
        $st->execute([':c' => 'inscriptions_ouvertes']);
        $v = $st->fetchColumn();
        $new = ($v === null || $v === '1') ? '0' : '1';
        $st = db()->prepare('INSERT INTO settings (cle, valeur) VALUES (:c,:v) ON DUPLICATE KEY UPDATE valeur = :v');
        $st->execute([':c' => 'inscriptions_ouvertes', ':v' => $new]);
        $msg = $new === '1' ? 'Les inscriptions sont rouvertes.' : 'Les inscriptions sont désactivées.';
    }

    // Modifier le seuil de réapprovisionnement
    elseif ($action === 'set_seuil') {
        $seuil = (float)str_replace(',', '.', (string)($_POST['seuil'] ?? '50'));
        if ($seuil > 0) {
            $st = db()->prepare('INSERT INTO settings (cle, valeur) VALUES (:c,:v) ON DUPLICATE KEY UPDATE valeur = :v');
            $st->execute([':c' => 'seuil_reapro', ':v' => (string)$seuil]);
            $msg = 'Seuil de réappro fixé à ' . number_format($seuil, 0) . ' €.';
        }
    }

    // Désactiver / réactiver un compte
    elseif ($action === 'toggle_active' && isset($_POST['user_id'])) {
        $uid = (int)$_POST['user_id'];
        if ($uid !== (int)$user['id']) {
            $st = db()->prepare('SELECT active FROM users WHERE id = :u');
            $st->execute([':u' => $uid]);
            $current = $st->fetchColumn();
            if ($current !== false) {
                $new = $current == 1 ? 0 : 1;
                $st = db()->prepare('UPDATE users SET active = :a WHERE id = :u');
                $st->execute([':a' => $new, ':u' => $uid]);
                if ($new == 0) {
                    $st = db()->prepare('DELETE FROM sessions WHERE user_id = :u');
                    $st->execute([':u' => $uid]);
                    journaliser((int)$user['id'], 'compte_desactive', 'user', $uid, '');
                    $msg = 'Compte désactivé (sa session a été fermée..';
                } else {
                    journaliser((int)$user['id'], 'compte_reactive', 'user', $uid, '');
                    $msg = 'Compte réactivé.';
                }
            }
        } else {
            $msg = 'Impossible de désactiver votre propre compte.';
            $msgType = 'err';
        }
    }

    // Modifier un compte (prénom, email, rôle)
    elseif ($action === 'edit_user' && isset($_POST['user_id'])) {
        $uid = (int)$_POST['user_id'];
        $prenom = trim((string)($_POST['prenom'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $role = (($_POST['role'] ?? '') === 'admin') ? 'admin' : 'user';

        if ($prenom === '' || $email === '') {
            $msg = 'Tous les champs doivent être remplis.';
            $msgType = 'err';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $msg = 'Adresse email invalide.';
            $msgType = 'err';
        } else {
            try {
                $st = db()->prepare('UPDATE users SET prenom = :p, email = :e, role = :r WHERE id = :u');
                $st->execute([':p' => $prenom, ':e' => $email, ':r' => $role, ':u' => $uid]);
                journaliser((int)$user['id'], 'compte_modifie', 'user', $uid, $prenom . ' · ' . $email);
                $msg = 'Compte modifié.';
            } catch (PDOException $e) {
                $msg = 'Cet email est déjà utilisé par un autre compte.';
                $msgType = 'err';
            }
        }
    }

    // Supprimer définitivement un compte
    elseif ($action === 'delete_user' && isset($_POST['user_id'])) {
        $uid = (int)$_POST['user_id'];
        $confirm = strtoupper(trim((string)($_POST['confirm_delete'] ?? '')));
        if ($uid === (int)$user['id']) {
            $msg = 'Impossible de supprimer votre propre compte.';
            $msgType = 'err';
        } elseif ($confirm !== 'OUI') {
            $msg = 'Suppression annulée : il fallait taper OUI.';
            $msgType = 'err';
        } else {
            $st = db()->prepare('SELECT prenom FROM users WHERE id = :u');
            $st->execute([':u' => $uid]);
            $cible = $st->fetch();
            if ($cible) {
                $st = db()->prepare('DELETE FROM users WHERE id = :u');
                $st->execute([':u' => $uid]);
                journaliser((int)$user['id'], 'compte_supprime', 'user', $uid, $cible['prenom']);
                $msg = 'Compte de ' . htmlspecialchars($cible['prenom']) . ' supprimé.';
            } else {
                $msg = 'Compte introuvable.';
                $msgType = 'err';
            }
        }
    }

    // Purger les entrées du journal de plus de douze mois
    elseif ($action === 'purger_journal') {
        $n = db()->exec('DELETE FROM journal WHERE created_at < NOW() - INTERVAL 12 MONTH');
        journaliser((int)$user['id'], 'journal_purge', 'systeme', null, (int)$n . ' ligne(s)');
        $msg = (int)$n . ' entrée(s) de journal de plus de douze mois supprimée(s).';
    }

    // Restaurer une carte supprimée depuis les sauvegardes
    elseif ($action === 'restaurer_carte' && isset($_POST['sauvegarde_id'])) {
        $sId = (int)$_POST['sauvegarde_id'];
        $st = db()->prepare('SELECT * FROM cartes_supprimees WHERE id = :i');
        $st->execute([':i' => $sId]);
        $sauvegarde = $st->fetch();
        if (!$sauvegarde) {
            $msg = 'Sauvegarde introuvable.';
            $msgType = 'err';
        } else {
            $donnees = json_decode((string)$sauvegarde['donnees'], true);
            $enseigneId = (int)($donnees['enseigne_id'] ?? 0);
            $st = db()->prepare('SELECT COUNT(*) FROM enseignes WHERE id = :i');
            $st->execute([':i' => $enseigneId]);
            if (!$donnees || (int)$st->fetchColumn() === 0) {
                $msg = 'Restauration impossible : l\'enseigne d\'origine n\'existe plus.';
                $msgType = 'err';
            } else {
                try {
                    db()->beginTransaction();
                    $idVoulu = (int)($donnees['id'] ?? 0);
                    $st = db()->prepare('SELECT COUNT(*) FROM cartes WHERE id = :i');
                    $st->execute([':i' => $idVoulu]);
                    $idLibre = ((int)$st->fetchColumn() === 0) && $idVoulu > 0;

                    $colonnes = ['enseigne_id', 'num_carte', 'code_pin', 'valeur_faciale', 'prix_achat',
                        'solde', 'date_achat', 'fin_validite', 'type', 'owner_user_id', 'archive', 'created_at'];
                    $champs = $idLibre ? array_merge(['id'], $colonnes) : $colonnes;
                    $marques = array_map(static fn($c) => ':' . $c, $champs);
                    $st = db()->prepare(
                        'INSERT INTO cartes (' . implode(', ', $champs) . ')
                         VALUES (' . implode(', ', $marques) . ')'
                    );
                    $valeurs = [];
                    foreach ($champs as $champ) {
                        $valeurs[':' . $champ] = $donnees[$champ] ?? null;
                    }
                    $st->execute($valeurs);
                    $nouvelId = $idLibre ? $idVoulu : (int)db()->lastInsertId();

                    // Restaure les mouvements
                    $st = db()->prepare('SELECT donnees FROM mouvements_supprimes WHERE carte_id = :c ORDER BY id ASC');
                    $st->execute([':c' => (int)$sauvegarde['carte_id']]);
                    $ins = db()->prepare(
                        'INSERT INTO mouvements (carte_id, user_id, type, montant, solde_apres, note, created_at)
                         VALUES (:c, :u, :t, :m, :s, :n, :d)'
                    );
                    foreach ($st->fetchAll() as $ligneMvt) {
                        $mvt = json_decode((string)$ligneMvt['donnees'], true);
                        if (!$mvt) {
                            continue;
                        }
                        $userId = (int)($mvt['user_id'] ?? 0);
                        $st2 = db()->prepare('SELECT COUNT(*) FROM users WHERE id = :i');
                        $st2->execute([':i' => $userId]);
                        if ((int)$st2->fetchColumn() === 0) {
                            $userId = (int)$user['id'];
                        }
                        $ins->execute([
                            ':c' => $nouvelId,
                            ':u' => $userId,
                            ':t' => $mvt['type'] ?? 'debit',
                            ':m' => $mvt['montant'] ?? 0,
                            ':s' => $mvt['solde_apres'] ?? 0,
                            ':n' => $mvt['note'] ?? null,
                            ':d' => $mvt['created_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }

                    db()->prepare('DELETE FROM cartes_supprimees WHERE id = :i')->execute([':i' => $sId]);
                    db()->prepare('DELETE FROM mouvements_supprimes WHERE carte_id = :c')->execute([':c' => (int)$sauvegarde['carte_id']]);
                    db()->commit();

                    recalculer_soldes_carte($nouvelId);
                    journaliser((int)$user['id'], 'carte_restauree', 'carte', $nouvelId, num_short((string)($donnees['num_carte'] ?? '')));
                    $msg = 'Carte restaurée (identifiant ' . $nouvelId . ').';
                } catch (Throwable $e) {
                    if (db()->inTransaction()) {
                        db()->rollBack();
                    }
                    $msg = 'Restauration impossible : ' . $e->getMessage();
                    $msgType = 'err';
                }
            }
        }
    }

    // Vérifier la cohérence des soldes avec les mouvements
    elseif ($action === 'check_soldes') {
        $ecartsIntegrite = ecarts_soldes();
        $msg = count($ecartsIntegrite) === 0
            ? 'Tous les soldes sont cohérents avec les mouvements.'
            : count($ecartsIntegrite) . ' écart(s) détecté(s), voir la liste ci-dessous.';
        $msgType = count($ecartsIntegrite) === 0 ? 'ok' : 'err';
    }

    // Recalculer tous les soldes depuis les mouvements
    elseif ($action === 'fix_soldes') {
        $ids = db()->query('SELECT id FROM cartes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $idCarte) {
            recalculer_soldes_carte((int)$idCarte);
        }
        journaliser((int)$user['id'], 'soldes_recalcules', 'carte', null, count($ids) . ' carte(s)');
        $ecartsIntegrite = ecarts_soldes();
        $msg = count($ids) . ' carte(s) recalculée(s). '
            . (count($ecartsIntegrite) === 0 ? 'Tout est cohérent.' : count($ecartsIntegrite) . ' écart(s) subsiste(nt).');
        $msgType = count($ecartsIntegrite) === 0 ? 'ok' : 'err';
    }

    // Ajouter une enseigne
    elseif ($action === 'add_enseigne') {
        $nom = trim((string)($_POST['nom'] ?? ''));
        $site = trim((string)($_POST['site_url'] ?? ''));
        if ($nom === '') {
            $msg = 'Le nom de l\'enseigne est requis.';
            $msgType = 'err';
        } else {
            try {
                $st = db()->prepare('INSERT INTO enseignes (nom, site_url) VALUES (:n,:s)');
                $st->execute([':n' => $nom, ':s' => $site !== '' ? $site : null]);
                journaliser((int)$user['id'], 'enseigne_ajoutee', 'enseigne', (int)db()->lastInsertId(), $nom);
                $msg = 'Enseigne « ' . htmlspecialchars($nom) . ' » ajoutée.';
            } catch (PDOException $e) {
                $msg = 'Cette enseigne existe déjà.';
                $msgType = 'err';
            }
        }
    }

    // Renommer une enseigne
    elseif ($action === 'rename_enseigne' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $nom = trim((string)($_POST['nom'] ?? ''));
        if ($nom !== '') {
            try {
                $st = db()->prepare('UPDATE enseignes SET nom = :n WHERE id = :i');
                $st->execute([':n' => $nom, ':i' => $id]);
                journaliser((int)$user['id'], 'enseigne_renommee', 'enseigne', $id, $nom);
                $msg = 'Enseigne renommée.';
            } catch (PDOException $e) {
                $msg = 'Ce nom existe déjà.';
                $msgType = 'err';
            }
        }
    }

    // Mettre à jour le site d'une enseigne(pour le favicon)
    elseif ($action === 'update_site' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $site = trim((string)($_POST['site_url'] ?? ''));
        $st = db()->prepare('UPDATE enseignes SET site_url = :s WHERE id = :i');
        $st->execute([':s' => $site !== '' ? $site : null, ':i' => $id]);
        journaliser((int)$user['id'], 'enseigne_site', 'enseigne', $id, $site);
        $msg = 'Site de l\'enseigne mis à jour.';
    }

    // Télécharger les logos manquants dans assets/logos
    elseif ($action === 'dl_logos') {
        $liste = db()->query('SELECT * FROM enseignes ORDER BY nom ASC')->fetchAll();
        $ok = 0;
        $echecs = 0;
        foreach ($liste as $e) {
            if (trim((string)($e['logo_url'] ?? '')) !== '') {
                continue;
            }
            if (telecharger_logo_enseigne($e)) {
                $ok++;
            } else {
                $echecs++;
            }
        }
        journaliser((int)$user['id'], 'logos_telecharges', 'enseigne', null, $ok . ' réussi(s), ' . $echecs . ' échec(s)');
        $msg = $ok . ' logo(s) disponible(s) localement'
            . ($echecs > 0 ? ', ' . $echecs . ' échec(s) (le favicon du site reste utilisé).' : '.');
        $msgType = 'ok';
    }

    // Seuil de réapprovisionnement propre à une enseigne
    elseif ($action === 'update_seuil_enseigne' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $brut = trim((string)($_POST['seuil_reapro'] ?? ''));
        $valeur = (float)str_replace(',', '.', $brut);
        if ($brut !== '' && ($valeur < 0 || !is_numeric(str_replace(',', '.', $brut)))) {
            $msg = 'Seuil invalide : indiquez un montant positif, ou laissez vide.';
            $msgType = 'err';
        } else {
            $st = db()->prepare('UPDATE enseignes SET seuil_reapro = :s WHERE id = :i');
            $st->execute([':s' => $brut !== '' ? $valeur : null, ':i' => $id]);
            journaliser((int)$user['id'], 'enseigne_seuil', 'enseigne', $id, $brut !== '' ? euros($valeur) : 'seuil global');
            $msg = $brut !== '' ? 'Seuil de l\'enseigne fixé à ' . euros($valeur) . '.' : 'Seuil de l\'enseigne retiré, seuil global appliqué.';
        }
    }

    // Mettre à jour le logo d'une enseigne (fichier local ou URL)
    elseif ($action === 'update_logo' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $logo = trim((string)($_POST['logo_url'] ?? ''));
        $st = db()->prepare('UPDATE enseignes SET logo_url = :l WHERE id = :i');
        $st->execute([':l' => $logo !== '' ? $logo : null, ':i' => $id]);
        journaliser((int)$user['id'], 'enseigne_logo', 'enseigne', $id, $logo);
        $msg = $logo !== '' ? 'Logo de l\'enseigne mis à jour.' : 'Logo personnalisé retiré, retour au favicon.';
    }

    // Supprimer une enseigne
    elseif ($action === 'delete_enseigne' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        $st = db()->prepare('SELECT COUNT(*) FROM cartes WHERE enseigne_id = :i');
        $st->execute([':i' => $id]);
        $count = (int)$st->fetchColumn();
        if ($count === 0) {
            $st = db()->prepare('DELETE FROM enseignes WHERE id = :i');
            $st->execute([':i' => $id]);
            journaliser((int)$user['id'], 'enseigne_supprimee', 'enseigne', $id, '');
            $msg = 'Enseigne supprimée.';
        } else {
            $msg = 'Impossible : ' . $count . ' carte(s) sont rattachées à cette enseigne.';
            $msgType = 'err';
        }
    }
}

// Données pour l'affichage
$users = db()->query('SELECT id, prenom, email, role, active, created_at FROM users ORDER BY created_at DESC')->fetchAll();
$enseignes = db()->query('SELECT id, nom, site_url, logo_url, seuil_reapro, created_at FROM enseignes ORDER BY nom ASC')->fetchAll();

$st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
$st->execute([':c' => 'site_ouvert']);
$siteOuvert = $st->fetchColumn();
$siteEstOuvert = ($siteOuvert === null || $siteOuvert === '1');

$st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
$st->execute([':c' => 'inscriptions_ouvertes']);
$inscOuvertes = $st->fetchColumn();
$inscriptionsEstOuvert = ($inscOuvertes === null || $inscOuvertes === '1');

$st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
$st->execute([':c' => 'seuil_reapro']);
$seuilV = $st->fetchColumn();
$seuilActuel = ($seuilV !== null && $seuilV !== '') ? (float)$seuilV : 50.0;

$nbCartes = (int)db()->query('SELECT COUNT(*) FROM cartes WHERE archive = 0')->fetchColumn();
$nbMouvements = (int)db()->query('SELECT COUNT(*) FROM mouvements')->fetchColumn();

// Sauvegardes et tâches planifiées (chemins définis dans config-cartes/config.php)
$dossierSauvegardes = defined('SAUVEGARDES_DIR') ? SAUVEGARDES_DIR : '';
$fichiersSauvegarde = ($dossierSauvegardes !== '' && is_dir($dossierSauvegardes)) ? glob($dossierSauvegardes . '/base-*.sql.gz') : [];
if (!is_array($fichiersSauvegarde)) {
    $fichiersSauvegarde = [];
}
rsort($fichiersSauvegarde);
$dernieresSauvegardes = array_slice($fichiersSauvegarde, 0, 5);

$logSauvegarde = defined('LOG_SAUVEGARDE') ? LOG_SAUVEGARDE : '';
$logValidite = defined('LOG_VALIDITE') ? LOG_VALIDITE : '';
$derniereLigneLog = static function (string $fichier): string {
    if (!is_readable($fichier)) {
        return 'aucun passage enregistré';
    }
    $lignes = file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lignes) {
        return 'aucun passage enregistré';
    }
    return (string)end($lignes);
};

$nbSessionsActives = (int)db()->query('SELECT COUNT(*) FROM sessions WHERE expires_at > NOW()')->fetchColumn();

// Cartes supprimées récupérables
$sauvegardesCartes = db()->query(
    'SELECT id, carte_id, donnees, supprimee_le FROM cartes_supprimees ORDER BY id DESC LIMIT 20'
)->fetchAll();

$journal = db()->query(
    'SELECT j.*, u.prenom FROM journal j
     LEFT JOIN users u ON u.id = j.user_id
     ORDER BY j.id DESC LIMIT 100'
)->fetchAll();

$libellesJournal = [
    'carte_ajout' => 'Carte ajoutée',
    'carte_modifiee' => 'Carte modifiée',
    'carte_supprimee' => 'Carte supprimée',
    'paiement' => 'Paiement',
    'solde_ajuste' => 'Solde ajusté',
    'mouvement_modifie' => 'Mouvement modifié',
    'mouvement_supprime' => 'Mouvement supprimé',
    'enseigne_ajoutee' => 'Enseigne ajoutée',
    'enseigne_renommee' => 'Enseigne renommée',
    'enseigne_site' => 'Site d\'enseigne modifié',
    'enseigne_supprimee' => 'Enseigne supprimée',
    'enseigne_logo' => 'Logo d\'enseigne modifié',
    'enseigne_seuil' => 'Seuil d\'enseigne modifié',
    'logos_telecharges' => 'Logos téléchargés',
    'soldes_recalcules' => 'Soldes recalculés',
    'carte_restauree' => 'Carte restaurée',
    'journal_purge' => 'Journal purgé',
    'compte_ajoute' => 'Compte créé',
    'compte_modifie' => 'Compte modifié',
    'compte_desactive' => 'Compte désactivé',
    'compte_reactive' => 'Compte réactivé',
    'compte_supprime' => 'Compte supprimé',
    'profil_modifie' => 'Profil modifié',
    'mot_de_passe_modifie' => 'Mot de passe modifié',
    'sessions_fermees' => 'Sessions fermées',
    'session_fermee' => 'Session fermée',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Admin - Cartes Cadeaux</title>
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
<style>
.admin-main { max-width: 900px; margin: 0 auto; padding: 24px 20px 60px; }
.admin-main h1 { font-size: 1.5rem; }
.admin-main h2 { font-size: 1.15rem; margin-top: 36px; color: var(--fg); }
.cards { display: flex; gap:  14px; flex-wrap: wrap; margin: 18px 0; }
.card-stat {
  background: var(--card); border:  1px solid var(--border);
  border-radius:  14px; padding:  16px 20px; min-width: 130px;
}
.card-stat .num { font-size: 1.8rem; font-weight:  700; }
.card-stat .lbl { color: var(--muted); font-size: .85rem; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: .9rem; }
th, td { text-align: left; padding:  9px 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
th { color: var(--muted); font-weight:  600; font-size: .8rem; text-transform: uppercase; }
td { white-space: normal; word-break: break-word; min-width: 90px; }
.pill {
  display: inline-block; padding:  2px 10px; border-radius: 20px;
  font-size: .78rem; font-weight:  600;
}
.pill.active { background: rgba(34,197,94,.15); color: #86efac; }
.pill.inactive { background: rgba(239,68,68,.15); color: #fca5a5; }
.pill.admin { background: rgba(91,91,214,.25); color: #c4c4ff; }
.pill.user { background: rgba(255,255,255,.06); color: var(--muted); }
.btn-small {
  display: inline-block; width: auto; padding:  5px 10px; margin-top:  0;
  font-size: .8rem; border-radius:  8px; cursor: pointer;
  border: none; color: var(--fg); background: #3a3a52; text-decoration: none;
}
.btn-small.primary { background: #5b5bd6; }
.btn-small.danger-btn { background: var(--red-dark); }
.edit-box { margin-top:  6px; }
.edit-box summary { cursor: pointer; list-style: none; }
.edit-box summary::-webkit-details-marker { display: none; }
.edit-form {
  margin-top:  8px; padding:  12px; border:  1px solid var(--border);
  border-radius:  10px; background: rgba(255,255,255,.03);
  display: flex; flex-direction: column; gap:  8px; min-width: 220px;
}
.edit-form label.mini { margin:  0; font-size: .78rem; }
.edit-form input,, .edit-form select { margin-top:  2px; padding:  6px 8px; font-size: .85rem; }
.emergency {
  display: flex; justify-content: space-between; align-items: center; gap:  16px;
  margin:  18px 0; padding:  16px 18px; border-radius:  14px;
  border:  1px solid var(--border); background: var(--card);
}
.emergency.open { border-left: 4px solid var(--ok); }
.emergency.closed { border-left: 4px solid var(--red); background: rgba(239,68,68,.12); }
.emergency .btn-small { white-space: nowrap; }
</style>
</head>
<body>
<header>
  <div class="who">Admin · <?= htmlspecialchars($user['prenom']) ?></div>
  <div class="header-actions">
    <a class="logout" href="index.php">Retour</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="admin-main">
  <h1>Tableau de bord admin</h1>

  <?php if ($msg !== ''): ?>
    <p class="<?= $msgType === 'ok' ? 'ok' : 'err' ?>" style="margin:0 0 16px;"><?= htmlspecialchars($msg) ?></p>
  <?php endif; ?>

  <div class="cards">
    <div class="card-stat"><div class="num"><?= count($users) ?></div><div class="lbl">inscrits</div></div>
    <div class="card-stat"><div class="num"><?= $nbCartes ?></div><div class="lbl">cartes actives</div></div>
    <div class="card-stat"><div class="num"><?= $nbMouvements ?></div><div class="lbl">mouvements</div></div>
    <div class="card-stat"><div class="num"><?= count($enseignes) ?></div><div class="lbl">enseignes</div></div>
  </div>

  <h2>Interrupteurs</h2>

  <div class="emergency <?= $siteEstOuvert ? 'open' : 'closed' ?>">
    <div>
      <strong>Interrupteur d'urgence</strong>
      <p class="muted" style="margin:2px 0 0; text-align:left;">
        <?= $siteEstOuvert ? 'Le site est <strong>ouvert</strong>.' : 'Le site est <strong>FERMÉ</strong> : personne ne peut se connecter.' ?>
      </p>
    </div>
    <form method="post" style="margin:0;" onsubmit="return confirm('<?= $siteEstOuvert ? 'Fermer tout le site ?' : 'Rouvrir le site ?' ?>');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_site">
      <button class="btn btn-small <?= $siteEstOuvert ? 'danger-btn' : '' ?>" type="submit"><?= $siteEstOuvert ? 'Fermer le site' : 'Rouvrir le site' ?></button>
    </form>
  </div>

  <div class="emergency <?= $inscriptionsEstOuvert ? 'open' : 'closed' ?>">
    <div>
      <strong>Inscriptions de nouveaux membres</strong>
      <p class="muted" style="margin:2px 0 0; text-align:left;">
        <?= $inscriptionsEstOuvert ? 'Les inscriptions sont <strong>ouvertes</strong>.' : 'Les inscriptions sont <strong>désactivées</strong>.' ?>
      </p>
    </div>
    <form method="post" style="margin:0;" onsubmit="return confirm('<?= $inscriptionsEstOuvert ? 'Désactiver les inscriptions ?' : 'Rouvrir les inscriptions ?' ?>');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_inscriptions">
      <button class="btn btn-small <?= $inscriptionsEstOuvert ? 'danger-btn' : '' ?>" type="submit"><?= $inscriptionsEstOuvert ? 'Désactiver' : 'Rouvrir' ?></button>
    </form>
  </div>

  <h2>Seuil de réapprovisionnement</h2>
  <p class="muted" style="text-align:left;">Un mail d'alerte est envoyé quand le solde max disponible d'une enseigne passe sous ce seuil.</p>
  <form method="post" style="display:flex;gap:8px;align-items:center;margin-top:8px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="set_seuil">
    <input type="number" name="seuil" value="<?= (int)$seuilActuel ?>" min="1" step="1" style="width:120px;margin:0;">
    <button class="btn btn-small primary" type="submit">Enregistrer le seuil</button>
  </form>

  <h2>Comptes</h2>
  <div class="table-wrap">
    <details class="edit-box" style="margin-bottom:14px;">
      <summary class="btn btn-small primary">+ Créer un compte</summary>
      <form method="post" class="edit-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_user">
        <label class="mini">Prénom
          <input type="text" name="prenom" required>
        </label>
        <label class="mini">Email
          <input type="email" name="email" required>
        </label>
        <label class="mini">Mot de passe initial
          <input type="password" name="mdp" required minlength="8" autocomplete="new-password">
        </label>
        <label class="mini">Rôle
          <select name="role">
            <option value="user">Membre</option>
            <option value="admin">Admin</option>
          </select>
        </label>
        <button class="btn btn-small primary" type="submit">Créer le compte</button>
      </form>
    </details>
    <table>
      <thead>
        <tr><th>Prénom</th><th>Email</th><th>Rôle</th><th>Statut</th><th>Inscrit le</th><th>Action</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td><?= htmlspecialchars($u['prenom']) ?></td>
          <td><?= htmlspecialchars($u['email']) ?></td>
          <td><span class="pill <?= $u['role'] === 'admin' ? 'admin' : 'user' ?>"><?= $u['role'] === 'admin' ? 'Admin' : 'Membre' ?></span></td>
          <td>
            <?php if ($u['active'] != 1): ?>
              <span class="pill inactive">Inactif</span>
            <?php else: ?>
              <span class="pill active">Actif</span>
            <?php endif; ?>
          </td>
          <td><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
          <td>
            <?php if ((int)$u['id'] !== (int)$user['id']): ?>
              <form method="post" style="margin:0;" onsubmit="return confirm('<?= $u['active'] == 1 ? 'Désactiver' : 'Réactiver' ?> le compte de <?= htmlspecialchars($u['prenom'], ENT_QUOTES) ?> ?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button class="btn btn-small <?= $u['active'] == 1 ? 'danger-btn' : '' ?>" type="submit"><?= $u['active'] == 1 ? 'Désactiver' : 'Réactiver' ?></button>
              </form>
            <?php else: ?>
              <span class="muted" style="font-size:.8rem;">vous</span>
            <?php endif; ?>
            <details class="edit-box">
              <summary class="btn btn-small">Modifier</summary>
              <form method="post" class="edit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <label class="mini">Prénom
                  <input type="text" name="prenom" value="<?= htmlspecialchars($u['prenom']) ?>" required>
                </label>
                <label class="mini">Email
                  <input type="email" name="email" value="<?= htmlspecialchars($u['email']) ?>" required>
                </label>
                <label class="mini">Rôle
                  <select name="role">
                    <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>Membre</option>
                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                  </select>
                </label>
                <button class="btn btn-small primary" type="submit">Enregistrer</button>
              </form>
              <?php if ((int)$u['id'] !== (int)$user['id']): ?>
              <details class="edit-box" style="margin-top:10px;">
                <summary class="btn btn-small danger-btn">Supprimer ce compte</summary>
                <form method="post" class="edit-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <p style="font-size:.8rem; color:var(--muted); margin:0;">Tapez <strong>OUI</strong> pour confirmer :</p>
                  <input type="text" name="confirm_delete" required placeholder="OUI">
                  <button class="btn btn-small danger-btn" type="submit">Supprimer définitivement</button>
                </form>
              </details>
              <?php endif; ?>
            </details>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <h2>Enseignes</h2>
  <p class="muted" style="text-align:left;">Le « site web » sert à récupérer le logo (favicon) automatiquement. Les logos téléchargés sont conservés dans le site : ils s'affichent hors ligne et aucun appel n'est fait à Google. Le seuil propre à une enseigne remplace le seuil global.</p>
  <form method="post" style="margin-bottom:12px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="dl_logos">
    <button class="btn btn-small" type="submit">Télécharger les logos manquants</button>
  </form>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Logo</th><th>Nom</th><th>Site web</th><th>Seuil</th><th>Créée le</th><th>Action</th></tr>
      </thead>
      <tbody>
        <?php foreach ($enseignes as $e): ?>
        <tr>
          <td><span class="logo-mini"><img src="<?= htmlspecialchars(logo_enseigne($e)) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"></span></td>
          <td><?= htmlspecialchars($e['nom']) ?></td>
          <td><?= htmlspecialchars((string)$e['site_url']) ?></td>
          <td><?= ($e['seuil_reapro'] !== null && $e['seuil_reapro'] !== '') ? euros((float)$e['seuil_reapro']) : '<span class="muted">global</span>' ?></td>
          <td><?= date('d/m/Y', strtotime($e['created_at'])) ?></td>
          <td>
            <details class="edit-box">
              <summary class="btn btn-small">Modifier</summary>
              <form method="post" class="edit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="rename_enseigne">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <label class="mini">Nom
                  <input type="text" name="nom" value="<?= htmlspecialchars($e['nom']) ?>" required>
                </label>
                <button class="btn btn-small primary" type="submit">Renommer</button>
              </form>
              <form method="post" class="edit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_site">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <label class="mini">Site web (logo automatique)
                  <input type="text" name="site_url" value="<?= htmlspecialchars((string)$e['site_url']) ?>" placeholder="https://www.carrefour.fr">
                </label>
                <button class="btn btn-small primary" type="submit">Mettre à jour</button>
              </form>
              <form method="post" class="edit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_seuil_enseigne">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <label class="mini">Seuil de réapprovisionnement (vide = seuil global)
                  <input type="text" name="seuil_reapro" inputmode="decimal" value="<?= htmlspecialchars((string)($e['seuil_reapro'] ?? '')) ?>" placeholder="50,00">
                </label>
                <button class="btn btn-small primary" type="submit">Mettre à jour</button>
              </form>
              <form method="post" class="edit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_logo">
                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                <label class="mini">Logo personnalisé (chemin ou URL, vide = favicon du site)
                  <input type="text" name="logo_url" value="<?= htmlspecialchars((string)($e['logo_url'] ?? '')) ?>" placeholder="assets/logos/super-u.png">
                </label>
                <button class="btn btn-small primary" type="submit">Mettre à jour</button>
              </form>
            </details>
            <form method="post" style="margin-top:4px;" onsubmit="return confirm('Supprimer l\'enseigne « <?= htmlspecialchars($e['nom'], ENT_QUOTES) ?> » ?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_enseigne">
              <input type="hidden" name="id" value="<?= $e['id'] ?>">
              <button class="btn btn-small danger-btn" type="submit">Supprimer</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <form method="post" style="margin-top:12px; display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_enseigne">
    <input type="text" name="nom" placeholder="Nom de la nouvelle enseigne" required style="margin-top:0; padding:6px 8px; width:auto;">
    <input type="text" name="site_url" placeholder="https://…" style="margin-top:0; padding:6px 8px; width:auto;">
    <button class="btn btn-small primary" type="submit">Ajouter</button>
  </form>

  <h2>Intégrité des soldes</h2>
  <p class="muted" style="text-align:left;">Compare chaque solde enregistré au solde recalculé depuis les mouvements.</p>
  <form method="post" style="display:flex; gap:8px; flex-wrap:wrap;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="check_soldes">
    <button class="btn btn-small" type="submit">Vérifier</button>
  </form>
  <form method="post" style="margin-top:8px;" onsubmit="return confirm('Recalculer tous les soldes depuis les mouvements ?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="fix_soldes">
    <button class="btn btn-small danger-btn" type="submit">Recalculer tous les soldes</button>
  </form>
  <?php if (is_array($ecartsIntegrite) && count($ecartsIntegrite) > 0): ?>
  <ul class="journal" style="margin-top:12px;">
    <?php foreach ($ecartsIntegrite as $ec): ?>
    <li>
      <strong><?= htmlspecialchars($ec['enseigne']) ?></strong> <?= htmlspecialchars($ec['num']) ?>
      <span class="details">enregistré <?= euros($ec['enregistre']) ?>, calculé <?= euros($ec['calcule']) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <h2>Sauvegardes et tâches</h2>
  <p class="muted" style="text-align:left;">Sauvegardes hebdomadaires de la base, écrites hors du site.</p>
  <?php if (count($dernieresSauvegardes) === 0): ?>
    <p class="err">Aucune sauvegarde trouvée.</p>
  <?php else: ?>
  <ul class="journal">
    <?php foreach ($dernieresSauvegardes as $f): ?>
    <li>
      <span class="quand"><?= date('d/m/Y H:i', filemtime($f)) ?></span>
      <?= htmlspecialchars(basename($f)) ?>
      <span class="details"><?= number_format(filesize($f) / 1024, 1, ',', ' ') ?> Ko</span>
    </li>
    <?php endforeach; ?>
  </ul>
  <p class="muted" style="text-align:left;">
    <?= count($fichiersSauvegarde) ?> sauvegarde(s) conservée(s),
    <?= $nbSessionsActives ?> session(s) active(s).
  </p>
  <?php endif; ?>
  <ul class="journal">
    <li><span class="quand">Sauvegarde</span> <?= htmlspecialchars($derniereLigneLog($logSauvegarde)) ?></li>
    <li><span class="quand">Rappel de validité</span> <?= htmlspecialchars($derniereLigneLog($logValidite)) ?></li>
  </ul>

  <h2>Cartes supprimées</h2>
  <p class="muted" style="text-align:left;">Copies conservées avant suppression. La restauration remet la carte et ses mouvements en place.</p>
  <?php if (count($sauvegardesCartes) === 0): ?>
    <p class="muted">Aucune carte supprimée récupérable.</p>
  <?php else: ?>
  <ul class="journal">
    <?php foreach ($sauvegardesCartes as $sc): ?>
    <?php $d = json_decode((string)$sc['donnees'], true) ?: []; ?>
    <li style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
      <span>
        <strong><?= htmlspecialchars(num_short((string)($d['num_carte'] ?? ''))) ?></strong>
        · <?= euros((float)($d['solde'] ?? 0)) ?>
        <span class="details">supprimée le <?= date('d/m/Y H:i', strtotime($sc['supprimee_le'])) ?></span>
      </span>
      <form method="post" onsubmit="return confirm('Restaurer cette carte et son historique ?');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="restaurer_carte">
        <input type="hidden" name="sauvegarde_id" value="<?= (int)$sc['id'] ?>">
        <button class="btn btn-small" type="submit">Restaurer</button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <h2>Journal</h2>
  <p class="muted" style="text-align:left;">Cent dernières actions, de la plus récente à la plus ancienne.</p>
  <?php if (count($journal) === 0): ?>
    <p class="muted">Aucune action enregistrée pour l'instant.</p>
  <?php else: ?>
  <ul class="journal">
    <?php foreach ($journal as $l): ?>
    <li>
      <span class="quand"><?= date('d/m/Y H:i', strtotime($l['created_at'])) ?></span>
      <strong><?= htmlspecialchars($l['prenom'] ?? '—') ?></strong>
      <?= htmlspecialchars($libellesJournal[$l['action']] ?? $l['action']) ?>
      <?php if (!empty($l['details'])): ?>
      <span class="details"><?= htmlspecialchars($l['details']) ?></span>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <form method="post" style="margin-top:12px;" onsubmit="return confirm('Supprimer les entrées de journal de plus de douze mois ?');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="purger_journal">
    <button class="btn btn-small" type="submit">Purger le journal de plus de douze mois</button>
  </form>
</main>
</body>
</html>