-- Connexion par empreinte (WebAuthn) : table des clés.
-- Idempotent : sans effet si la table existe déjà.
-- À coller dans phpMyAdmin, base sc2chmgd_sc2chmgd_cartes.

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
