-- ============================================================
-- Mise à jour de sécurité + biométrie - À exécuter dans phpMyAdmin
-- (base en ligne : sc2chmgd_sc2chmgd_cartes)
-- ============================================================

-- 1. Anti force-brute : table des tentatives de connexion
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip (ip, success, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Empreintes WebAuthn
CREATE TABLE IF NOT EXISTS webauthn_keys (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  credential_id VARCHAR(500) NOT NULL,
  public_key TEXT NOT NULL,
  sign_count INT NOT NULL DEFAULT 0,
  label VARCHAR(100) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_used DATETIME DEFAULT NULL,
  UNIQUE KEY uq_user_cred (user_id, credential_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Colonne "bio_required" sur users (1 = empreinte exigée pour le code-barres)
ALTER TABLE users ADD COLUMN bio_required TINYINT(1) NOT NULL DEFAULT 1;

-- 4. Fermer les inscriptions publiques (seuls les comptes créés par l'admin existent)
INSERT INTO settings (cle, valeur) VALUES ('inscriptions_ouvertes', '0')
  ON DUPLICATE KEY UPDATE valeur = '0';