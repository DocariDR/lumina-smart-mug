<?php
declare(strict_types=1);

namespace Lumina\Admin;

use PDO;

final class OrderAdminRepository
{
    /** Valeurs acceptées pour le filtre de statut (correspondent à l'enum de la table orders). */
    public const STATUSES = ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'fulfilled'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{order_reference:string,status:string,payment_provider:?string,payment_session_id:?string}|null */
    public function findForRecheck(string $reference): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT order_reference, status, payment_provider, payment_session_id
             FROM orders
             WHERE order_reference = :reference
             LIMIT 1'
        );
        $statement->execute(['reference' => $reference]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return [
            'order_reference' => (string) $row['order_reference'],
            'status' => (string) $row['status'],
            'payment_provider' => is_string($row['payment_provider'] ?? null) ? $row['payment_provider'] : null,
            'payment_session_id' => is_string($row['payment_session_id'] ?? null) ? $row['payment_session_id'] : null,
        ];
    }

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int,per_page:int,search:string,status:string} */
    public function search(string $search, int $page = 1, int $perPage = 10, string $status = ''): array
    {
        $search = trim(mb_substr($search, 0, 80));
        $status = in_array($status, self::STATUSES, true) ? $status : '';
        $page = max(1, $page);
        $perPage = min(100, max(1, $perPage));

        $conditions = [];
        $params = [];
        if ($search !== '') {
            // Neutralise les jokers SQL : % et _ sont traités comme du texte, et l'antislash aussi.
            $likeSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $conditions[] = "order_reference LIKE :search ESCAPE '\\\\'";
            $params['search'] = '%' . $likeSearch . '%';
        }
        if ($status !== '') {
            $conditions[] = 'status = :status';
            $params['status'] = $status;
        }
        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM orders ' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $statement = $this->pdo->prepare(
            'SELECT order_reference, email, customer_name, quantity,
                    total_cents, currency, total_xof, status,
                    payment_provider, payment_session_id,
                    created_at, paid_at, updated_at
             FROM orders ' . $where . '
             ORDER BY created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'search' => $search,
            'status' => $status,
        ];
    }
}