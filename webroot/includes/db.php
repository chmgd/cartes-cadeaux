<?php
// Connexion à la base MySQL
// config.php est placé HORS du webroot (sécurité)
require_once __DIR__ . '/../../../config-cartes/config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

// Vérifie l'interrupteur global d'urgence
function site_ouvert(): bool {
    $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
    $st->execute([':c' => 'site_ouvert']);
    $v = $st->fetchColumn();
    return $v === null || $v === '1';
}

// Vérifie si les nouvelles inscriptions sont autorisées
function inscriptions_ouvertes(): bool {
    $st = db()->prepare('SELECT valeur FROM settings WHERE cle = :c');
    $st->execute([':c' => 'inscriptions_ouvertes']);
    $v = $st->fetchColumn();
    return $v === null || $v === '1';
}

// Démarre la session utilisateur
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('CARTES_SESS');
        session_set_cookie_params([
            'lifetime' => 60 * 60 * 24 * 60, // 60 jours
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Récupère l'utilisateur connecté (via token de session en DB), ou null
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['token'])) {
        return null;
    }
    $hash = hash('sha256', $_SESSION['token']);
    $st = db()->prepare(
        'SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.token_hash = :t AND s.expires_at > NOW() AND u.active = 1'
    );
    $st->execute([':t' => $hash]);
    $user = $st->fetch();
    if ($user === false) {
        unset($_SESSION['token']);
        return null;
    }

    // Verrouillage après quinze minutes d'inactivité (sauf page de déverrouillage)
    if (!defined('SANS_VERROU')) {
        $maintenant = time();
        if (empty($_SESSION['derniere_activite'])) {
            $_SESSION['derniere_activite'] = $maintenant;
        }
        if (!empty($_SESSION['verrouille']) || ($maintenant - (int)$_SESSION['derniere_activite']) > 900) {
            $_SESSION['verrouille'] = true;
            if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'verrou.php') {
                header('Location: verrou.php');
                exit;
            }
        }
        $_SESSION['derniere_activite'] = $maintenant;
    }

    // Trace de la dernière activité, sans écrire à chaque requête
    $maj = db()->prepare(
        'UPDATE sessions SET last_seen_at = NOW()
         WHERE token_hash = :t
           AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 10 MINUTE)'
    );
    $maj->execute([':t' => $hash]);

    return $user;
}

// Supprime en base la session courante (appelé à la déconnexion)
function fermer_session_courante(): void {
    start_session();
    if (!empty($_SESSION['token'])) {
        $st = db()->prepare('DELETE FROM sessions WHERE token_hash = :t');
        $st->execute([':t' => hash('sha256', (string)$_SESSION['token'])]);
    }
}

// Purge les sessions expirées (appelé à chaque connexion réussie)
function nettoyer_sessions_expirees(): void {
    try {
        db()->exec('DELETE FROM sessions WHERE expires_at <= NOW()');
        db()->exec('DELETE FROM sessions WHERE COALESCE(last_seen_at, created_at) < NOW() - INTERVAL 60 DAY');
    } catch (Throwable $e) {
    }
}

// ============================================================
// Protection CSRF : un jeton unique par session, exigé sur tout POST
// ============================================================

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

// À appeler en début de traitement de chaque POST.
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $sent = $_POST['csrf_token'] ?? '';
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Session expirée ou requête invalide. Rechargez la page et réessayez.');
    }
}

// ============================================================
// Anti force-brute : verrouillage après 5 échecs sur 15 minutes (par IP)
// ============================================================

function tenter_login_verrouille(string $ip): bool {
    $st = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip = :i AND success = 0 AND attempted_at > NOW() - INTERVAL 15 MINUTE'
    );
    $st->execute([':i' => $ip]);
    return (int)$st->fetchColumn() >= 5;
}

function enregistrer_tentative(string $email, string $ip, bool $success): void {
    $st = db()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (:e,:i,:s)');
    $st->execute([':e' => $email, ':i' => $ip, ':s' => $success ? 1 : 0]);
}

function nettoyer_tentatives(string $ip): void {
    $st = db()->prepare('DELETE FROM login_attempts WHERE ip = :i');
    $st->execute([':i' => $ip]);
}