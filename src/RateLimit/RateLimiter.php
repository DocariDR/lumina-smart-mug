<?php
declare(strict_types=1);

namespace Lumina\RateLimit;

use PDO;

/**
 * Limitation de débit par action et par adresse IP (stockée sous forme de hachage HMAC).
 *
 * Chaque appel autorisé enregistre une ligne dans `rate_limits`. Les lignes de plus de 24 heures
 * sont supprimées au passage. Une adresse dépassant `$max` tentatives sur `$windowMinutes` minutes
 * est refusée sans enregistrement supplémentaire.
 */
final class RateLimiter
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $salt,
    ) {
    }

    public function allow(string $action, string $ip, int $max, int $windowMinutes): bool
    {
        if ($max < 1 || $windowMinutes < 1) {
            throw new \InvalidArgumentException('Paramètres de limitation invalides.');
        }

        $ipHash = hash_hmac('sha256', $ip, $this->salt);

        $this->pdo->prepare('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 24 HOUR)')
            ->execute();

        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM rate_limits
             WHERE action = :action AND ip_hash = :ip_hash
               AND created_at >= (NOW() - INTERVAL ' . $windowMinutes . ' MINUTE)'
        );
        $count->execute(['action' => $action, 'ip_hash' => $ipHash]);

        if ((int) $count->fetchColumn() >= $max) {
            return false;
        }

        $insert = $this->pdo->prepare('INSERT INTO rate_limits (action, ip_hash) VALUES (:action, :ip_hash)');
        $insert->execute(['action' => $action, 'ip_hash' => $ipHash]);

        return true;
    }
}