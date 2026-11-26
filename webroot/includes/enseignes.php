<?php
// Helpers pour les enseignes et les cartes

// URL du favicon officiel d'une enseigne (via le service de favicons de Google, sans clé)
function favicon_url(string $site_url): string {
    $site = preg_replace('#^https?://#', '', trim($site_url));
    $site = preg_replace('#/.*$#', '', $site);
    if ($site === '') {
        return '';
    }
    return 'https://www.google.com/s2/favicons?domain=' . urlencode($site) . '&sz=64';
}

// Identifiant de fichier à partir du nom d'une enseigne
function slug_enseigne(string $nom): string {
    $remplacements = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ];
    $texte = strtr(mb_strtolower(trim($nom)), $remplacements);
    $texte = preg_replace('/[^a-z0-9]+/', '-', $texte);
    $texte = trim((string)$texte, '-');
    return $texte !== '' ? $texte : 'enseigne';
}

// Chemin relatif du logo local s'il existe déjà, sinon chaîne vide
function logo_local(array $enseigne): string {
    $slug = slug_enseigne((string)($enseigne['nom'] ?? ''));
    $dossier = __DIR__ . '/../assets/logos/';
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif'] as $extension) {
        $fichier = $dossier . $slug . '.' . $extension;
        if (is_file($fichier)) {
            // Le paramètre de version évite qu'un logo remplacé reste en cache
            return 'assets/logos/' . $slug . '.' . $extension . '?v=' . filemtime($fichier);
        }
    }
    return '';
}

// Télécharge le favicon d'une enseigne et l'enregistre dans assets/logos
function telecharger_logo_enseigne(array $enseigne): bool {
    if (logo_local($enseigne) !== '') {
        return true;
    }
    $url = favicon_url((string)($enseigne['site_url'] ?? ''));
    if ($url === '') {
        return false;
    }

    $donnees = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; CartesCadeaux/1.0)',
        ]);
        $donnees = curl_exec($ch);
        curl_close($ch);
    } else {
        $contexte = stream_context_create([
            'http' => ['timeout' => 10, 'user_agent' => 'Mozilla/5.0 (compatible; CartesCadeaux/1.0)'],
        ]);
        $donnees = @file_get_contents($url, false, $contexte);
    }

    if (!is_string($donnees) || strlen($donnees) < 100) {
        return false;
    }
    $infos = @getimagesizefromstring($donnees);
    if ($infos === false) {
        return false;
    }
    $extensions = [
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    $extension = $extensions[$infos[2]] ?? '';
    if ($extension === '') {
        return false;
    }

    $dossier = __DIR__ . '/../assets/logos';
    if (!is_dir($dossier)) {
        @mkdir($dossier, 0755, true);
    }
    return @file_put_contents($dossier . '/' . slug_enseigne((string)$enseigne['nom']) . '.' . $extension, $donnees) !== false;
}

// Logo d'une enseigne : logo personnalisé, sinon fichier local, sinon favicon du site
function logo_enseigne(array $enseigne): string {
    $perso = trim((string)($enseigne['logo_url'] ?? ''));
    if ($perso !== '') {
        if (strpos($perso, 'assets/logos/') === 0) {
            $fichier = __DIR__ . '/../' . $perso;
            if (is_file($fichier)) {
                $perso .= '?v=' . filemtime($fichier);
            }
        }
        return $perso;
    }
    $local = logo_local($enseigne);
    if ($local !== '') {
        return $local;
    }
    return favicon_url((string)($enseigne['site_url'] ?? ''));
}

// Formatte un montant en euros (12,50 €)
function euros(float $n): string {
    return number_format($n, 2, ',', ' ') . ' €';
}

// 4 derniers chiffres du numéro de carte, préfixé de "··· "
function num_short(string $num): string {
    return '··· ' . substr(preg_replace('/\s+/', '', $num), -4);
}

// Derniers chiffres, format court sans préfixe (pour le mail)
function num_last4(string $num): string {
    return substr(preg_replace('/\s+/', '', $num), -4);
}

