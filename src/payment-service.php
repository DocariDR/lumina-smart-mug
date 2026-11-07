<?php
declare(strict_types=1);

use Lumina\Database\Connection;
use Lumina\Order\OrderRepository;
use Lumina\Payment\FedaPayClient;
use Lumina\Payment\PaymentVerificationService;

require_once __DIR__ . '/bootstrap.php';

$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    throw new RuntimeException('config/config.php introuvable.');
}
$config = require $configFile;
$pdo = Connection::create($config['db'] ?? []);
return new PaymentVerificationService(
    new OrderRepository($pdo),
    new FedaPayClient($config['fedapay'] ?? []),
);