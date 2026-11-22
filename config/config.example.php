<?php

// Copier ce fichier en config/config.php et renseigner les valeurs.
// config/config.php ne doit jamais être versionné ni publié.

return [
    // URL publique du site, sans slash final (utilisée dans les liens des emails)
    'app_url' => 'https://www.example.com',

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'lumina',
        'user' => 'lumina_user',
        'password' => 'change-me',
    ],

    // Clé secrète longue et aléatoire, utilisée pour pseudonymiser les adresses IP
    'ip_salt' => 'replace-with-a-long-random-string',

    // Adresses IP des proxies ou load balancers placés devant le site (vide si le serveur est exposé directement).
    // Seules ces adresses peuvent fournir X-Forwarded-For. Sans proxy, laisser vide.
    'trusted_proxies' => [],

    // Diagnostic uniquement : écrit dans le journal l'adresse IP vue lors d'un refus de limitation de débit.
    // Laisser à false en production : les adresses sont sinon conservées en clair dans les journaux.
    'log_client_ip' => false,

    // Valeurs PAR DÉFAUT de la précommande. Montants en centimes, en USD. Livraison aux États-Unis uniquement.
    // Ces valeurs peuvent être remplacées depuis l'administration (table product_settings).
    // « Réinitialiser » dans l'administration restaure ces défauts.
    'product' => [
        'name' => 'Lumina Mug Gen',
        'unit_price_cents' => 9900,
        'shipping_cents' => 0,
        'currency' => 'USD',
        'max_quantity' => 5,
    ],
    // Taux USD vers EUR en millionièmes, sans flottant : 920000 = 0,920000.
    // Ce taux est figé dans chaque commande. Le taux EUR/XOF est 655,957.
    'fx' => [
        'usd_to_eur_rate_scaled' => 920000,
        'rate_at' => '2026-11-02 00:00:00',
    ],

    // La clé secrète FedaPay reste uniquement dans ce fichier, jamais dans le dépôt ni dans le code publié.
    'fedapay' => [
        'environment' => 'sandbox',
        // Passer à true uniquement après validation des mentions légales et des tests en sandbox.
        'allow_live' => false,
        'api_key' => 'REPLACE_WITH_SANDBOX_SECRET_KEY', // sk_sandbox_… en sandbox, sk_live_… en live
        'timeout' => 20,
    ],
    // Secret propre à l'endpoint configuré dans le tableau de bord FedaPay.
    'fedapay_webhook' => [
        'secret' => 'REPLACE_WITH_FEDAPAY_WEBHOOK_SECRET',
        'tolerance' => 300,
    ],

    // Hash du mot de passe administrateur : générer avec password_hash('mot-de-passe-long', PASSWORD_DEFAULT).
    // Ne jamais mettre le mot de passe en clair dans ce fichier.
    'admin' => [
        'username' => 'admin',
        'password_hash' => 'REPLACE_WITH_PASSWORD_HASH',
    ],

    // 'outbox' : les emails sont écrits dans storage/outbox/ (développement uniquement).
    // 'smtp'   : envoi réel via un fournisseur SMTP (production). Ne pas utiliser le sandbox Mailtrap en production.
    'mailer' => 'outbox',
    'mail' => [
        'host' => 'sandbox.smtp.mailtrap.io',
        'port' => 587,
        'username' => 'TON_USERNAME_MAILTRAP',
        'password' => 'TON_NOUVEAU_MOT_DE_PASSE',
        'encryption' => 'tls',
        // Adresses d'exemple : remplacer par celles de votre domaine (authentifié en SPF/DKIM).
        'from_email' => 'contact@votre-domaine.tld',
        'from_name' => 'Lumina Smart Mug',
        // Adresse qui reçoit les réponses des abonnés (ne pas utiliser une adresse « no-reply »).
        'reply_to' => 'reponses@votre-domaine.tld',
    ],
];