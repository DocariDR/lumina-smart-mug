<?php
declare(strict_types=1);

use Lumina\Admin\AdminAuthenticator;
use Lumina\Admin\OrderAdminRepository;
use Lumina\Admin\SubscriberAdminRepository;
use Lumina\Database\Connection;
use Lumina\RateLimit\RateLimiter;
use Lumina\Settings\ProductSettings;

require_once __DIR__ . '/bootstrap.php';
$configFile = __DIR__ . '/../config/config.php';

if (!is_file($configFile)) {
    throw new RuntimeException('config/config.php introuvable.');
}
$config = require $configFile;
$pdo = Connection::create($config['db'] ?? []);

return [
    'auth' => new AdminAuthenticator(
        (string) ($config['admin']['username'] ?? ''),
        (string) ($config['admin']['password_hash'] ?? ''),
    ),
    'orders' => new OrderAdminRepository($pdo),
    'subscribers' => new SubscriberAdminRepository($pdo),
    'product_settings' => new ProductSettings($pdo, $config),
    'rate_limiter' => new RateLimiter($pdo, (string) ($config['ip_salt'] ?? '')),
    'config' => $config,
];