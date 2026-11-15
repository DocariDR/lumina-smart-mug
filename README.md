# Lumina Smart Mug

![Status](https://img.shields.io/badge/version-V1.5.0-blue)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%2FMariaDB-4479A1?logo=mysql&logoColor=white)
![PHPMailer](https://img.shields.io/badge/PHPMailer-SMTP-777BB4)
![FedaPay](https://img.shields.io/badge/FedaPay-sandbox-7A00BF)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)

Landing page du produit Lumina Smart Mug : newsletter avec double opt-in et désinscription en un clic, tunnel de précommande avec paiement FedaPay en mode test vérifié par l'API, pages légales de démonstration. Né d'un projet freeCodeCamp (Responsive Web Design).

![Aperçu du projet](screenshot.png)

## Où en est le projet (V1.5.0)

- **Paiement vérifié par l'API FedaPay (mode test)** : au retour du client, `payment-return.php` relit la transaction chez FedaPay, compare l'identifiant, le montant XOF figé et la référence de commande, puis seulement passe la commande à `paid`. Le statut présent dans l'URL n'est jamais utilisé. Testé en sandbox : paiement réussi, commande `paid` en base.
- **Création en deux temps** : la transaction est créée et son identifiant enregistré dans la commande avant de demander l'URL de paiement. Si la suite échoue, un paiement approuvé reste rapprochable.
- **Abandon et paiement tardif** : si le client revient en fermant la page de paiement (transaction encore en attente), la commande passe en `failed`. Si FedaPay approuve ensuite cette même transaction, elle passe quand même en `paid`. Aucune tentative n'est annulée automatiquement.
- **Webhook** (`fedapay-webhook.php`) : signature HMAC-SHA256 avec horodatage vérifiée sur le corps brut, puis même contrôle par l'API. Réponses : 400 pour une signature ou un contenu invalide, 503 pour une panne temporaire (FedaPay réessaiera), 200 pour une erreur définitive journalisée. L'hébergement gratuit bloque les appels entrants : le webhook n'est pas testé ici, et le retour client reste la voie principale.
- **Garde-fou production** : un environnement `live` est refusé tant que `allow_live` n'est pas explicitement à `true`.
- **Pages légales de démonstration** : `legal.html`, `terms.html` et `privacy.html` disent clairement qu'aucun produit n'est livré et qu'aucun vrai paiement n'est pris. Le bouton de la page d'accueil annonce un flux de paiement de démonstration.
- **Limites assumées** : pas d'expédition ni de reçu envoyé après paiement ; une commande dont le client ne revient jamais reste `pending` ; en sandbox, seuls des moyens de paiement mobiles sont proposés (pas de carte bancaire), alors que la livraison est limitée aux États-Unis. Les cartes dépendent de la couverture géographique du compte FedaPay, à demander avant tout usage réel.
- **Acquis des versions précédentes** : livraison aux États-Unis uniquement, prix et montant XOF recalculés côté serveur (arrondi au supérieur, figés par commande), jeton CSRF à usage unique, honeypot, erreurs de formulaire accessibles champ par champ, newsletter en double opt-in avec désinscription en un clic.

## Ce que j'ai mis en pratique

- Intégration d'une API de paiement sans SDK : client cURL natif (`FedaPayClient`), appels JSON authentifiés, délais d'attente, redirections désactivées, erreurs transformées en exception dédiée et journalisées sans jamais écrire la clé secrète.
- Lecture défensive des réponses d'API : chemins explicites plutôt qu'une recherche récursive, pour ne pas prendre l'identifiant du client pour celui de la transaction.
- Ne jamais faire confiance au navigateur : montants recalculés côté serveur, statut de l'URL de retour ignoré, URL de paiement limitée au domaine du prestataire.
- Intégrité des données : annulation de l'ancienne tentative et création de la nouvelle dans une seule transaction SQL, avec `rollBack` en cas d'erreur, et contraintes `CHECK` en base.
- Arithmétique monétaire en entiers : centimes, taux mis à l'échelle, arrondi au supérieur, même formule en PHP et en JavaScript (`BigInt`) pour l'affichage en direct du total.
- Protection du formulaire : jeton CSRF à usage unique, honeypot, Post/Redirect/Get avec saisie et erreurs gardées en session et lues une seule fois.
- Validation qui remonte toutes les erreurs d'un coup (`OrderValidationException`), reliées aux champs pour les lecteurs d'écran.
- Séparation interface / implémentation (`OrderStore` / `OrderRepository`) derrière le service de commande.
- Cycle de vie d'un abonné avec deux jetons, dépendance Composer (PHPMailer) derrière `MailerInterface`, `Throwable` capturé à la frontière du service avec journalisation côté serveur.

## Démo

[Voir la démo en ligne](https://lumina-smart-mug.kesug.com/)

## Stack technique

- PHP 8.4
- MySQL 8 ou MariaDB 10.5+ (PDO, requêtes préparées)
- PHPMailer 7 (installé avec Composer)
- Extensions PHP cURL (API FedaPay) et mbstring ; compte FedaPay sandbox pour les essais
- HTML5 / CSS3
- JavaScript (vanilla, sans dépendance)
- Apache (`.htaccess`) pour les en-têtes de sécurité et la protection des dossiers sensibles

## Installation locale

```bash
git clone https://github.com/DocariDR/lumina-smart-mug.git
cd lumina-smart-mug
composer install
cp config/config.example.php config/config.php
```

Renseigne dans `config/config.php` tes identifiants de base de données locale, un `ip_salt` d'au moins 32 caractères (par exemple `openssl rand -hex 32`), le bloc `product` (prix en centimes USD, quantité maximale) et le bloc `fx` (taux USD vers EUR en millionièmes, avec sa date), `app_url` (adresse HTTPS publique du site) le bloc `fedapay` (environnement `sandbox`, `allow_live` à `false` et clé secrète `sk_sandbox_...` de ton compte de test) et, si tu veux essayer le webhook, le bloc `fedapay_webhook` (secret propre à l'endpoint, donné par le tableau de bord FedaPay), puis importe le schéma :

```bash
mysql -u UTILISATEUR -p NOM_DE_BASE < db/schema.sql
php -S localhost:8000 -t public
```

Ouvre ensuite `http://localhost:8000`. Avec `'mailer' => 'outbox'`, les emails atterrissent dans `storage/outbox/` : les liens de confirmation et de désinscription s'y trouvent. Pour un vrai envoi, passe à `'mailer' => 'smtp'` et renseigne le bloc `mail` (hôte, port, identifiants, adresse d'expédition). La précommande est disponible sur `http://localhost:8000/order.php`.

Le paiement a besoin d'une adresse de retour en HTTPS accessible depuis Internet : sur `localhost`, le formulaire s'arrête sur le message d'erreur de paiement. Pour tester le parcours complet, utilise un hébergement en HTTPS.

### Mettre à jour le projet

Chaque version se réinstalle à neuf : recrée la base (ou supprime les anciennes tables), puis importe `db/schema.sql`. Le fichier utilise `CREATE TABLE IF NOT EXISTS` : sur une base qui a déjà une ancienne table `orders`, il n'ajoute pas les nouvelles colonnes. Il n'y a pas de migrations, donc les commandes et abonnés de test sont perdus à chaque réinstallation.

### Déploiement sur hébergement mutualisé

1. Crée une base `utf8mb4` et un utilisateur dédié, puis importe `db/schema.sql`.
2. Pointe le domaine vers le dossier `public/` comme racine web (ou utilise la redirection `htdocs/.htaccess` si l'hébergeur l'impose), avec `src/`, `config/` et `storage/` hors de portée du web.
3. Sans accès à Composer sur le serveur : lance `composer install --no-dev --optimize-autoloader` en local, puis envoie tout le dossier `vendor/` par FTP et vérifie qu'il est complet (`vendor/autoload.php`) avant de passer en mode `smtp`.
4. Vérifie que la version PHP active du domaine est 8.4, que les extensions cURL et mbstring sont activées et que les appels sortants HTTPS vers `sandbox-api.fedapay.com` passent, puis que `config/` et `storage/` répondent 403 ou 404 depuis le navigateur.
5. Renseigne `app_url` et la clé du bloc `fedapay` dans le `config/config.php` du serveur. Derrière un proxy, renseigne `trusted_proxies` ; pour savoir quelle adresse le serveur voit, mets temporairement `log_client_ip` à `true`, puis remets-le à `false` (les adresses seraient sinon écrites en clair dans les journaux).
6. Pour déclarer le webhook dans FedaPay, l'adresse est `https://ton-domaine/fedapay-webhook.php`. Un hébergement qui bloque les appels entrants ne le recevra pas : le retour du client suffit alors à confirmer le paiement.
7. Pour un usage réel, il faudrait un compte FedaPay activé, une clé `sk_live_`, `allow_live` à `true` et des pages légales complétées avec l'identité de l'exploitant : ce n'est pas le cas de cette démonstration.
## Structure des fichiers

```
lumina-smart-mug/
├── public/                         # Racine web : seul dossier exposé
│   ├── index.html
│   ├── order.php                   # Formulaire de précommande
│   ├── create-order.php            # Validation, enregistrement, redirection FedaPay
│   ├── payment-return.php          # Retour client : vérification par l'API
│   ├── fedapay-webhook.php         # Réception des événements FedaPay
│   ├── legal.html
│   ├── terms.html
│   ├── privacy.html
│   ├── subscribe.php
│   ├── confirm.php
│   ├── unsubscribe.php
│   ├── .htaccess
│   └── assets/
│       ├── css/
│       │   ├── styles.css
│       │   ├── v3-overrides.css
│       │   └── order.css
│       └── js/
│           ├── form.js
│           └── order.js            # Total USD et XOF en direct
├── src/
│   ├── bootstrap.php                # Autoload, session sécurisée, fonctions communes
│   ├── services.php                 # Câblage newsletter
│   ├── order-service.php            # Câblage précommande
│   ├── payment-service.php          # Câblage vérification des paiements
│   ├── Database/
│   │   ├── Connection.php
│   │   └── DuplicateKeyException.php
│   ├── Http/
│   │   └── ClientIp.php             # Adresse du client, proxies de confiance
│   ├── Mail/
│   │   ├── MailerInterface.php
│   │   ├── OutboxMailer.php
│   │   └── SmtpMailer.php
│   ├── Order/
│   │   ├── CurrencyConverter.php
│   │   ├── OrderStore.php
│   │   ├── OrderRepository.php
│   │   ├── OrderService.php
│   │   ├── OrderValidationException.php
│   │   └── UsStates.php
│   ├── Payment/
│   │   ├── FedaPayClient.php        # Client cURL de l'API FedaPay
│   │   ├── FedaPayException.php
│   │   ├── FedaPayTransientException.php
│   │   ├── FedaPayWebhookVerifier.php
│   │   └── PaymentVerificationService.php
│   ├── RateLimit/
│   │   └── RateLimiter.php
│   └── Subscription/
│       ├── EmailValidator.php
│       ├── SubscribeOutcome.php
│       ├── ConfirmOutcome.php
│       ├── UnsubscribeOutcome.php
│       ├── SubscriberStore.php
│       ├── SubscriberRepository.php
│       └── SubscriptionService.php
├── db/
│   └── schema.sql
├── config/
│   ├── config.example.php
│   └── .htaccess
├── storage/
│   └── .htaccess
├── composer.json
├── composer.lock
├── .gitignore
└── README.md
```

## Auteur

Ricardo Dovonou (DocariDR)

- GitHub : [github.com/DocariDR](https://github.com/DocariDR)
- LinkedIn : [linkedin.com/in/ricardo-dovonou](https://linkedin.com/in/ricardo-dovonou)
- X : [x.com/DocariDR](https://x.com/DocariDR)
- Bluesky : [bsky.app/profile/docaridr.bsky.social](https://bsky.app/profile/docaridr.bsky.social)
- Portfolio : [portfolio-docaridr.vercel.app](https://portfolio-docaridr.vercel.app)