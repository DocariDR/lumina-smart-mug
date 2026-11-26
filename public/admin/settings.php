<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
admin_require_auth();

use Lumina\Settings\ProductSettings;

$message = is_string($_GET['message'] ?? null) ? $_GET['message'] : '';
$messages = [
    'saved' => ['success', 'Paramètres enregistrés. Les nouvelles valeurs sont appliquées immédiatement.'],
    'reset' => ['success', 'Paramètres réinitialisés aux valeurs par défaut.'],
    'invalid' => ['error', 'Certaines valeurs sont invalides. Corrigez les champs signalés.'],
    'error' => ['error', 'Enregistrement impossible. Consultez les journaux serveur.'],
];
$alert = $messages[$message] ?? null;

$errors = is_array($_SESSION['settings_errors'] ?? null) ? $_SESSION['settings_errors'] : [];
$old = is_array($_SESSION['settings_old'] ?? null) ? $_SESSION['settings_old'] : [];
unset($_SESSION['settings_errors'], $_SESSION['settings_old']);

$loadError = '';
$effective = null;
$defaults = null;
$audit = [];
$overrideCount = 0;
try {
    $services = require __DIR__ . '/../../src/admin-service.php';
    $settings = $services['product_settings'];
    $effective = $settings->effective();
    $defaults = $settings->defaults();
    $overrideCount = count($settings->overrides());
    $audit = $settings->auditLog(50);
} catch (Throwable $exception) {
    error_log('Lumina admin : lecture des paramètres impossible : ' . $exception->getMessage());
    $loadError = 'Impossible de charger les paramètres. Vérifiez la configuration et la base de données.';
}

/** Valeur affichée dans un champ : saisie précédente si erreur, sinon valeur effective. */
function settings_input(array $old, string $field, string $fallback): string
{
    return is_string($old[$field] ?? null) ? $old[$field] : $fallback;
}

$auditLabels = [
    'product.name' => 'Nom du produit',
    'product.unit_price_cents' => 'Prix (USD)',
    'product.shipping_cents' => 'Frais de port (USD)',
    'product.max_quantity' => 'Quantité maximale',
    'fx.usd_to_eur_rate_scaled' => 'Taux USD vers EUR',
    'fx.rate_at' => 'Date du taux',
];

/** Affichage lisible d'une valeur brute d'audit (centimes, taux à l'échelle 10^6). */
function settings_audit_value(?string $raw, string $key): string
{
    if ($raw === null) {
        return '-';
    }
    if ($key === 'product.unit_price_cents' || $key === 'product.shipping_cents') {
        return ProductSettings::formatCents((int) $raw);
    }
    if ($key === 'fx.usd_to_eur_rate_scaled') {
        return ProductSettings::formatRate((int) $raw);
    }
    return $raw;
}

/** Message d'erreur relié à un champ, avec aria-describedby. */
function settings_field_error(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }
    return '<p id="err-' . admin_e($field) . '" class="field-error">' . admin_e((string) $errors[$field]) . '</p>';
}

/** Attributs d'un champ : aide toujours décrite, erreur ajoutée et aria-invalid si besoin. */
function settings_input_attrs(array $errors, string $field): string
{
    $describedBy = 'help-' . $field;
    $invalid = '';
    if (isset($errors[$field])) {
        $describedBy .= ' err-' . $field;
        $invalid = ' aria-invalid="true"';
    }
    return $invalid . ' aria-describedby="' . admin_e($describedBy) . '"';
}

$csrf = admin_e($_SESSION['admin_csrf']);
?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <title>Paramètres produit | Administration Lumina</title>
    <link rel="stylesheet" href="admin.css" />
