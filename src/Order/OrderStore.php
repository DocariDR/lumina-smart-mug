<?php
declare(strict_types=1);

namespace Lumina\Order;

interface OrderStore
{
    /**
     * Crée une commande en attente. Ne modifie jamais une commande existante : une tentative
     * précédente peut encore être payée et doit rester rapprochable.
     * @param array<string, mixed> $order
     */
    public function createPending(array $order): void;

    public function attachPayment(string $reference, string $provider, string $transactionId): void;

    /** Passe une commande en attente à « failed » quand le paiement n'a pas pu être lancé. */
    public function markPaymentFailed(string $reference): void;

    /** @return array{transaction_id:?string,total_xof:int,status:string}|null */
    public function paymentSnapshot(string $reference): ?array;

    public function markPaymentApproved(string $reference, string $transactionId, int $amountXof): bool;

    public function markPaymentAbandoned(string $reference, string $transactionId): bool;

    public function markPaymentDeclined(string $reference, string $transactionId, int $amountXof): bool;
}