// Une carte est visible par un utilisateur si :
// - commune : tout le monde
// - personnelle : uniquement son propriétaire (owner_user_id)
function carte_visible(array $carte, int $userId): bool {
    return $carte['type'] === 'commun' || (int)$carte['owner_user_id'] === $userId;
}

// Solde total des cartes actives VISIBLES d'une enseigne pour un utilisateur
function solde_enseigne(int $enseigneId, int $userId): float {
    $st = db()->prepare(
        'SELECT COALESCE(SUM(solde),0) FROM cartes
         WHERE enseigne_id = :e AND archive = 0
           AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))'
    );
    $st->execute([':e' => $enseigneId, ':u' => $userId]);
    return (float)$st->fetchColumn();
}

// Solde maximum disponible d'une enseigne pour un utilisateur (cartes visibles)
function solde_max_enseigne(int $enseigneId, int $userId): float {
    $st = db()->prepare(
        'SELECT COALESCE(MAX(solde),0) FROM cartes
         WHERE enseigne_id = :e AND archive = 0
           AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))'
    );
    $st->execute([':e' => $enseigneId, ':u' => $userId]);
    return (float)$st->fetchColumn();
}

// Seuil de réapprovisionnement d'une enseigne : valeur propre si renseignée,
// sinon seuil global des réglages, sinon 50 €.
function seuil_enseigne(int $enseigneId): float {
    $st = db()->prepare('SELECT seuil_reapro FROM enseignes WHERE id = :i');
    $st->execute([':i' => $enseigneId]);
    $valeur = $st->fetchColumn();
    if ($valeur !== false && $valeur !== null && $valeur !== '') {
        return (float)$valeur;
    }

    $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
    $st->execute([':c' => 'seuil_reapro']);
    $global = $st->fetchColumn();
    return ($global !== null && $global !== '') ? (float)$global : 50.0;
}

// Vérifie si une enseigne passe sous son seuil pour un utilisateur
function enseigne_sous_seuil(int $enseigneId, int $userId, ?float $seuil = null): bool {
    if ($seuil === null) {
        $seuil = seuil_enseigne($enseigneId);
    }
    return solde_max_enseigne($enseigneId, $userId) < $seuil;
}

// Enseignes affichées sur l'accueil pour un utilisateur :
// - celles qui ont au moins une carte VISIBLE avec un solde positif (auto-actives)
// - celles que l'utilisateur a taggées "active" (épinglées)
function enseignes_actives(int $userId): array {
    $st = db()->prepare(
        'SELECT e.* FROM enseignes e
         WHERE EXISTS (
             SELECT 1 FROM cartes c
             WHERE c.enseigne_id = e.id AND c.archive = 0 AND c.solde > 0
               AND (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))
         )
         OR EXISTS (
             SELECT 1 FROM user_enseignes ue WHERE ue.enseigne_id = e.id AND ue.user_id = :u AND ue.active = 1
         )
         ORDER BY e.nom ASC'
    );
    $st->execute([':u' => $userId]);
    return $st->fetchAll();
}

// L'utilisateur a-t-il taggé cette enseigne "active" (préférence explicite) ?
function enseigne_togglee_active(int $userId, int $enseigneId): bool {
    $st = db()->prepare('SELECT active FROM user_enseignes WHERE user_id = :u AND enseigne_id = :e');
    $st->execute([':u' => $userId, ':e' => $enseigneId]);
    $v = $st->fetchColumn();
    return $v !== false && (int)$v === 1;
}

