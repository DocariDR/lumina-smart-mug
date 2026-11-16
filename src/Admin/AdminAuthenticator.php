<?php
declare(strict_types=1);
namespace Lumina\Admin;
use RuntimeException;
final class AdminAuthenticator
{
    private const DUMMY_PASSWORD_HASH = '$2y$10$JPplbH1DZ6yNu4MvCulpdOuDgIUg4TLDKStkXypW3fhJS/jhnauJm';

    public function __construct(
        private readonly string $username,
        private readonly string $passwordHash,
    ) {
        if ($this->username === '' || $this->passwordHash === '' || str_starts_with($this->passwordHash, 'REPLACE_')) {
            throw new RuntimeException('Compte administrateur non configuré.');
        }
    }
    public function username(): string
    {
        return $this->username;
    }
    public function verify(string $username, string $password): bool
    {
        $usernameMatches = hash_equals($this->username, trim($username));
        $hash = $usernameMatches ? $this->passwordHash : self::DUMMY_PASSWORD_HASH;
        $passwordMatches = password_verify($password, $hash);
        return $usernameMatches && $passwordMatches;
    }
}