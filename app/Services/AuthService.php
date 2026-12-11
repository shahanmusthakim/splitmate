<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Session;
use App\Helpers\Validator;
use App\Models\User;
use PDOException;

/**
 * Encapsulates authentication, registration, and profile business logic.
 */
final class AuthService
{
    private User $users;

    public function __construct(?User $users = null)
    {
        $this->users = $users ?? new User();
    }

    /**
     * Register a new user account.
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, user_id: ?int, errors: array<string, string>}
     */
    public function register(array $input): array
    {
        $errors = Validator::validateSignup($input);
        if ($errors !== []) {
            return ['success' => false, 'user_id' => null, 'errors' => $errors];
        }

        $fullName = trim((string) $input['full_name']);
        $email = strtolower(trim((string) $input['email']));
        $password = (string) $input['password'];

        if ($this->users->emailExists($email)) {
            return [
                'success' => false,
                'user_id' => null,
                'errors'  => ['email' => 'An account with this email already exists.'],
            ];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $userId = $this->users->create($fullName, $email, $hash);
        } catch (PDOException $exception) {
            // Handle rare race condition if two signups submit the same email simultaneously.
            if ($exception->getCode() === '23000') {
                return [
                    'success' => false,
                    'user_id' => null,
                    'errors'  => ['email' => 'An account with this email already exists.'],
                ];
            }
            throw $exception;
        }

        return ['success' => true, 'user_id' => $userId, 'errors' => []];
    }

    /**
     * Authenticate a user with email and password.
     * Always returns a generic error message on credential mismatch.
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, user_id: ?int, errors: array<string, string>, message: ?string}
     */
    public function attemptLogin(array $input): array
    {
        $errors = Validator::validateLogin($input);
        if ($errors !== []) {
            return [
                'success' => false,
                'user_id' => null,
                'errors'  => $errors,
                'message' => null,
            ];
        }

        $email = strtolower(trim((string) $input['email']));
        $password = (string) $input['password'];

        $user = $this->users->findByEmailWithPassword($email);

        if ($user === null || empty($user['password_hash']) || !password_verify($password, (string) $user['password_hash'])) {
            return [
                'success' => false,
                'user_id' => null,
                'errors'  => [],
                'message' => 'Invalid email or password.',
            ];
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        Auth::login((int) $user['id']);

        return [
            'success' => true,
            'user_id' => (int) $user['id'],
            'errors'  => [],
            'message' => null,
        ];
    }

    public function logout(): void
    {
        Auth::logout();
    }

    /**
     * Update the authenticated user's profile display name.
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, errors: array<string, string>}
     */
    public function updateProfile(int $userId, array $input): array
    {
        $errors = Validator::validateProfileUpdate($input);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        $this->users->updateName($userId, trim((string) $input['full_name']));
        Auth::resetCache();

        return ['success' => true, 'errors' => []];
    }

    /**
     * Verify current password and update to a new strong password.
     *
     * @param array<string, mixed> $input
     * @return array{success: bool, errors: array<string, string>}
     */
    public function changePassword(int $userId, array $input): array
    {
        $user = $this->users->findByIdWithPassword($userId);
        if ($user === null) {
            return ['success' => false, 'errors' => ['current_password' => 'Account could not be verified.']];
        }

        $hasExistingPassword = is_string($user['password_hash'] ?? null) && $user['password_hash'] !== '';
        $errors = $hasExistingPassword
            ? Validator::validatePasswordChange($input)
            : Validator::validatePasswordSet($input);

        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        if ($hasExistingPassword && !password_verify((string) $input['current_password'], (string) $user['password_hash'])) {
            return [
                'success' => false,
                'errors'  => ['current_password' => 'Your current password is incorrect.'],
            ];
        }

        $newHash = password_hash((string) $input['new_password'], PASSWORD_DEFAULT);
        $this->users->updatePassword($userId, $newHash);

        if (session_status() === PHP_SESSION_ACTIVE) {
            Session::regenerate();
        }
        Csrf::regenerate();

        return ['success' => true, 'errors' => []];
    }
}
