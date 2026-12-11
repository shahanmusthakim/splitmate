<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Data-access model for the `users` table.
 * All queries use PDO prepared statements exclusively.
 */
final class User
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

    /** @return array<string, mixed>|null Public user fields (excludes password_hash). */
    public function findById(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, full_name, email, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed>|null Public user fields (excludes password_hash). */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, full_name, email, created_at, updated_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed>|null Includes password_hash for authentication checks. */
    public function findByEmailWithPassword(string $email): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, full_name, email, password_hash, created_at, updated_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed>|null Includes password_hash for password-change verification. */
    public function findByIdWithPassword(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id, full_name, email, password_hash, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT 1 FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $fullName, string $email, string $passwordHash): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO users (full_name, email, password_hash)
             VALUES (:full_name, :email, :password_hash)'
        );
        $stmt->execute([
            'full_name'     => trim($fullName),
            'email'         => strtolower(trim($email)),
            'password_hash' => $passwordHash,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function createWithoutPassword(string $fullName, string $email): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO users (full_name, email, password_hash)
             VALUES (:full_name, :email, NULL)'
        );
        $stmt->execute([
            'full_name' => trim($fullName),
            'email'     => strtolower(trim($email)),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function hasPassword(int $id): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT password_hash FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();

        return is_string($hash) && $hash !== '';
    }

    public function updateName(int $id, string $fullName): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users
             SET full_name = :full_name, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        return $stmt->execute([
            'full_name' => trim($fullName),
            'id'        => $id,
        ]);
    }

    public function updatePassword(int $id, string $passwordHash): bool
    {
        $stmt = $this->db()->prepare(
            'UPDATE users
             SET password_hash = :password_hash, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        return $stmt->execute([
            'password_hash' => $passwordHash,
            'id'            => $id,
        ]);
    }
}
