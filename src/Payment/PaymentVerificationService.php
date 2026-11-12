<?php
declare(strict_types=1);

namespace Lumina\Payment;

use Lumina\Order\OrderStore;

final class PaymentVerificationService
{
    public function __construct(
        private readonly OrderStore $orders,
        private readonly FedaPayClient $fedapay,
    ) {
    }
    /** @return array{status:string,applied:bool,transaction_id:string,amount_xof:int} */
    public function verifyAndApply(string $reference, ?string $expectedTransactionId = null, bool $returnedFromCheckout = false): array
    {
        $snapshot = $this->orders->paymentSnapshot($reference);
        if ($snapshot === null || $snapshot['transaction_id'] === null) {
            throw new FedaPayException('Commande ou transaction locale introuvable.');
        }
        $transactionId = $snapshot['transaction_id'];
        if ($expectedTransactionId !== null && $expectedTransactionId !== $transactionId) {
            throw new FedaPayException('Transaction FedaPay différente de celle de la commande.');
        }
        $transaction = $this->fedapay->retrieveTransaction($transactionId);
        $data = $this->transactionData($transaction);
        $remoteId = $this->scalar($data['id'] ?? null);
        $remoteAmount = is_int($data['amount'] ?? null) || is_numeric($data['amount'] ?? null)
            ? (int) $data['amount'] : 0;
        $merchantReference = $this->scalar($data['merchant_reference'] ?? null);
        $status = strtolower($this->scalar($data['status'] ?? null) ?? '');
        if (($remoteId !== null && $remoteId !== $transactionId)
            || $remoteAmount !== $snapshot['total_xof']
            || $merchantReference !== $reference) {
            throw new FedaPayException('Transaction FedaPay incohérente avec la commande.');
        }
        if ($status === 'approved') {
            $applied = $this->orders->markPaymentApproved($reference, $transactionId, $remoteAmount);
            if (!$applied) {
                // Paiement réel accepté par FedaPay mais non rapprochable automatiquement
                // (commande remboursée ou déjà traitée autrement) : à traiter manuellement.
                error_log(sprintf(
                    'Lumina : RAPPROCHEMENT REQUIS, paiement FedaPay approuvé (transaction %s, commande %s) non appliqué.',
                    $transactionId,
                    $reference,
                ));
            }
        } elseif (in_array($status, ['canceled', 'cancelled', 'declined'], true)) {
            $applied = $this->orders->markPaymentDeclined($reference, $transactionId, $remoteAmount);
        } elseif ($status === 'pending' && $returnedFromCheckout) {
            // Le client a quitté la page de paiement sans payer : la commande passe en échec.
            $applied = $this->orders->markPaymentAbandoned($reference, $transactionId);
            if ($applied) {
                $status = 'abandoned';
            }
        } else {
            $applied = false;
        }
        return [
            'status' => $status,
            'applied' => $applied,
            'transaction_id' => $transactionId,
            'amount_xof' => $remoteAmount,
        ];
    }
    /** @return array<string, mixed> */
    private function transactionData(array $payload): array
    {
        foreach (['v1/transaction', 'transaction'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return $payload[$key];
            }
        }
        return $payload;
    }
    private function scalar(mixed $value): ?string
    {
        if (is_int($value) && $value > 0) {
            return (string) $value;
        }
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        return null;
    }
}