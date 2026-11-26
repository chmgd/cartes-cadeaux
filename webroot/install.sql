-- ============================================================
-- PWA Cartes Cadeaux - Structure MySQL + données de départ
-- À exécuter dans phpMyAdmin (o2switch) ou MySQL
-- ============================================================

-- Utilisateurs (famille + accès individuels)
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  prenom VARCHAR(100) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  active TINYINT(1) NOT NULL DEFAULT 1,   -- 0 = inactif
  bio_required TINYINT(1) NOT NULL DEFAULT 1, -- 1 = exiger l'empreinte avant d'afficher un code-barres
  confirm_token VARCHAR(64) DEFAULT NULL,
  confirm_expires DATETIME DEFAULT NULL,
  reset_token VARCHAR(64) DEFAULT NULL,
  reset_expires DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Enseignes (avec logo via favicon du site)
CREATE TABLE IF NOT EXISTS enseignes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(150) NOT NULL UNIQUE,
  logo_url VARCHAR(255) DEFAULT NULL,
  site_url VARCHAR(255) DEFAULT NULL,
  seuil_reapro DECIMAL(10,2) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cartes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enseigne_id INT NOT NULL,
  num_carte VARCHAR(100) NOT NULL,
  code_pin VARCHAR(20) DEFAULT NULL,
  code_barres VARCHAR(255) DEFAULT NULL,
  valeur_faciale DECIMAL(10,2) NOT NULL,
  prix_achat DECIMAL(10,2) NOT NULL,
  solde DECIMAL(10,2) NOT NULL,
  date_achat DATE DEFAULT NULL,
  fin_validite DATE DEFAULT NULL,
  alerte_validite_envoyee DATE DEFAULT NULL,
  type ENUM('commun','personnel') NOT NULL DEFAULT 'commun',
  owner_user_id INT DEFAULT NULL,
  archive TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (enseigne_id) REFERENCES enseignes(id) ON DELETE RESTRICT,
  FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mouvements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  carte_id INT NOT NULL,
  user_id INT NOT NULL,
  type ENUM('debit','recharge','creation') NOT NULL,
  montant DECIMAL(10,2) NOT NULL,
  solde_apres DECIMAL(10,2) NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (carte_id) REFERENCES cartes(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sauvegardes avant suppression définitive d'une carte
CREATE TABLE IF NOT EXISTS cartes_supprimees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  carte_id INT NOT NULL,
  donnees TEXT NOT NULL,
  supprimee_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mouvements_supprimes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  carte_id INT NOT NULL,
  donnees TEXT NOT NULL,
  supprime_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS journal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT DEFAULT NULL,
  action VARCHAR(40) NOT NULL,
  cible_type VARCHAR(20) NOT NULL,
  cible_id INT DEFAULT NULL,
  details VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  cle VARCHAR(50) PRIMARY KEY,
  valeur VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Préférences utilisateur : enseignes taggées "active" (épinglées)
CREATE TABLE IF NOT EXISTS user_enseignes (
  user_id INT NOT NULL,
  enseigne_id INT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, enseigne_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (enseigne_id) REFERENCES enseignes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tentatives de connexion (anti force-brute : 5 échecs max sur 15 min par IP)
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip (ip, success, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Empreintes WebAuthn (une par téléphone et par utilisateur)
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

INSERT INTO settings (cle, valeur) VALUES ('seuil_reapro', '50')
  ON DUPLICATE KEY UPDATE cle = cle;
INSERT INTO settings (cle, valeur) VALUES ('inscriptions_ouvertes', '0')
  ON DUPLICATE KEY UPDATE cle = cle;
INSERT INTO settings (cle, valeur) VALUES ('site_ouvert', '1')
  ON DUPLICATE KEY UPDATE cle = cle;

INSERT IGNORE INTO enseignes (nom, site_url) VALUES
('Super U', 'https://www.supermarchesuperu.fr'),
('Auchan', 'https://www.auchan.fr'),
('Intermarché', 'https://www.intermarche.com'),
('Carrefour', 'https://www.carrefour.fr'),
('FNAC-Darty', 'https://www.fnac.com'),
('Leclerc', 'https://www.e.leclerc'),
('Leroy-Merlin', 'https://www.leroymerlin.fr'),
('Cultura', 'https://www.cultura.com'),
('Castorama', 'https://www.castorama.fr'),
('H&M', 'https://www.hm.com'),
('Monoprix', 'https://www.monoprix.fr'),
('Cdiscount', 'https://www.cdiscount.com'),
('Conforama', 'https://www.conforama.fr'),
('Bonobo', 'https://www.bonoboplanet.com'),
('Apple', 'https://www.apple.com'),
('Etam', 'https://www.etam.com'),
('Galeries Lafayette', 'https://www.galerieslafayette.com'),
('Bricomarché', 'https://www.bricomarche.com'),
('Mondial tissus', 'https://www.mondialtissus.fr'),
('Recyclivre', 'https://www.recyclivre.com'),
('Flixbus', 'https://www.flixbus.fr'),
('Jules', 'https://www.jules.com'),
('Nature & Découvertes', 'https://www.natureetdecouvertes.com'),
('C&A', 'https://www.c-and-a.com'),
('Promod', 'https://www.promod.fr'),
('Naturalia', 'https://www.naturalia.fr'),
('Truffaut', 'https://www.truffaut.com'),
('La Redoute', 'https://www.laredoute.fr'),
('Eram', 'https://www.eram.fr'),
('Netto', 'https://www.netto.fr');
