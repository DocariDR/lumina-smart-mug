<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';
start_secure_session();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

const ADMIN_IDLE_TIMEOUT = 1800;
$adminNow = time();
if (
    ($_SESSION['admin_authenticated'] ?? false) === true
    && is_int($_SESSION['admin_last_activity'] ?? null)
    && ($adminNow - $_SESSION['admin_last_activity']) > ADMIN_IDLE_TIMEOUT
) {
    $_SESSION = [];
    session_regenerate_id(true);
}
if (($_SESSION['admin_authenticated'] ?? false) === true) {
    $_SESSION['admin_last_activity'] = $adminNow;
}
if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}
/** Nom du produit affiché dans l'administration : valeur effective, défaut de config en repli. */
function admin_product_name(): string
{
    $configFile = __DIR__ . '/../../config/config.php';
    $config = is_file($configFile) ? require $configFile : [];
    return \Lumina\Settings\ProductSettings::forPublicSite($config)['product']['name'];
}
function admin_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function admin_is_authenticated(): bool
{
    return ($_SESSION['admin_authenticated'] ?? false) === true
        && is_string($_SESSION['admin_username'] ?? null);
}
function admin_require_auth(): void
{
    if (!admin_is_authenticated()) {
        header('Location: login.php', true, 303);
        exit;
    }
}
function admin_check_csrf(): void
{
    $posted = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $stored = is_string($_SESSION['admin_csrf'] ?? null) ? $_SESSION['admin_csrf'] : '';
    if ($stored === '' || $posted === '' || !hash_equals($stored, $posted)) {
        http_response_code(400);
        exit('Invalid request.');
    }
}