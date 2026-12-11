<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for `oauth_accounts`.
 * Stores verified third-party provider identities (e.g., Google `sub`).
 * Access tokens and refresh tokens are intentionally never persisted.
 */
final class OAuthAccount
{
    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }

    /** @return array<string, mixed>|null */
    public function findByProviderUserId(string $provider, string $providerUserId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, provider, provider_user_id, provider_email, created_at, updated_at
             FROM oauth_accounts
             WHERE provider = :provider AND provider_user_id = :provider_user_id
             LIMIT 1'
        );
        $stmt->execute([
            'provider'         => strtolower(trim($provider)),
            'provider_user_id' => trim($providerUserId),
        ]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByUserIdAndProvider(int $userId, string $provider): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, user_id, provider, provider_user_id, provider_email, created_at, updated_at
             FROM oauth_accounts
             WHERE user_id = :user_id AND provider = :provider
             LIMIT 1'
        );
        $stmt->execute([
            'user_id'  => $userId,
            'provider' => strtolower(trim($provider)),
        ]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function create(int $userId, string $provider, string $providerUserId, string $providerEmail): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO oauth_accounts (user_id, provider, provider_user_id, provider_email)
             VALUES (:user_id, :provider, :provider_user_id, :provider_email)'
        );
        $stmt->execute([
            'user_id'          => $userId,
            'provider'         => strtolower(trim($provider)),
            'provider_user_id' => trim($providerUserId),
            'provider_email'   => strtolower(trim($providerEmail)),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function updateProviderEmail(int $id, string $providerEmail): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE oauth_accounts
             SET provider_email = :provider_email, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        return $stmt->execute([
            'provider_email' => strtolower(trim($providerEmail)),
            'id'             => $id,
        ]);
    }

    public function deleteByUserIdAndProvider(int $userId, string $provider): bool
    {
        $stmt = $this->db()->prepare(
            'DELETE FROM oauth_accounts
             WHERE user_id = :user_id AND provider = :provider'
        );
        $stmt->execute([
            'user_id'  => $userId,
            'provider' => strtolower(trim($provider)),
        ]);

        return $stmt->rowCount() > 0;
    }
}
