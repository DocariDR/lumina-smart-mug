<?php
declare(strict_types=1);

namespace Lumina\Http;

/**
 * Détermine l'adresse du client pour la limitation de débit et le hachage.
 *
 * Par défaut, seule REMOTE_ADDR est utilisée. Si le site est derrière un proxy ou un load balancer,
 * il faut déclarer leurs adresses dans `trusted_proxies` (config/config.php) : l'en-tête
 * X-Forwarded-For n'est alors lu que si la requête arrive d'un de ces proxies. Sans cette déclaration,
 * n'importe quel client pourrait falsifier son adresse.
 */
final class ClientIp
{
    /** @param list<string> $trustedProxies */
    public static function resolve(array $server, array $trustedProxies): string
    {
        $remote = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        if ($remote === '') {
            return '0.0.0.0';
        }
        if (!in_array($remote, $trustedProxies, true)) {
            return $remote;
        }

        // Le proxy de confiance ajoute l'adresse du client à la fin de X-Forwarded-For.
        // On remonte la chaîne de droite à gauche en ignorant les proxies de confiance.
        $forwarded = is_string($server['HTTP_X_FORWARDED_FOR'] ?? null) ? $server['HTTP_X_FORWARDED_FOR'] : '';
        $chain = array_values(array_filter(array_map('trim', explode(',', $forwarded)), 'strlen'));
        for ($i = count($chain) - 1; $i >= 0; $i--) {
            $candidate = $chain[$i];
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                break;
            }
            if (!in_array($candidate, $trustedProxies, true)) {
                return $candidate;
            }
        }

        return $remote;
    }
}