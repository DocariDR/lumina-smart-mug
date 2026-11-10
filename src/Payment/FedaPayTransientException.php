<?php
declare(strict_types=1);

namespace Lumina\Payment;

/**
 * Panne temporaire de FedaPay (réseau, 5xx, 429, réponse illisible) : une nouvelle tentative
 * peut réussir. Les autres erreurs FedaPayException sont définitives.
 */
final class FedaPayTransientException extends FedaPayException
{
}