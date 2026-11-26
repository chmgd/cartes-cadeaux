# Cartes Cadeaux

Application web (PWA) pour suivre les cartes-cadeaux d'une famille : soldes, historique des paiements, dates de validité, alertes de réapprovisionnement et export CSV.

Écrite en PHP et MySQL, sans dépendance externe. Elle s'installe sur n'importe quel hébergement PHP, à la racine d'un domaine ou dans un sous-dossier.

## Fonctionnalités

- Suivi par enseigne : solde, cartes en cours, cartes terminées, économies réalisées.
- Mouvements : création, rechargement, paiement, ajustement.
- Code-barres des cartes affiché en caisse, avec scan à la caméra quand le navigateur le permet.
- Historique par carte et historique global, avec filtres et export CSV.
- Bilan sur six mois et statistiques par enseigne.
- Alertes de fin de validité et de seuil de réapprovisionnement.
- Comptes séparés, visibilité des cartes par utilisateur.
- Connexion par empreinte (WebAuthn), avec repli par mot de passe.
- Fonctionnement hors ligne partiel : les pages déjà consultées restent lisibles, la saisie d'un paiement exige le réseau.

## Prérequis

- PHP 8.1 ou plus récent, avec PDO MySQL et l'extension OpenSSL (WebAuthn).
- MySQL 5.7+ ou MariaDB 10.3+.
- HTTPS, nécessaire pour l'installation en PWA et pour la connexion par empreinte.
- Un accès aux tâches planifiées (cron) pour les rappels par mail et les sauvegardes, facultatif.

## Installation

1. Placer le contenu de `webroot/` dans le dossier public du site (racine du domaine ou sous-dossier).
2. Créer à côté du dossier public un dossier `config-cartes/`, y copier `config-exemple.php` en `config.php`, puis renseigner les identifiants de la base, `BASE_URL`, les adresses mail et le contact.
3. Protéger le fichier de configuration : permissions `600`, hors du dossier public.
4. Importer `install.sql` dans la base de données.
5. Ouvrir `installer.php` dans le navigateur et suivre les étapes. L'installateur crée le premier compte et ferme les inscriptions publiques.
6. Facultatif : installer les tâches planifiées de sauvegarde, de rappel de validité et de bilan mensuel.

L'arborescence attendue sur le serveur :

```
config-cartes/
└── config.php          (hors webroot)
webroot/
├── index.php
├── install.sql
└── ...
```

Le chemin du fichier de configuration est calculé depuis `webroot/includes/db.php`. Si l'arborescence diffère, adapter le `require_once` dans ce fichier.

## Configuration

Toutes les valeurs propres à une installation vivent dans `config-cartes/config.php` :

| Constante | Rôle |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Connexion MySQL |
| `BASE_URL` | URL publique complète, sans barre oblique finale |
| `MAIL_FROM`, `MAIL_FROM_NAME` | Expéditeur des mails |
| `MAIL_TO` | Destinataire des mails des cartes communes, vide pour désactiver |
| `CONTACT_EMAIL` | Adresse affichée dans la politique de confidentialité |
| `SAUVEGARDES_DIR`, `LOG_SAUVEGARDE`, `LOG_VALIDITE` | Chemins des sauvegardes et journaux, facultatifs |

## Sécurité

- Inscriptions publiques fermées après l'installation.
- Protection CSRF sur les formulaires.
- Limitation des tentatives de connexion.
- Sessions de soixante jours, fermeture individuelle des appareils depuis « Mon compte ».
- Verrouillage automatique après quinze minutes d'inactivité.
- En-têtes HTTP de sécurité dans `.htaccess` (nosniff, SAMEORIGIN, HSTS, Permissions-Policy).

## Structure du dépôt

- `webroot/` : le code de l'application à déployer.
- `config-cartes/config-exemple.php` : modèle de configuration.
- `tests/` : scripts de mise au point du code-barres et du scan.
- `make_icons.py` : génération des icônes de la PWA.

## Licence

MIT. Voir `LICENSE`.
