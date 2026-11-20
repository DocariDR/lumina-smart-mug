<?php
declare(strict_types=1);
namespace Lumina\Admin;
use PDO;

final class SubscriberAdminRepository
{
    /** Statuts possibles d'un abonné (enum de la table subscribers). */
    public const STATUSES = ['pending', 'confirmed', 'unsubscribed'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Liste paginée des abonnés, avec le nombre d'abonnés par statut.
     * Les jetons et le hash d'IP ne sont jamais sélectionnés.
     *
     * @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int,per_page:int,counts:array<string,int>}
     */
    public function list(int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = min(100, max(1, $perPage));

        $counts = array_fill_keys(self::STATUSES, 0);
        $countRows = $this->pdo->query('SELECT status, COUNT(*) AS n FROM subscribers GROUP BY status');
        $rows = $countRows === false ? [] : $countRows->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row['n'];
            }
        }

        $total = array_sum($counts);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $statement = $this->pdo->prepare(
            'SELECT email, status, created_at, consent_at, consent_version, confirmed_at, unsubscribed_at
             FROM subscribers
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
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
            'counts' => $counts,
        ];
    }
}