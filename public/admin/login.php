<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
if (admin_is_authenticated()) {
    header('Location: index.php', true, 303);
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_check_csrf();
    try {
        $services = require __DIR__ . '/../../src/admin-service.php';
        $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $clientIp = Lumina\Http\ClientIp::resolve(
            $_SERVER,
            $services['config']['trusted_proxies'] ?? [],
        );
        if (!$services['rate_limiter']->allow('admin_login', $clientIp, 5, 15)) {
            $error = 'Trop de tentatives. Réessayez dans quelques minutes.';
        } elseif ($services['auth']->verify($username, $password)) {
            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['admin_username'] = trim($username);
            $_SESSION['admin_last_activity'] = time();
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
            header('Location: index.php', true, 303);
            exit;
        } else {
            $error = 'Identifiants invalides.';
        }
    } catch (Throwable $exception) {
        error_log('Lumina admin : connexion impossible : ' . $exception->getMessage());
        $error = 'Le compte administrateur n’est pas configuré.';
    }
}
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Connexion administrateur | Lumina</title>
    <link rel="stylesheet" href="admin.css" />
</head>
<body class="admin-body">
    <main class="admin-login">
        <p class="admin-kicker">Lumina Smart Mug V5</p>
        <h1>Administration</h1>
        <?php if ($error !== ''): ?><p class="admin-alert" role="alert"><?= admin_e($error) ?></p><?php endif; ?>
        <form method="post" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['admin_csrf']) ?>" />
            <label for="username">Identifiant</label>
            <input id="username" name="username" type="text" autocomplete="username" required autofocus />
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required />
            <button type="submit">Se connecter</button>
        </form>
    </main>
</body>
</html>