<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
admin_require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method Not Allowed');
}

admin_check_csrf();

$admin = (string) ($_SESSION['admin_username'] ?? 'unknown');

function settings_reset_redirect(string $message): never
{
    header('Location: settings.php?message=' . $message, true, 303);
    exit;
}

try {
    $services = require __DIR__ . '/../../src/admin-service.php';
    $count = $services['product_settings']->reset($admin);
    error_log(sprintf('Lumina admin : paramètres produit réinitialisés par %s (%d surcharge(s)).', $admin, $count));
    settings_reset_redirect('reset');
} catch (Throwable $exception) {
    error_log('Lumina admin : réinitialisation des paramètres impossible : ' . $exception->getMessage());
    settings_reset_redirect('error');
}