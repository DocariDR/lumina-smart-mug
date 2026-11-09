<?php

declare(strict_types=1);

use Lumina\Database\Connection;
use Lumina\Http\ClientIp;
use Lumina\RateLimit\RateLimiter;
use Lumina\Subscription\SubscribeOutcome;

/** @var \Lumina\Subscription\SubscriptionService $subscriptions */
$subscriptions = require __DIR__ . '/../src/services.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

// Honeypot : un champ caché que les humains ne remplissent pas.
// Un robot qui le remplit reçoit une réponse de succès sans que rien ne soit enregistré.
if (($_POST['website'] ?? '') !== '') {
    redirect_home(SubscribeOutcome::CheckEmail->value);
}

$rawEmail = $_POST['email'] ?? '';
$consent = ($_POST['consent'] ?? '') === '1';

try {
    $config = require __DIR__ . '/../config/config.php';
    $ip = ClientIp::resolve($_SERVER, $config['trusted_proxies'] ?? []);

    // Limitation de débit : 5 demandes par adresse et par heure, pour éviter l'envoi massif d'e-mails de confirmation.
    $limiter = new RateLimiter(Connection::create($config['db']), $config['ip_salt']);
    if (!$limiter->allow('subscribe', $ip, 5, 60)) {
        if (!empty($config['log_client_ip'])) {
            error_log(sprintf(
                'Lumina : limite d\'inscription atteinte, IP vue %s (REMOTE_ADDR=%s, X-Forwarded-For=%s)',
                $ip,
                $_SERVER['REMOTE_ADDR'] ?? '-',
                $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '-',
            ));
        }
        redirect_home('rate-limited');
    }
} catch (Throwable $exception) {
    // Table rate_limits absente ou base indisponible : l'inscription ne doit pas planter en erreur 500.
    error_log('Lumina : limitation de débit inscription indisponible : ' . $exception->getMessage());
    redirect_home('error');
}

$outcome = $subscriptions->subscribe(
    is_string($rawEmail) ? $rawEmail : '',
    $consent,
    $ip,
);

redirect_home($outcome->value);