<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
admin_require_auth();

$search = is_string($_GET['reference'] ?? null) ? $_GET['reference'] : '';
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = $page === false ? 1 : $page;
// Taille de page commune aux listes de commandes et d'abonnés.
const ADMIN_PER_PAGE = 10;
$subsPage = filter_var($_GET['subs_page'] ?? 1, FILTER_VALIDATE_INT);
$subsPage = $subsPage === false ? 1 : $subsPage;
$error = '';
$subsError = '';
$recheckMessages = [
    'paid' => ['success', 'La commande a été marquée comme payée après vérification FedaPay.'],
    'failed' => ['success', 'La commande a été marquée comme échouée après vérification FedaPay.'],
    'still-pending' => ['info', 'FedaPay indique que la transaction est toujours en attente.'],
    'not-applied' => ['info', 'Le paiement est approuvé, mais le statut local n’a pas été modifié. Vérification manuelle requise.'],
    'unknown-status' => ['info', 'FedaPay a retourné un statut non traité automatiquement.'],
    'rate-limited' => ['error', 'Trop de revérifications. Réessayez dans quelques minutes.'],
    'not-eligible' => ['error', 'Cette commande n’est plus éligible à la revérification.'],
    'invalid' => ['error', 'La référence de commande est invalide.'],
    'error' => ['error', 'La revérification n’a pas pu être effectuée. Consultez les journaux serveur.'],
];
$recheck = is_string($_GET['recheck'] ?? null) ? $_GET['recheck'] : '';
$recheckMessage = $recheckMessages[$recheck] ?? null;
$result = ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per_page' => ADMIN_PER_PAGE, 'search' => trim($search), 'status' => ''];
$subscribers = ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per_page' => ADMIN_PER_PAGE, 'counts' => ['pending' => 0, 'confirmed' => 0, 'unsubscribed' => 0]];
$services = null;
try {
    $services = require __DIR__ . '/../../src/admin-service.php';
    $result = $services['orders']->search($search, $page, ADMIN_PER_PAGE, $status);
} catch (Throwable $exception) {
    error_log('Lumina admin : lecture des commandes impossible : ' . $exception->getMessage());
    $error = 'Impossible de charger les commandes. Vérifiez la configuration et la base de données.';
}
if ($services !== null) {
    try {
        $subscribers = $services['subscribers']->list($subsPage, ADMIN_PER_PAGE);
    } catch (Throwable $exception) {
        error_log('Lumina admin : lecture des abonnés impossible : ' . $exception->getMessage());
        $subsError = 'Impossible de charger les abonnés à la newsletter.';
    }
}
function admin_query_url(string $search, string $status, int $page): string
{
    return '?' . http_build_query(['reference' => $search, 'status' => $status, 'page' => $page]);
}
function admin_subs_url(int $page): string
{
    // Conserve les filtres des commandes et ne change que la page des abonnés.
    $query = $_GET;
    unset($query['recheck']);
    return '?' . http_build_query(array_merge($query, ['subs_page' => $page]));
}
const ADMIN_SUBSCRIBER_LABELS = ['pending' => 'En attente', 'confirmed' => 'Confirmé', 'unsubscribed' => 'Désabonné'];
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <title>Commandes | Administration Lumina</title>
    <link rel="stylesheet" href="admin.css" />
