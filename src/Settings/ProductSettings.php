<?php
declare(strict_types=1);

namespace Lumina\Settings;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Lumina\Database\Connection;
use RuntimeException;
use Throwable;

/**
 * Paramètres produit modifiables depuis l'administration.
 *
 * Les valeurs de config/config.php sont les défauts. Une ligne dans product_settings
 * remplace un défaut. « Réinitialiser » supprime toutes les lignes.
 * Chaque modification est tracée dans product_settings_audit.
 * La devise reste USD : elle n'est pas modifiable.
 */
final class ProductSettings
{
    /** Échelle du taux USD/EUR : 1000000 = 1,000000. */
    public const FX_RATE_SCALE = 1000000;
    public const FX_RATE_MIN = 500000;
    public const FX_RATE_MAX = 1500000;
    /** 10 000,00 USD, en centimes. */
    public const PRICE_MAX_CENTS = 1000000;
    /** Borne imposée par chk_orders_quantity dans schema.sql. */
    public const QUANTITY_MAX = 99;
    public const NAME_MAX = 120;
    /** Verrou nommé MySQL : sérialise les modifications concurrentes (lecture, comparaison, écriture). */
    private const LOCK_NAME = 'lumina_product_settings';
    private const LOCK_TIMEOUT = 10;

    public function __construct(
        private readonly PDO $pdo,
        private readonly array $config,
    ) {
    }

    /**
     * Valeurs effectives, sans accès base : utilisée en repli si la base est indisponible.
     * @return array{product: array, fx: array}
     */
    public static function fromConfig(array $config): array
    {
        $product = $config['product'] ?? [];
        $fx = $config['fx'] ?? [];
        return [
            'product' => [
                'name' => (string) ($product['name'] ?? ''),
                'unit_price_cents' => (int) ($product['unit_price_cents'] ?? 0),
                'shipping_cents' => (int) ($product['shipping_cents'] ?? 0),
                'currency' => 'USD',
                'max_quantity' => (int) ($product['max_quantity'] ?? 1),
            ],
            'fx' => [
                'usd_to_eur_rate_scaled' => (int) ($fx['usd_to_eur_rate_scaled'] ?? 0),
                'rate_at' => (string) ($fx['rate_at'] ?? ''),
            ],
        ];
    }

    /**
     * Valeurs effectives pour le site public. En cas d'échec de lecture, repli sur la config
     * (journalisé) : si la base est vraiment indisponible, la création de commande échouera de toute façon.
     */
    public static function forPublicSite(array $config): array
    {
        try {
            $pdo = Connection::create($config['db'] ?? []);
            return (new self($pdo, $config))->effective();
        } catch (Throwable $exception) {
            error_log('Lumina : paramètres produit indisponibles, valeurs de config utilisées : ' . $exception->getMessage());
            return self::fromConfig($config);
        }
    }

    /** @return array{product: array, fx: array} */
    public function effective(): array
    {
        return self::structure($this->flat());
    }

    /** @return array<string,string> valeurs effectives à plat, clés « groupe.nom » */
    public function flat(): array
    {
        $values = self::flatten(self::fromConfig($this->config));
        foreach ($this->overrides() as $key => $value) {
            $values[$key] = $value;
        }
        return $values;
    }

    /** @return array<string,string> défauts de config à plat */
    public function defaults(): array
    {
        return self::flatten(self::fromConfig($this->config));
    }

