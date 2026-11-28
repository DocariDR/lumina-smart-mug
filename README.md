# Lumina Smart Mug

![Version](https://img.shields.io/badge/version-1.6.0-blue)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%2FMariaDB-4479A1?logo=mysql&logoColor=white)
![FedaPay](https://img.shields.io/badge/FedaPay-sandbox-7A00BF)

Application PHP/MySQL autour d'une landing page produit : newsletter en double opt-in, précommande avec paiement FedaPay (mode test) et interface d'administration. Née d'un projet freeCodeCamp (Responsive Web Design).

![Aperçu](screenshot.png)

[Démo en ligne](https://lumina-smart-mug.kesug.com/)

## Fonctionnalités

- **Newsletter** : double opt-in, désinscription en un clic, honeypot, limitation de débit par adresse.
- **Précommande** : formulaire validé côté serveur, montants calculés en entiers (USD, EUR, XOF) et figés par commande.
- **Paiement FedaPay (sandbox)** : au retour du client, la transaction est relue via l'API et comparée (identifiant, montant, référence) avant de passer la commande à `paid`. Webhook signé (HMAC-SHA256) disponible, non testé sur l'hébergement gratuit qui bloque les appels entrants.
- **Administration** (`/admin/`) : connexion protégée (mot de passe haché, limitation des essais, session à expiration, jeton CSRF), liste des commandes avec recherche et filtre, liste des abonnés, revérification manuelle d'un paiement en attente.
- **Paramètres produit** : nom, prix, frais de port, quantité maximale et taux de change modifiables depuis l'administration, avec historique des modifications. Les commandes existantes ne sont pas affectées.

## Stack

PHP 8.4 (PDO, requêtes préparées), MySQL 8 ou MariaDB 10.5+, PHPMailer 7, cURL et mbstring, HTML5/CSS3, JavaScript vanilla, Apache (`.htaccess`).

## Installation

```bash
git clone https://github.com/DocariDR/lumina-smart-mug.git
cd lumina-smart-mug
composer install
cp config/config.example.php config/config.php
mysql -u UTILISATEUR -p NOM_DE_BASE < db/schema.sql
php -S localhost:8000 -t public
```

Renseigne `config/config.php` (base de données, `ip_salt` d'au moins 32 caractères, produit, taux, `app_url` en HTTPS, clé FedaPay `sk_sandbox_...`). Pour l'administration, génère le hash du mot de passe :

```bash
php -r "echo password_hash('mot-de-passe-long', PASSWORD_DEFAULT), PHP_EOL;"
```

Place-le dans `admin.password_hash`, puis ouvre `http://localhost:8000/admin/login.php`. Avec `'mailer' => 'outbox'`, les e-mails sont écrits dans `storage/outbox/`.

Le paiement exige une adresse de retour HTTPS accessible depuis Internet : utilise un hébergement pour le parcours complet.

**Mise à jour** : chaque version s'installe à neuf. Recrée la base puis réimporte `db/schema.sql` (pas de migrations).

## Déploiement (hébergement mutualisé)

1. Crée une base `utf8mb4` et importe `db/schema.sql`.
2. Utilise `public/` comme racine web ; `src/`, `config/` et `storage/` doivent rester inaccessibles.
3. Sans Composer sur le serveur : `composer install --no-dev --optimize-autoloader` en local, puis envoie `vendor/` **en entier** par FTP (un fichier manquant casse l'envoi d'e-mails).
4. Vérifie PHP 8.4, les extensions cURL et mbstring, et que `config/` et `storage/` répondent 403 ou 404.
5. Derrière un proxy, renseigne `trusted_proxies` ; `log_client_ip` ne sert qu'au diagnostic.

## Sécurité

- Montants recalculés côté serveur ; le statut de l'URL de retour n'est jamais utilisé.
- URL de paiement limitée au domaine FedaPay ; environnement `live` refusé sauf `allow_live` à `true`.
- Adresses IP stockées sous forme de hachage HMAC.
- Secrets dans `config/config.php`, exclu du dépôt.

## Limites

Projet de démonstration : aucun produit n'est livré et aucun vrai paiement n'est pris. En sandbox, seuls des moyens de paiement mobiles sont proposés. Pas d'expédition ni de reçu après paiement.

## Structure

```
lumina-smart-mug/
├── public/        # Racine web : pages, assets, admin/
├── src/           # Admin, Database, Http, Mail, Order, Payment,
│                  # RateLimit, Settings, Subscription
├── db/schema.sql
├── config/config.example.php
├── storage/
├── composer.json
└── README.md
```

## Auteur

Ricardo Dovonou (DocariDR)

[GitHub](https://github.com/DocariDR) / [LinkedIn](https://linkedin.com/in/ricardo-dovonou) / [X](https://x.com/DocariDR) / [Bluesky](https://bsky.app/profile/docaridr.bsky.social) / [Portfolio](https://portfolio-docaridr.vercel.app)