</head>
<body class="admin-body admin-dashboard">
    <header class="admin-header">
        <div><p class="admin-kicker"><?= admin_e(admin_product_name()) ?></p><h1>Commandes</h1></div>
        <div class="admin-user">Connecté : <strong><?= admin_e($_SESSION['admin_username']) ?></strong>
            <a class="button-secondary" href="settings.php">Paramètres produit</a>
            <form method="post" action="logout.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['admin_csrf']) ?>" />
                <button class="button-logout" type="submit">Se déconnecter</button>
            </form>
        </div>
    </header>
    <main class="admin-main">
        <form class="search-form" method="get">
            <div class="search-row">
                <div class="search-field">
                    <label for="reference">Référence de commande</label>
                    <input id="reference" name="reference" type="search" value="<?= admin_e($result['search']) ?>" maxlength="80" placeholder="Ex. 603C703A451E13F8" />
                </div>
                <div class="search-field">
                    <label for="status">Statut</label>
                    <select id="status" name="status">
                        <option value=""<?= $result['status'] === '' ? ' selected' : '' ?>>Tous les statuts</option>
                        <?php foreach (\Lumina\Admin\OrderAdminRepository::STATUSES as $option): ?>
                            <option value="<?= admin_e($option) ?>"<?= $result['status'] === $option ? ' selected' : '' ?>><?= admin_e($option) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="search-actions">
                    <button type="submit">Appliquer</button>
                    <?php if ($result['search'] !== '' || $result['status'] !== ''): ?><a class="button-secondary" href="index.php">Réinitialiser</a><?php endif; ?>
                </div>
            </div>
        </form>
        <?php if ($error !== ''): ?><p class="admin-alert" role="alert"><?= admin_e($error) ?></p><?php endif; ?>
        <?php if ($recheckMessage !== null): ?><p class="admin-alert admin-alert-<?= admin_e($recheckMessage[0]) ?>" role="<?= $recheckMessage[0] === 'error' ? 'alert' : 'status' ?>"><?= admin_e($recheckMessage[1]) ?></p><?php endif; ?>
        <p class="result-count"><?= number_format((int) $result['total'], 0, ',', ' ') ?> commande(s) trouvée(s)</p>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Tableau des commandes">
            <table>
                <caption class="visually-hidden">Liste des commandes</caption>
                <thead><tr>
                    <th scope="col">Référence</th><th scope="col">Client</th><th scope="col">Quantité</th><th scope="col">Montant USD</th><th scope="col">Montant XOF</th><th scope="col">Statut</th><th scope="col">Paiement</th><th scope="col">Créée le</th><th scope="col">Payée le</th><th scope="col">Action</th>
                </tr></thead>
                <tbody>
                <?php foreach ($result['items'] as $order): ?>
                    <tr>
                        <td><strong><?= admin_e((string) ($order['order_reference'] ?? '')) ?></strong><br><small><?= admin_e((string) ($order['email'] ?? '')) ?></small></td>
                        <td><?= admin_e((string) ($order['customer_name'] ?? '')) ?></td>
                        <td><?= (int) ($order['quantity'] ?? 0) ?></td>
                        <td><?= number_format(((int) ($order['total_cents'] ?? 0)) / 100, 2, ',', ' ') ?> <?= admin_e((string) ($order['currency'] ?? 'USD')) ?></td>
                        <td><?= number_format((int) ($order['total_xof'] ?? 0), 0, ',', ' ') ?> XOF</td>
                        <td><span class="status status-<?= admin_e((string) ($order['status'] ?? 'unknown')) ?>"><?= admin_e((string) ($order['status'] ?? '')) ?></span></td>
                        <td><?= admin_e((string) ($order['payment_provider'] ?? '')) ?><br><small><?= admin_e((string) ($order['payment_session_id'] ?? '')) ?></small></td>
                        <td><?= admin_e((string) ($order['created_at'] ?? '')) ?></td>
                        <td><?= admin_e((string) ($order['paid_at'] ?? '')) ?></td>
                        <td>
                            <?php if (($order['status'] ?? '') === 'pending' && ($order['payment_provider'] ?? '') === 'fedapay' && !empty($order['payment_session_id'])): ?>
                                <details class="recheck-control">
                                    <summary>Revérifier</summary>
                                    <p>Interroger FedaPay pour cette transaction ?</p>
                                    <form method="post" action="recheck.php">
                                        <input type="hidden" name="csrf_token" value="<?= admin_e($_SESSION['admin_csrf']) ?>" />
                                        <input type="hidden" name="reference" value="<?= admin_e((string) $order['order_reference']) ?>" />
                                        <input type="hidden" name="return_reference" value="<?= admin_e($result['search']) ?>" />
                                        <input type="hidden" name="return_status" value="<?= admin_e($result['status']) ?>" />
                                        <input type="hidden" name="return_page" value="<?= (int) $result['page'] ?>" />
                                        <button class="button-secondary" type="submit">Confirmer</button>
                                    </form>
                                </details>
                            <?php else: ?>
                                <span aria-hidden="true">-</span><span class="visually-hidden">Aucune action</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($result['items'] === []): ?><tr><td colspan="10" class="empty">Aucune commande à afficher.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ((int) $result['pages'] > 1): ?>
        <nav class="pagination" aria-label="Pagination">
            <?php if ((int) $result['page'] > 1): ?><a href="<?= admin_e(admin_query_url((string) $result['search'], (string) $result['status'], (int) $result['page'] - 1)) ?>">Précédente</a><?php endif; ?>
            <span>Page <?= (int) $result['page'] ?> sur <?= (int) $result['pages'] ?></span>
            <?php if ((int) $result['page'] < (int) $result['pages']): ?><a href="<?= admin_e(admin_query_url((string) $result['search'], (string) $result['status'], (int) $result['page'] + 1)) ?>">Suivante</a><?php endif; ?>
        </nav>
        <?php endif; ?>

        <details class="subscribers-section"<?= (int) $subscribers['page'] > 1 ? ' open' : '' ?>>
            <summary>Abonnés à la newsletter <span class="result-count">(<?= number_format((int) $subscribers['total'], 0, ',', ' ') ?>)</span></summary>
            <div class="subscribers-body">
                <?php if ($subsError !== ''): ?><p class="admin-alert" role="alert"><?= admin_e($subsError) ?></p><?php endif; ?>
                <p class="result-count">Confirmés : <?= (int) $subscribers['counts']['confirmed'] ?> · En attente : <?= (int) $subscribers['counts']['pending'] ?> · Désabonnés : <?= (int) $subscribers['counts']['unsubscribed'] ?></p>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Tableau des abonnés à la newsletter">
                    <table class="subscribers-table">
                        <caption class="visually-hidden">Liste des abonnés à la newsletter</caption>
                        <thead><tr>
                            <th scope="col">Adresse e-mail</th><th scope="col">Statut</th><th scope="col">Inscrit le</th><th scope="col">Consentement</th><th scope="col">Confirmé le</th><th scope="col">Désabonné le</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($subscribers['items'] as $subscriber): ?>
                            <?php $subStatus = (string) ($subscriber['status'] ?? ''); ?>
                            <tr>
                                <td><?= admin_e((string) ($subscriber['email'] ?? '')) ?></td>
                                <td><span class="status status-<?= admin_e($subStatus) ?>"><?= admin_e(ADMIN_SUBSCRIBER_LABELS[$subStatus] ?? $subStatus) ?></span></td>
                                <td><?= admin_e((string) ($subscriber['created_at'] ?? '')) ?></td>
                                <td><?= admin_e((string) ($subscriber['consent_at'] ?? '')) ?><br><small>Version <?= admin_e((string) ($subscriber['consent_version'] ?? '')) ?></small></td>
                                <td><?= admin_e((string) ($subscriber['confirmed_at'] ?? '')) ?></td>
                                <td><?= admin_e((string) ($subscriber['unsubscribed_at'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($subscribers['items'] === []): ?><tr><td colspan="6" class="empty">Aucun abonné pour le moment.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ((int) $subscribers['pages'] > 1): ?>
                <nav class="pagination" aria-label="Pagination des abonnés">
                    <?php if ((int) $subscribers['page'] > 1): ?><a href="<?= admin_e(admin_subs_url((int) $subscribers['page'] - 1)) ?>">Précédente</a><?php endif; ?>
                    <span>Page <?= (int) $subscribers['page'] ?> sur <?= (int) $subscribers['pages'] ?></span>
                    <?php if ((int) $subscribers['page'] < (int) $subscribers['pages']): ?><a href="<?= admin_e(admin_subs_url((int) $subscribers['page'] + 1)) ?>">Suivante</a><?php endif; ?>
                </nav>
                <?php endif; ?>
            </div>
        </details>
    </main>
</body>
</html>