    /** @return array<string,string> lignes en base uniquement */
    public function overrides(): array
    {
        $rows = $this->pdo->query('SELECT setting_key, setting_value FROM product_settings')->fetchAll();
        $values = [];
        foreach ($rows as $row) {
            $values[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        return $values;
    }

    /**
     * Enregistre les valeurs saisies. Lève ProductSettingsValidationException si une valeur est invalide.
     * @return string[] clés effectivement modifiées
     */
    public function save(array $input, string $admin): array
    {
        $new = $this->validate($input);

        return $this->withLock(function () use ($new, $admin): array {
            $old = $this->flat();

            $changes = [];
            foreach ($new as $key => $value) {
                if ($old[$key] !== $value) {
                    $changes[$key] = $value;
                }
            }
            if ($changes === []) {
                return [];
            }
            // Un nouveau taux est daté de maintenant. Le taux n'est jamais saisi à la main.
            if (array_key_exists('fx.usd_to_eur_rate_scaled', $changes)) {
                $changes['fx.rate_at'] = self::nowUtc();
            }

            $this->pdo->beginTransaction();
            try {
                $upsert = $this->pdo->prepare(
                    'INSERT INTO product_settings (setting_key, setting_value, updated_by)
                     VALUES (:key, :value, :by)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
                );
                foreach ($changes as $key => $value) {
                    $upsert->execute([':key' => $key, ':value' => $value, ':by' => $admin]);
                    $this->audit($key, $old[$key], $value, 'update', $admin);
                }
                $this->pdo->commit();
            } catch (Throwable $exception) {
                $this->pdo->rollBack();
                throw $exception;
            }

            return array_keys($changes);
        });
    }

    /** Supprime toutes les surcharges : les défauts de config reprennent effet. */
    public function reset(string $admin): int
    {
        return $this->withLock(function () use ($admin): int {
            $overrides = $this->overrides();
            if ($overrides === []) {
                return 0;
            }
            $defaults = $this->defaults();

            $this->pdo->beginTransaction();
            try {
                foreach ($overrides as $key => $value) {
                    $this->audit($key, $value, $defaults[$key], 'reset', $admin);
                }
                $this->pdo->exec('DELETE FROM product_settings');
                $this->pdo->commit();
            } catch (Throwable $exception) {
                $this->pdo->rollBack();
                throw $exception;
            }

            return count($overrides);
        });
    }

    /**
     * Exécute $work sous verrou nommé : une seule modification à la fois, même entre plusieurs requêtes PHP.
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function withLock(callable $work): mixed
    {
        $acquire = $this->pdo->prepare('SELECT GET_LOCK(:name, :timeout)');
        $acquire->execute([':name' => self::LOCK_NAME, ':timeout' => self::LOCK_TIMEOUT]);
        if ((int) $acquire->fetchColumn() !== 1) {
            throw new RuntimeException('Modification des paramètres en cours par un autre administrateur. Réessayez.');
        }
        try {
            return $work();
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute([':name' => self::LOCK_NAME]);
        }
    }

    /** @return array<int,array<string,mixed>> dernières entrées, la plus récente en premier */
    public function auditLog(int $limit = 50): array
    {
        $statement = $this->pdo->prepare(
            'SELECT setting_key, old_value, new_value, action, admin_username, changed_at
             FROM product_settings_audit ORDER BY id DESC LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    /**
     * Valide la saisie et renvoie les valeurs normalisées à plat.
     * Montants saisis en dollars (« 99,00 »), stockés en centimes ; taux saisi en décimal, stocké à l'échelle 10^6.
     * @return array<string,string>
     */
    public function validate(array $input): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === ''
            || mb_strlen($name, 'UTF-8') > self::NAME_MAX
            || preg_match('/\p{Cc}/u', $name) === 1
        ) {
            $errors['name'] = 'Nom du produit : 1 à 120 caractères, sans caractères de contrôle.';
        }

        $price = self::parseDecimal((string) ($input['unit_price'] ?? ''), 2);
        if ($price === null || $price < 1 || $price > self::PRICE_MAX_CENTS) {
            $errors['unit_price'] = 'Prix : entre 0,01 et 10 000,00 USD.';
        }

        $shipping = self::parseDecimal((string) ($input['shipping'] ?? ''), 2);
        if ($shipping === null || $shipping > self::PRICE_MAX_CENTS) {
            $errors['shipping'] = 'Frais de port : entre 0,00 et 10 000,00 USD.';
        }

        $quantity = filter_var($input['max_quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > self::QUANTITY_MAX) {
            $errors['max_quantity'] = 'Quantité maximale : entre 1 et 99.';
        }

        $rate = self::parseDecimal((string) ($input['fx_rate'] ?? ''), 6);
        if ($rate === null || $rate < self::FX_RATE_MIN || $rate > self::FX_RATE_MAX) {
            $errors['fx_rate'] = 'Taux USD vers EUR : entre 0,500000 et 1,500000.';
        }

        if ($errors !== []) {
            throw new ProductSettingsValidationException($errors);
        }

        return [
            'product.name' => $name,
            'product.unit_price_cents' => (string) $price,
            'product.shipping_cents' => (string) $shipping,
            'product.max_quantity' => (string) $quantity,
            'fx.usd_to_eur_rate_scaled' => (string) $rate,
        ];
    }

    /** Affichage d'un montant en centimes : 9900 -> « 99.00 ». Sans flottant. */
    public static function formatCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /** Affichage d'un taux à l'échelle 10^6 : 920000 -> « 0.920000 ». */
    public static function formatRate(int $scaled): string
    {
        return sprintf('%d.%06d', intdiv($scaled, self::FX_RATE_SCALE), $scaled % self::FX_RATE_SCALE);
    }

    /**
     * Décimal saisi (« 99 », « 99.5 », « 99,50 ») -> entier à l'échelle demandée, sans flottant.
     * Renvoie null si le format est invalide.
     */
    private static function parseDecimal(string $raw, int $digits): ?int
    {
        $value = str_replace(',', '.', trim($raw));
        if (preg_match('/\A(\d{1,7})(?:\.(\d{1,' . $digits . '}))?\z/', $value, $matches) !== 1) {
            return null;
        }
        $fraction = str_pad($matches[2] ?? '', $digits, '0');
        return ((int) $matches[1]) * (10 ** $digits) + (int) $fraction;
    }

    private function audit(string $key, ?string $old, ?string $new, string $action, string $admin): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO product_settings_audit (setting_key, old_value, new_value, action, admin_username)
             VALUES (:key, :old, :new, :action, :by)'
        );
        $statement->execute([
            ':key' => $key,
            ':old' => $old,
            ':new' => $new,
            ':action' => $action,
            ':by' => $admin,
        ]);
    }

    private static function nowUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** @return array<string,string> */
    private static function flatten(array $structured): array
    {
        $flat = [];
        foreach ($structured as $group => $values) {
            foreach ($values as $name => $value) {
                $flat[$group . '.' . $name] = (string) $value;
            }
        }
        return $flat;
    }

    /** @return array{product: array, fx: array} */
    private static function structure(array $flat): array
    {
        return [
            'product' => [
                'name' => $flat['product.name'],
                'unit_price_cents' => (int) $flat['product.unit_price_cents'],
                'shipping_cents' => (int) $flat['product.shipping_cents'],
                'currency' => 'USD',
                'max_quantity' => (int) $flat['product.max_quantity'],
            ],
            'fx' => [
                'usd_to_eur_rate_scaled' => (int) $flat['fx.usd_to_eur_rate_scaled'],
                'rate_at' => $flat['fx.rate_at'],
            ],
        ];
    }
}