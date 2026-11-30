<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Server-side input validation helpers matching docs/REQUIREMENTS.md §8.
 */
final class Validator
{
    /**
     * Validate group name and description (REQUIREMENTS §8.3).
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateGroup(array $input): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $nameLength = mb_strlen($name, 'UTF-8');

        if ($nameLength === 0) {
            $errors['name'] = 'Group name is required.';
        } elseif ($nameLength < 2 || $nameLength > 100) {
            $errors['name'] = 'Group name must be between 2 and 100 characters.';
        }

        if (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Description must be 500 characters or fewer.';
        }

        return $errors;
    }
    /**
     * Validate user registration input.
     *
     * @param array<string, mixed> $input
     * @return array<string, string> Field-keyed error messages (empty when valid)
     */
    public static function validateSignup(array $input): array
    {
        $errors = [];

        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if ($err = self::validateFullName($fullName)) {
            $errors['full_name'] = $err;
        }

        if ($err = self::validateEmail($email)) {
            $errors['email'] = $err;
        }

        if ($err = self::validateStrongPassword($password)) {
            $errors['password'] = $err;
        }

        if ($confirm === '') {
            $errors['confirm_password'] = 'Please confirm your password.';
        } elseif ($password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        return $errors;
    }

    /**
     * Validate login input.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateLogin(array $input): array
    {
        $errors = [];

        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        if ($err = self::validateEmail($email)) {
            $errors['email'] = $err;
        }

        if ($password === '') {
            $errors['password'] = 'Please enter your password.';
        }

        return $errors;
    }

    /**
     * Validate profile update input (name only; email is immutable in MVP).
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateProfileUpdate(array $input): array
    {
        $errors = [];
        $fullName = trim((string) ($input['full_name'] ?? ''));

        if ($err = self::validateFullName($fullName)) {
            $errors['full_name'] = $err;
        }

        return $errors;
    }

    /**
     * Validate password change input.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validatePasswordChange(array $input): array
    {
        $errors = [];

        $current = (string) ($input['current_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if ($current === '') {
            $errors['current_password'] = 'Please enter your current password.';
        }

        if ($err = self::validateStrongPassword($newPassword)) {
            $errors['new_password'] = $err;
        }

        if ($confirm === '') {
            $errors['confirm_password'] = 'Please confirm your new password.';
        } elseif ($newPassword !== $confirm) {
            $errors['confirm_password'] = 'New passwords do not match.';
        }

        return $errors;
    }

    public static function validateFullName(string $fullName): ?string
    {
        $length = mb_strlen($fullName, 'UTF-8');

        if ($length === 0) {
            return 'Full name is required.';
        }

        if ($length < 2 || $length > 100) {
            return 'Full name must be between 2 and 100 characters.';
        }

        if (!preg_match("/^[\p{L}\s'-]+$/u", $fullName)) {
            return 'Full name may only contain letters, spaces, hyphens, and apostrophes.';
        }

        return null;
    }

    public static function validateEmail(string $email): ?string
    {
        if ($email === '') {
            return 'Email address is required.';
        }

        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Please enter a valid email address.';
        }

        return null;
    }

    public static function validateStrongPassword(string $password): ?string
    {
        if ($password === '') {
            return 'Password is required.';
        }

        if (
            strlen($password) < 8
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password)
        ) {
            return 'Password must be at least 8 characters with one uppercase letter, one lowercase letter, and one digit.';
        }

        return null;
    }
}
