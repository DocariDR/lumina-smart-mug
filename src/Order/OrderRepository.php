<?php
declare(strict_types=1);
namespace Lumina\Order;
use PDO;
use Throwable;
final class OrderRepository implements OrderStore
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Crée une commande en attente.
     *
     * Aucune commande existante n'est annulée ici. Une tentative précédente peut encore être
     * payée par le client (retour arrière, deuxième onglet) : la marquer « cancelled » rendrait
     * un paiement réussi impossible à rapprocher. Les commandes abandonnées restent « pending ».
     *
     * @param array<string, mixed> $order
     */
    public function createPending(array $order): void
    {
        $this->insertPending($order);
    }

    public function attachPayment(string $reference, string $provider, string $transactionId): void
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            UPDATE orders
            SET payment_provider = :provider,
                payment_session_id = :transaction_id
            WHERE order_reference = :reference AND status = 'pending'
            SQL);
        $statement->execute([
            'provider' => $provider,
            'transaction_id' => $transactionId,
            'reference' => $reference,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('Commande introuvable ou déjà liée à un paiement.');
        }
    }

    public function markPaymentFailed(string $reference): void
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            UPDATE orders
            SET status = 'failed'
            WHERE order_reference = :reference AND status = 'pending'
            SQL);
        $statement->execute(['reference' => $reference]);
    }

    public function paymentSnapshot(string $reference): ?array
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            SELECT payment_session_id AS transaction_id, total_xof, status
            FROM orders
            WHERE order_reference = :reference
            LIMIT 1
            SQL);
        $statement->execute(['reference' => $reference]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return [
            'transaction_id' => is_string($row['transaction_id'] ?? null) ? $row['transaction_id'] : null,
            'total_xof' => (int) $row['total_xof'],
            'status' => (string) $row['status'],
        ];
    }

    /**
     * Passe une commande à « paid » quand FedaPay a approuvé la transaction qui lui est liée.
     *
     * L'approbation distante fait foi : une commande « failed » ou « cancelled » (par exemple
     * après un échec technique ou une ancienne tentative) est quand même rapprochée. Les états
     * « paid », « refunded » et « fulfilled » ne sont jamais modifiés ici.
     */
    public function markPaymentApproved(string $reference, string $transactionId, int $amountXof): bool
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            UPDATE orders
            SET status = 'paid', paid_at = COALESCE(paid_at, NOW())
            WHERE order_reference = :reference
              AND payment_provider = 'fedapay'
              AND payment_session_id = :transaction_id
              AND total_xof = :amount_xof
              AND status IN ('pending', 'failed', 'cancelled')
            SQL);
        $statement->execute([
            'reference' => $reference,
            'transaction_id' => $transactionId,
            'amount_xof' => $amountXof,
        ]);
        if ($statement->rowCount() === 1) {
            return true;
        }
        $snapshot = $this->paymentSnapshot($reference);
        return $snapshot !== null && $snapshot['status'] === 'paid'
            && $snapshot['transaction_id'] === $transactionId
            && $snapshot['total_xof'] === $amountXof;
    }

    /**
     * Passe une commande « pending » en « failed » quand le client a quitté la page de paiement
     * sans payer (retour avec close=true et transaction encore « pending »). Si FedaPay approuve
     * la transaction ensuite, le webhook la rapprochera (markPaymentApproved accepte « failed »).
     */
    public function markPaymentAbandoned(string $reference, string $transactionId): bool
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            UPDATE orders
            SET status = 'failed'
            WHERE order_reference = :reference
              AND payment_provider = 'fedapay'
              AND payment_session_id = :transaction_id
              AND status = 'pending'
            SQL);
        $statement->execute(['reference' => $reference, 'transaction_id' => $transactionId]);
        return $statement->rowCount() === 1;
    }

    public function markPaymentDeclined(string $reference, string $transactionId, int $amountXof): bool
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            UPDATE orders
            SET status = 'failed'
            WHERE order_reference = :reference
              AND payment_provider = 'fedapay'
              AND payment_session_id = :transaction_id
              AND total_xof = :amount_xof
              AND status = 'pending'
            SQL);
        $statement->execute([
            'reference' => $reference,
            'transaction_id' => $transactionId,
            'amount_xof' => $amountXof,
        ]);
        return $statement->rowCount() === 1;
    }

    /** @param array<string, mixed> $order */
    private function insertPending(array $order): void
    {
        $statement = $this->pdo->prepare(<<<'SQL'
            INSERT INTO orders (
                order_reference, email, customer_name, shipping_address,
                city, state_code, postal_code, country_code, quantity,
                unit_price_cents, shipping_cents, total_cents, currency,
                total_xof, usd_to_eur_rate_scaled, rate_scale,
                eur_xof_rate_scaled, eur_xof_scale, rate_at,
                cgv_accepted_at, privacy_acknowledged_at
            ) VALUES (
                :reference, :email, :customer_name, :shipping_address,
                :city, :state_code, :postal_code, :country_code, :quantity,
                :unit_price, :shipping, :total, :currency,
                :total_xof, :usd_to_eur_rate_scaled, :rate_scale,
                :eur_xof_rate_scaled, :eur_xof_scale, :rate_at,
                :cgv_at, :privacy_at
            )
            SQL);
        $statement->execute([
            'reference' => $order['reference'],
            'email' => $order['email'],
            'customer_name' => $order['customer_name'],
            'shipping_address' => $order['shipping_address'],
            'city' => $order['city'],
            'state_code' => $order['state_code'],
            'postal_code' => $order['postal_code'],
            'country_code' => $order['country_code'],
            'quantity' => $order['quantity'],
            'unit_price' => $order['unit_price_cents'],
            'shipping' => $order['shipping_cents'],
            'total' => $order['total_cents'],
            'currency' => $order['currency'],
            'total_xof' => $order['total_xof'],
            'usd_to_eur_rate_scaled' => $order['usd_to_eur_rate_scaled'],
            'rate_scale' => $order['rate_scale'],
            'eur_xof_rate_scaled' => $order['eur_xof_rate_scaled'],
            'eur_xof_scale' => $order['eur_xof_scale'],
            'rate_at' => $order['rate_at'],
            'cgv_at' => $order['accepted_at'],
            'privacy_at' => $order['accepted_at'],
        ]);
    }
}