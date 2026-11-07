<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Lumina\Payment\FedaPayWebhookVerifier;
use Lumina\Payment\PaymentVerificationService;

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$payload = file_get_contents('php://input');
$signature = is_string($_SERVER['HTTP_X_FEDAPAY_SIGNATURE'] ?? null)
    ? $_SERVER['HTTP_X_FEDAPAY_SIGNATURE'] : '';
try {
    $config = require __DIR__ . '/../config/config.php';
    $webhook = $config['fedapay_webhook'] ?? [];
    $verifier = new FedaPayWebhookVerifier(
        (string) ($webhook['secret'] ?? ''),
        (int) ($webhook['tolerance'] ?? 300),
    );
    $event = $verifier->verify(is_string($payload) ? $payload : '', $signature);
    $eventName = strtolower((string) ($event['name'] ?? $event['type'] ?? ''));
    if (!str_starts_with($eventName, 'transaction.')) {
        http_response_code(204);
        exit;
    }
    $object = [];
    foreach (['object', 'data', 'resource'] as $key) {
        if (isset($event[$key]) && is_array($event[$key])) {
            $object = isset($event[$key]['object']) && is_array($event[$key]['object'])
                ? $event[$key]['object'] : $event[$key];
            break;
        }
    }
    $transactionId = first_scalar($object, ['id', 'transaction_id']);
    if ($transactionId === null) {
        $transactionId = first_scalar($event, ['transaction_id', 'resource_id', 'object_id']);
    }
    $reference = first_scalar($object, ['merchant_reference']);
    if ($reference === null) {
        $reference = first_scalar($event, ['merchant_reference', 'order_reference']);
    }
    if ($transactionId === null || $reference === null || !preg_match('/^[A-F0-9]{16}$/', $reference)) {
        throw new RuntimeException('Webhook sans transaction ou référence exploitable.');
    }
    /** @var PaymentVerificationService $payments */
    $payments = require __DIR__ . '/../src/payment-service.php';
    $result = $payments->verifyAndApply($reference, $transactionId);
    http_response_code(200);
    echo json_encode(['received' => true, 'status' => $result['status']], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log('Lumina : webhook FedaPay rejeté : ' . $exception->getMessage());
    http_response_code(400);
    echo json_encode(['error' => 'invalid webhook'], JSON_THROW_ON_ERROR);
}
function first_scalar(array $data, array $keys): ?string
{
    foreach ($keys as $key) {
        if (is_int($data[$key] ?? null) && (int) $data[$key] > 0) {
            return (string) $data[$key];
        }
        if (is_string($data[$key] ?? null) && trim($data[$key]) !== '') {
            return trim($data[$key]);
        }
    }
    return null;
}