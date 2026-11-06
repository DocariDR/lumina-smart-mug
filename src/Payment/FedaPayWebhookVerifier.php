<?php
declare(strict_types=1);

namespace Lumina\Payment;

use JsonException;

final class FedaPayWebhookVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $tolerance = 300,
    ) {
        if ($this->secret === '') {
            throw new FedaPayException('Secret webhook FedaPay absent.');
        }
    }
    /** @return array<string, mixed> */
    public function verify(string $payload, string $header): array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $item) {
            $parts = explode('=', trim($item), 2);
            if (count($parts) !== 2) {
                continue;
            }
            if ($parts[0] === 't' && ctype_digit($parts[1])) {
                $timestamp = (int) $parts[1];
            }
            if ($parts[0] === 's' && $parts[1] !== '') {
                $signatures[] = $parts[1];
            }
        }
        if ($timestamp === null || $signatures === []) {
            throw new FedaPayException('Signature webhook FedaPay malformée.');
        }
        if ($this->tolerance > 0 && abs(time() - $timestamp) > $this->tolerance) {
            throw new FedaPayException('Signature webhook FedaPay expirée.');
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $this->secret);
        $valid = false;
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            throw new FedaPayException('Signature webhook FedaPay invalide.');
        }
        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new FedaPayException('Payload webhook FedaPay invalide.', 0, $exception);
        }
        if (!is_array($event)) {
            throw new FedaPayException('Payload webhook FedaPay inattendu.');
        }
        return $event;
    }
}