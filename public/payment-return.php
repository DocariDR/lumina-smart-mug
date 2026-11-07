<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Lumina\Payment\PaymentVerificationService;

header('Cache-Control: no-store');
$reference = is_string($_GET['order'] ?? null) ? trim($_GET['order']) : '';
$queryTransactionId = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? $_GET['id'] : null;
$status = 'error';
$message = 'We could not verify this payment automatically. Please contact support with your order reference.';
if (preg_match('/^[A-F0-9]{16}$/', $reference) === 1) {
    try {
        /** @var PaymentVerificationService $payments */
        $payments = require __DIR__ . '/../src/payment-service.php';
        $result = $payments->verifyAndApply($reference, $queryTransactionId);
        $status = $result['status'];
        $message = match ($status) {
            'approved' => 'Your payment has been verified successfully.',
            'pending' => 'Your payment is still pending. We will update the order after FedaPay confirms it.',
            'canceled', 'cancelled', 'declined' => 'The FedaPay payment was not approved.',
            default => 'The payment is being checked. Please keep your order reference.',
        };
    } catch (Throwable $exception) {
        error_log('Lumina : vérification au retour FedaPay impossible : ' . $exception->getMessage());
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex" />
    <title>Back from the payment page | Lumina Smart Mug</title>
    <meta name="theme-color" content="#a04000" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <link rel="stylesheet" href="assets/css/styles.css" />
    <link rel="stylesheet" href="assets/css/v3-overrides.css" />
</head>
<body>
    <main class="container legal-page">
        <section>
            <h1>Back from the payment page</h1>
            <?php if ($reference !== ''): ?><p>Reference: <strong><?= htmlspecialchars($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></strong></p><?php endif; ?>
            <p><?= htmlspecialchars($message, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></p>
            <p><a href="/">Return to Lumina</a></p>
        </section>
    </main>
</body>
</html>