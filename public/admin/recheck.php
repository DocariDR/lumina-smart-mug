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
$reference = is_string($_POST['reference'] ?? null) ? strtoupper(trim($_POST['reference'])) : '';
$returnReference = is_string($_POST['return_reference'] ?? null) ? trim($_POST['return_reference']) : '';
$returnStatus = is_string($_POST['return_status'] ?? null) ? trim($_POST['return_status']) : '';
$returnPage = filter_var($_POST['return_page'] ?? 1, FILTER_VALIDATE_INT);
$returnPage = $returnPage === false ? 1 : max(1, $returnPage);

function admin_recheck_redirect(string $reference, string $status, int $page, string $result): never
{
    $query = http_build_query([
        'reference' => $reference,
        'status' => $status,
        'page' => $page,
        'recheck' => $result,
    ]);
    header('Location: index.php?' . $query, true, 303);
    exit;
}

if (!preg_match('/\A[0-9A-F]{16}\z/', $reference)) {
    admin_recheck_redirect($returnReference, $returnStatus, $returnPage, 'invalid');
}

try {
    $services = require __DIR__ . '/../../src/admin-service.php';
    $clientIp = Lumina\Http\ClientIp::resolve(
        $_SERVER,
        $services['config']['trusted_proxies'] ?? [],
    );
    if (!$services['rate_limiter']->allow('admin_recheck', $clientIp, 5, 15)) {
        admin_recheck_redirect($returnReference, $returnStatus, $returnPage, 'rate-limited');
    }

    $order = $services['orders']->findForRecheck($reference);
    if ($order === null || $order['status'] !== 'pending'
        || $order['payment_provider'] !== 'fedapay'
        || $order['payment_session_id'] === null
        || $order['payment_session_id'] === '') {
        admin_recheck_redirect($returnReference, $returnStatus, $returnPage, 'not-eligible');
    }

    /** @var \Lumina\Payment\PaymentVerificationService $verification */
    $verification = require __DIR__ . '/../../src/payment-service.php';
    $result = $verification->verifyAndApply($reference, $order['payment_session_id'], false);
    error_log(sprintf(
        'Lumina admin : revérification de %s par %s, statut FedaPay %s, appliqué=%s.',
        $reference,
        (string) ($_SESSION['admin_username'] ?? 'unknown'),
        $result['status'],
        $result['applied'] ? 'oui' : 'non',
    ));

    $outcome = match ($result['status']) {
        'approved' => $result['applied'] ? 'paid' : 'not-applied',
        'canceled', 'cancelled', 'declined' => $result['applied'] ? 'failed' : 'not-applied',
        'pending' => 'still-pending',
        default => 'unknown-status',
    };
    admin_recheck_redirect($returnReference, $returnStatus, $returnPage, $outcome);
} catch (Throwable $exception) {
    error_log(sprintf(
        'Lumina admin : échec de revérification de %s par %s : %s',
        $reference,
        (string) ($_SESSION['admin_username'] ?? 'unknown'),
        $exception->getMessage(),
    ));
    admin_recheck_redirect($returnReference, $returnStatus, $returnPage, 'error');
}