<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';

use Lumina\Settings\ProductSettingsValidationException;
admin_require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method Not Allowed');
}

admin_check_csrf();


// Saisie conservée telle quelle pour réafficher le formulaire en cas d'erreur.
$input = [
    'name' => is_string($_POST['name'] ?? null) ? $_POST['name'] : '',
    'unit_price' => is_string($_POST['unit_price'] ?? null) ? $_POST['unit_price'] : '',
    'shipping' => is_string($_POST['shipping'] ?? null) ? $_POST['shipping'] : '',
    'max_quantity' => is_string($_POST['max_quantity'] ?? null) ? $_POST['max_quantity'] : '',
    'fx_rate' => is_string($_POST['fx_rate'] ?? null) ? $_POST['fx_rate'] : '',
];
$admin = (string) ($_SESSION['admin_username'] ?? 'unknown');

function settings_redirect(string $message): never
{
    header('Location: settings.php?message=' . $message, true, 303);
    exit;
}

try {
    $services = require __DIR__ . '/../../src/admin-service.php';
    $services['product_settings']->save($input, $admin);
    error_log(sprintf('Lumina admin : paramètres produit modifiés par %s.', $admin));
    unset($_SESSION['settings_old'], $_SESSION['settings_errors']);
    settings_redirect('saved');
} catch (ProductSettingsValidationException $exception) {
    $_SESSION['settings_errors'] = $exception->fields;
    $_SESSION['settings_old'] = $input;
    settings_redirect('invalid');
} catch (Throwable $exception) {
    error_log('Lumina admin : enregistrement des paramètres impossible : ' . $exception->getMessage());
    settings_redirect('error');
}