</head>
<body class="admin-body admin-dashboard">
    <header class="admin-header">
        <div><p class="admin-kicker"><?= admin_e(admin_product_name()) ?></p><h1>Paramètres produit</h1></div>
        <div class="admin-user">Connecté : <strong><?= admin_e((string) $_SESSION['admin_username']) ?></strong>
            <a class="button-secondary" href="index.php">Commandes</a>
            <form method="post" action="logout.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>" />
                <button class="button-logout" type="submit">Se déconnecter</button>
            </form>
        </div>
    </header>
    <main class="admin-main">
        <?php if ($alert !== null): ?><p class="admin-alert admin-alert-<?= admin_e($alert[0]) ?>" role="<?= $alert[0] === 'error' ? 'alert' : 'status' ?>"><?= admin_e($alert[1]) ?></p><?php endif; ?>
        <?php if ($loadError !== ''): ?><p class="admin-alert" role="alert"><?= admin_e($loadError) ?></p><?php endif; ?>

        <?php if ($effective !== null && $defaults !== null): ?>
        <section class="settings-section" aria-labelledby="settings-title">
            <h2 id="settings-title">Valeurs actuelles</h2>
            <p class="result-count">
                <?= $overrideCount === 0 ? 'Toutes les valeurs sont les valeurs par défaut.' : admin_e((string) $overrideCount) . ' paramètre(s) modifié(s) par rapport aux défauts.' ?>
            </p>

            <form class="settings-form" method="post" action="settings-save.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>" />

                <div class="settings-field">
                    <label for="name">Nom du produit</label>
                    <input id="name" name="name" type="text" maxlength="120" value="<?= admin_e(settings_input($old, 'name', $effective['product']['name'])) ?>"<?= settings_input_attrs($errors, 'name') ?> />
                    <small id="help-name">Défaut : <?= admin_e($defaults['product.name']) ?></small>
                    <?= settings_field_error($errors, 'name') ?>
                </div>

                <div class="settings-field">
                    <label for="unit_price">Prix (USD)</label>
                    <input id="unit_price" name="unit_price" type="text" inputmode="decimal" value="<?= admin_e(settings_input($old, 'unit_price', ProductSettings::formatCents($effective['product']['unit_price_cents']))) ?>"<?= settings_input_attrs($errors, 'unit_price') ?> />
                    <small id="help-unit_price">Défaut : <?= admin_e(ProductSettings::formatCents((int) $defaults['product.unit_price_cents'])) ?></small>
                    <?= settings_field_error($errors, 'unit_price') ?>
                </div>

                <div class="settings-field">
                    <label for="shipping">Frais de port (USD)</label>
                    <input id="shipping" name="shipping" type="text" inputmode="decimal" value="<?= admin_e(settings_input($old, 'shipping', ProductSettings::formatCents($effective['product']['shipping_cents']))) ?>"<?= settings_input_attrs($errors, 'shipping') ?> />
                    <small id="help-shipping">Défaut : <?= admin_e(ProductSettings::formatCents((int) $defaults['product.shipping_cents'])) ?></small>
                    <?= settings_field_error($errors, 'shipping') ?>
                </div>

                <div class="settings-field">
                    <label for="max_quantity">Quantité maximale par commande</label>
                    <input id="max_quantity" name="max_quantity" type="number" min="1" max="99" step="1" value="<?= admin_e(settings_input($old, 'max_quantity', (string) $effective['product']['max_quantity'])) ?>"<?= settings_input_attrs($errors, 'max_quantity') ?> />
                    <small id="help-max_quantity">Défaut : <?= admin_e($defaults['product.max_quantity']) ?></small>
                    <?= settings_field_error($errors, 'max_quantity') ?>
                </div>

                <div class="settings-field">
                    <label for="fx_rate">Taux USD vers EUR</label>
                    <input id="fx_rate" name="fx_rate" type="text" inputmode="decimal" value="<?= admin_e(settings_input($old, 'fx_rate', ProductSettings::formatRate($effective['fx']['usd_to_eur_rate_scaled']))) ?>"<?= settings_input_attrs($errors, 'fx_rate') ?> />
                    <small id="help-fx_rate">Défaut : <?= admin_e(ProductSettings::formatRate((int) $defaults['fx.usd_to_eur_rate_scaled'])) ?>, Taux daté du <?= admin_e($effective['fx']['rate_at']) ?> (UTC)</small>
                    <?= settings_field_error($errors, 'fx_rate') ?>
                </div>

                <p class="settings-note">La devise reste fixée à USD. La date du taux est mise à jour automatiquement à chaque changement de taux.</p>
                <button type="submit" class="settings-submit">Enregistrer</button>
            </form>

            <details class="recheck-control settings-reset">
                <summary>Réinitialiser tous les paramètres</summary>
                <p>Toutes les valeurs modifiées reprennent leurs valeurs par défaut. Les commandes déjà passées ne sont pas modifiées.</p>
                <form method="post" action="settings-reset.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>" />
                    <button class="button-secondary" type="submit">Confirmer la réinitialisation</button>
                </form>
            </details>
        </section>
        <?php endif; ?>

        <section class="settings-section" aria-labelledby="audit-title">
            <h2 id="audit-title">Historique des modifications</h2>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Historique des modifications des paramètres">
                <table>
                    <caption class="visually-hidden">Dernières modifications des paramètres produit</caption>
                    <thead><tr>
                        <th scope="col">Date (UTC)</th><th scope="col">Paramètre</th><th scope="col">Avant</th><th scope="col">Après</th><th scope="col">Action</th><th scope="col">Administrateur</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($audit as $entry): ?>
                        <?php $key = (string) $entry['setting_key']; ?>
                        <tr>
                            <td><?= admin_e((string) $entry['changed_at']) ?></td>
                            <td><?= admin_e($auditLabels[$key] ?? $key) ?></td>
                            <td><?= admin_e(settings_audit_value($entry['old_value'], $key)) ?></td>
                            <td><?= admin_e(settings_audit_value($entry['new_value'], $key)) ?></td>
                            <td><?= $entry['action'] === 'reset' ? 'Réinitialisation' : 'Modification' ?></td>
                            <td><?= admin_e((string) $entry['admin_username']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($audit === []): ?><tr><td colspan="6" class="empty">Aucune modification enregistrée.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>