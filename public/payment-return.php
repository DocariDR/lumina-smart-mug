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
        // close=true : FedaPay indique que le client a fermé la page de paiement (bouton « Annuler »).
        $returnedFromCheckout = ($_GET['close'] ?? '') === 'true';
        $result = $payments->verifyAndApply($reference, $queryTransactionId, $returnedFromCheckout);
        $status = $result['status'];
        $message = match ($status) {
            'approved' => $result['applied']
                ? 'Your sandbox payment has been verified successfully. This is a test: no product will be delivered.'
                : 'FedaPay confirmed this payment, but the order could not be updated automatically. Please keep your order reference and contact support.',
            'abandoned' => 'The payment was not completed on FedaPay. You can start a new order.',
            'pending' => 'Your payment is still pending. We will update the order after FedaPay confirms it.',
            'canceled', 'cancelled', 'declined' => 'The FedaPay sandbox payment was not approved.',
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
    <meta name="theme-color" content="#a04000" />
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ctext y='.9em' font-size='90'%3E%E2%98%95%3C/text%3E%3C/svg%3E" />
    <title>Payment status | Lumina Smart Mug</title>
    <link rel="stylesheet" href="assets/css/styles.css" />
    <link rel="stylesheet" href="assets/css/v3-overrides.css" />
</head>
<body>
    <main class="container legal-page">
        <section>
            <h1>Payment status</h1>
            <?php if ($reference !== ''): ?><p>Reference: <strong><?= htmlspecialchars($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></strong></p><?php endif; ?>
            <p><?= htmlspecialchars($message, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></p>
            <p><a href="legal.html">Legal notice</a> · <a href="terms.html">Demonstration terms</a> · <a href="privacy.html">Privacy policy</a></p>
            <p><a href="/">Return to Lumina</a></p>
        </section>
    </main>
</body>
</html>