// Cette enseigne a-t-elle des cartes VISIBLES avec un solde positif (auto-active) ?
function enseigne_auto_active(int $enseigneId, int $userId): bool {
    $st = db()->prepare(
        'SELECT COUNT(*) FROM cartes
         WHERE enseigne_id = :e AND archive = 0 AND solde > 0
           AND (type = \'commun\' OR (type = \'personnel\' AND owner_user_id = :u))'
    );
    $st->execute([':e' => $enseigneId, ':u' => $userId]);
    return (int)$st->fetchColumn() > 0;
}

// Bascule la préférence "active" d'une enseigne pour un utilisateur. Retourne le nouvel état.
function toggle_enseigne_active(int $userId, int $enseigneId): bool {
    $st = db()->prepare('SELECT active FROM user_enseignes WHERE user_id = :u AND enseigne_id = :e');
    $st->execute([':u' => $userId, ':e' => $enseigneId]);
    $v = $st->fetchColumn();
    $new = ($v === false || (int)$v !== 1) ? 1 : 0;
    $st = db()->prepare(
        'INSERT INTO user_enseignes (user_id, enseigne_id, active) VALUES (:u,:e,:a)
         ON DUPLICATE KEY UPDATE active = :a'
    );
    $st->execute([':u' => $userId, ':e' => $enseigneId, ':a' => $new]);
    return $new === 1;
}

// Recalcule le solde de chaque mouvement d'une carte (ordre chronologique)
// et le solde actuel de la carte. À appeler après toute modification de mouvement.
function recalculer_soldes_carte(int $carteId): void {
    $st = db()->prepare('SELECT * FROM mouvements WHERE carte_id = :c ORDER BY created_at ASC, id ASC');
    $st->execute([':c' => $carteId]);
    $mouvements = $st->fetchAll();
    $solde = 0.0;
    foreach ($mouvements as $m) {
        if ($m['type'] === 'creation') {
            $solde = (float)$m['montant'];
        } elseif ($m['type'] === 'recharge') {
            $solde += (float)$m['montant'];
        } else { // debit
            $solde -= (float)$m['montant'];
        }
        if ($solde < 0) {
            $solde = 0.0;
        }
        $up = db()->prepare('UPDATE mouvements SET solde_apres = :s WHERE id = :i');
        $up->execute([':s' => $solde, ':i' => $m['id']]);
    }
    $archive = ($solde <= 0.001) ? 1 : 0;
    $up = db()->prepare('UPDATE cartes SET solde = :s, archive = :a WHERE id = :c');
    $up->execute([':s' => $solde, ':a' => $archive, ':c' => $carteId]);
}
// Nombre de jours entre aujourd'hui et une date de fin de validité.
// Négatif si la date est dépassée, PHP_INT_MAX si aucune date.
function jours_restants(?string $date): int {
    if ($date === null || $date === '' || $date === '0000-00-00') {
        return PHP_INT_MAX;
    }
    $fin = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    if ($fin === false) {
        return PHP_INT_MAX;
    }
    $aujourdhui = new DateTimeImmutable('today');
    return (int)$aujourdhui->diff($fin)->format('%r%a');
}

// Cartes visibles, encore approvisionnées, dont la fin de validité tombe dans
// les N prochains jours (ou est déjà dépassée), triées par échéance.
function cartes_expirantes(int $userId, int $jours = 30): array {
    $jours = max(1, $jours);
    $st = db()->prepare(
        'SELECT c.id, c.num_carte, c.solde, c.fin_validite, c.type,
                e.id AS enseigne_id, e.nom AS enseigne_nom
         FROM cartes c
         JOIN enseignes e ON e.id = c.enseigne_id
         WHERE c.archive = 0 AND c.solde > 0
           AND c.fin_validite IS NOT NULL AND c.fin_validite <> \'0000-00-00\'
           AND c.fin_validite <= DATE_ADD(CURDATE(), INTERVAL ' . $jours . ' DAY)
           AND (c.type = \'commun\' OR (c.type = \'personnel\' AND c.owner_user_id = :u))
         ORDER BY c.fin_validite ASC, e.nom ASC'
    );
    $st->execute([':u' => $userId]);
    return $st->fetchAll();
}

// Copie une carte et son historique dans les tables de sauvegarde,
// à appeler juste avant une suppression définitive.
function sauvegarder_carte_supprimee(int $carteId): void {
    $st = db()->prepare('SELECT * FROM cartes WHERE id = :i');
    $st->execute([':i' => $carteId]);
    $carte = $st->fetch();
    if (!$carte) {
        return;
    }
    $st = db()->prepare('INSERT INTO cartes_supprimees (carte_id, donnees) VALUES (:c, :d)');
    $st->execute([':c' => $carteId, ':d' => json_encode($carte, JSON_UNESCAPED_UNICODE)]);

    $st = db()->prepare('SELECT * FROM mouvements WHERE carte_id = :c ORDER BY id ASC');
    $st->execute([':c' => $carteId]);
    $ins = db()->prepare('INSERT INTO mouvements_supprimes (carte_id, donnees) VALUES (:c, :d)');
    foreach ($st->fetchAll() as $m) {
        $ins->execute([':c' => $carteId, ':d' => json_encode($m, JSON_UNESCAPED_UNICODE)]);
    }
}

// Écrit une ligne dans le journal d'audit. Ne bloque jamais l'action en cours.
function journaliser(?int $userId, string $action, string $cibleType, ?int $cibleId = null, string $details = ''): void {
    try {
        $st = db()->prepare(
            'INSERT INTO journal (user_id, action, cible_type, cible_id, details)
             VALUES (:u, :a, :t, :i, :d)'
        );
        $st->execute([
            ':u' => $userId,
            ':a' => $action,
            ':t' => $cibleType,
            ':i' => $cibleId,
            ':d' => $details !== '' ? mb_substr($details, 0, 250) : null,
        ]);
    } catch (Throwable $e) {
        // Le journal ne doit jamais empêcher une opération métier.
    }
}

// Compare le solde enregistré de chaque carte au solde recalculé depuis ses mouvements.
// Retourne la liste des écarts (vide si tout est cohérent).
function ecarts_soldes(): array {
    $cartes = db()->query(
        'SELECT c.id, c.num_carte, c.solde, c.archive, e.nom AS enseigne_nom
         FROM cartes c
         JOIN enseignes e ON e.id = c.enseigne_id
         ORDER BY c.id ASC'
    )->fetchAll();

    $ecarts = [];
    foreach ($cartes as $c) {
        $st = db()->prepare('SELECT type, montant FROM mouvements WHERE carte_id = :c ORDER BY created_at ASC, id ASC');
        $st->execute([':c' => $c['id']]);
        $solde = 0.0;
        foreach ($st->fetchAll() as $m) {
            if ($m['type'] === 'creation') {
                $solde = (float)$m['montant'];
            } elseif ($m['type'] === 'recharge') {
                $solde += (float)$m['montant'];
            } else {
                $solde -= (float)$m['montant'];
            }
            if ($solde < 0) {
                $solde = 0.0;
            }
        }
        if (abs($solde - (float)$c['solde']) > 0.005) {
            $ecarts[] = [
                'id' => (int)$c['id'],
                'enseigne' => $c['enseigne_nom'],
                'num' => num_short((string)$c['num_carte']),
                'enregistre' => (float)$c['solde'],
                'calcule' => $solde,
            ];
        }
    }
    return $ecarts;
}

// Nom lisible d'un appareil à partir de l'agent utilisateur
function appareil_lisible(?string $userAgent): string {
    $ua = (string)$userAgent;
    if ($ua === '') {
        return 'Appareil inconnu';
    }
    $systeme = 'Appareil';
    foreach ([
        'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android',
        'Macintosh' => 'Mac', 'Windows' => 'Windows', 'Linux' => 'Linux',
    ] as $motif => $nom) {
        if (stripos($ua, $motif) !== false) {
            $systeme = $nom;
            break;
        }
    }
    $navigateur = '';
    foreach ([
        'Edg' => 'Edge', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome',
        'Firefox' => 'Firefox', 'Safari' => 'Safari',
    ] as $motif => $nom) {
        if (stripos($ua, $motif) !== false) {
            $navigateur = $nom;
            break;
        }
    }
    return $navigateur !== '' ? $systeme . ' · ' . $navigateur : $systeme;
}
