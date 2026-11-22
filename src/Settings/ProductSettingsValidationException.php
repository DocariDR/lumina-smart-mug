<?php
declare(strict_types=1);

namespace Lumina\Settings;

use RuntimeException;

/** Saisie invalide dans l'administration. $fields : nom du champ => message. */
final class ProductSettingsValidationException extends RuntimeException
{
    /** @param array<string,string> $fields */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Paramètres produit invalides : ' . implode(', ', array_keys($fields)));
    }
}