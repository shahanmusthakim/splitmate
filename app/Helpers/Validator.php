<?php

declare(strict_types=1);

namespace App\Helpers;

use DateTimeImmutable;

/**
 * Server-side input validation helpers matching docs/REQUIREMENTS.md §8.
 */
final class Validator
{
    /**
     * Validate settlement input (REQUIREMENTS §8.5).
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, paid_to: ?int, amount_cents: ?int, settlement_date: string}
     */
    public static function validateSettlement(array $input): array
    {
        $errors = [];

        $paidToRaw = (string) ($input['paid_to'] ?? '');
        $paidTo = ctype_digit($paidToRaw) && (int) $paidToRaw > 0 ? (int) $paidToRaw : null;
        if ($paidTo === null) {
            $errors['paid_to'] = 'Please select the member you are paying.';
        }

        $amountRaw = $input['amount'] ?? '';
        $amountCents = Money::parsePositiveCents(is_string($amountRaw) || is_int($amountRaw) ? $amountRaw : '');
        if ($amountCents === null) {
            $errors['amount'] = 'Enter a valid amount greater than 0.00 (max 2 decimal places).';
        }

        $settlementDate = trim((string) ($input['settlement_date'] ?? ''));
        if ($settlementDate === '') {
            $errors['settlement_date'] = 'Settlement date is required.';
        } else {
            $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $settlementDate);
            if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $settlementDate) {
                $errors['settlement_date'] = 'Please enter a valid date (YYYY-MM-DD).';
            }
        }

        return [
            'errors'          => $errors,
            'paid_to'         => $paidTo,
            'amount_cents'    => $amountCents,
            'settlement_date' => $settlementDate,
        ];
    }
    /**
     * Validate expense creation/update input (REQUIREMENTS §8.4).
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, amount_cents: ?int, paid_by: ?int, participant_ids: array<int, int>}
     */
    public static function validateExpense(array $input): array
    {
        $errors = [];

        $description = trim((string) ($input['description'] ?? ''));
        $descLength = mb_strlen($description, 'UTF-8');
        if ($descLength === 0) {
            $errors['description'] = 'Description is required.';
        } elseif ($descLength < 2 || $descLength > 255) {
            $errors['description'] = 'Description must be between 2 and 255 characters.';
        }

        $amountRaw = $input['amount'] ?? '';
        $amountCents = Money::parsePositiveCents(is_string($amountRaw) || is_int($amountRaw) ? $amountRaw : '');
        if ($amountCents === null) {
            $errors['amount'] = 'Enter a valid amount between 0.01 and 999,999.99 (max 2 decimal places).';
        }

        $expenseDate = trim((string) ($input['expense_date'] ?? ''));
        if ($expenseDate === '') {
            $errors['expense_date'] = 'Expense date is required.';
        } else {
            $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $expenseDate);
            if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $expenseDate) {
                $errors['expense_date'] = 'Please enter a valid date (YYYY-MM-DD).';
            }
        }

        $paidByRaw = trim((string) ($input['paid_by'] ?? ''));
        $paidBy = null;
        if ($paidByRaw !== '' && strtolower($paidByRaw) !== 'group' && strtolower($paidByRaw) !== 'pool') {
            if (ctype_digit($paidByRaw) && (int) $paidByRaw > 0) {
                $paidBy = (int) $paidByRaw;
            } else {
                $errors['paid_by'] = 'Please choose Group Balance or a valid member.';
            }
        }

        $allowedCategories = ['food', 'electricity', 'gas', 'internet', 'rent', 'transportation', 'maintenance', 'supplies', 'other'];
        $categoryRaw = strtolower(trim((string) ($input['category'] ?? 'other')));
        $category = $categoryRaw === '' ? 'other' : $categoryRaw;
        if (!in_array($category, $allowedCategories, true)) {
            $errors['category'] = 'Please select a valid expense category.';
        }

        $rawParticipants = $input['participants'] ?? [];
        $participantIds = [];
        $invalidParticipant = false;

        if (!is_array($rawParticipants)) {
            $invalidParticipant = true;
        } else {
            foreach ($rawParticipants as $pid) {
                $strPid = is_scalar($pid) ? (string) $pid : '';
                if (!ctype_digit($strPid) || (int) $strPid < 1) {
                    $invalidParticipant = true;
                    break;
                }
                $intPid = (int) $strPid;
                if (!in_array($intPid, $participantIds, true)) {
                    $participantIds[] = $intPid;
                }
            }
        }

        if ($invalidParticipant) {
            $errors['participants'] = 'Invalid participant selection.';
        } elseif ($participantIds === []) {
            $errors['participants'] = 'Select at least one participant.';
        } elseif ($amountCents !== null && $amountCents < count($participantIds)) {
            $errors['amount'] = sprintf(
                'Amount must be at least %s to split among %d participants.',
                Money::toDecimal(count($participantIds)),
                count($participantIds)
            );
        }

        return [
            'errors'          => $errors,
            'amount_cents'    => $amountCents,
            'paid_by'         => $paidBy,
            'category'        => $category,
            'participant_ids' => $participantIds,
        ];
    }

    /**
     * Validate group details, group type, and lifecycle dates.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateGroup(array $input, bool $isCreate = true): array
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

        if ($isCreate && array_key_exists('group_type', $input)) {
            $groupType = trim((string) $input['group_type']);
            if (!in_array($groupType, ['one_time', 'monthly'], true)) {
                $errors['group_type'] = 'Group type must be one-time or monthly.';
            }
        }

        $startDate = '';
        if ($isCreate && array_key_exists('start_date', $input) && trim((string) $input['start_date']) !== '') {
            $startDate = trim((string) $input['start_date']);
            if ($err = self::validateCalendarDate($startDate, 'Start date')) {
                $errors['start_date'] = $err;
            }
        } elseif (!$isCreate && !empty($input['existing_start_date'])) {
            $startDate = (string) $input['existing_start_date'];
        } else {
            $startDate = date('Y-m-d');
        }

        if (array_key_exists('end_date', $input) && trim((string) $input['end_date']) !== '') {
            $endDate = trim((string) $input['end_date']);
            if ($err = self::validateCalendarDate($endDate, 'End date')) {
                $errors['end_date'] = $err;
            } elseif (!isset($errors['start_date']) && $endDate < $startDate) {
                $errors['end_date'] = 'End date must be on or after the start date.';
            }
        }

        return $errors;
    }

    public static function validateCalendarDate(mixed $raw, string $fieldLabel = 'Date'): ?string
    {
        $dateStr = is_string($raw) ? trim($raw) : '';
        if ($dateStr === '') {
            return "{$fieldLabel} is required.";
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr);
        if ($parsed === false || $parsed->format('Y-m-d') !== $dateStr) {
            return 'Please enter a valid date (YYYY-MM-DD).';
        }

        return null;
    }

    public static function validateMonthKey(mixed $raw): ?string
    {
        $key = is_string($raw) ? trim($raw) : '';
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $key)) {
            return 'Please enter a valid month in YYYY-MM format.';
        }

        return null;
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

    /**
     * Validate group deposit input (admin-only deposit into group pool).
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, user_id: ?int, amount_cents: ?int, deposit_date: string, payment_method: ?string, note: ?string}
     */
    public static function validateDeposit(array $input): array
    {
        $errors = [];

        $userRaw = trim((string) ($input['user_id'] ?? ''));
        $userId = ctype_digit($userRaw) && (int) $userRaw > 0 ? (int) $userRaw : null;
        if ($userId === null) {
            $errors['user_id'] = 'Please select the member making the deposit.';
        }

        $amountRaw = $input['amount'] ?? '';
        $amountCents = Money::parsePositiveCents(is_string($amountRaw) || is_int($amountRaw) ? $amountRaw : '');
        if ($amountCents === null) {
            $errors['amount'] = 'Enter a valid amount between 0.01 and 999,999.99 (max 2 decimal places).';
        }

        $depositDate = trim((string) ($input['deposit_date'] ?? ''));
        if ($err = self::validateCalendarDate($depositDate, 'Deposit date')) {
            $errors['deposit_date'] = $err;
        }

        $methodRaw = trim((string) ($input['payment_method'] ?? ''));
        if (mb_strlen($methodRaw, 'UTF-8') > 50) {
            $errors['payment_method'] = 'Payment method must be 50 characters or fewer.';
        }

        $noteRaw = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($noteRaw, 'UTF-8') > 255) {
            $errors['note'] = 'Note must be 255 characters or fewer.';
        }

        return [
            'errors'         => $errors,
            'user_id'        => $userId,
            'amount_cents'   => $amountCents,
            'deposit_date'   => $depositDate,
            'payment_method' => $methodRaw !== '' ? $methodRaw : null,
            'note'           => $noteRaw !== '' ? $noteRaw : null,
        ];
    }

    /**
     * Validate individual member expense / fine / penalty / extra bill input.
     *
     * @param array<string, mixed> $input
     * @return array{errors: array<string, string>, user_id: ?int, expense_type: string, description: string, amount_cents: ?int, expense_date: string}
     */
    public static function validateIndividualExpense(array $input): array
    {
        $errors = [];

        $userRaw = trim((string) ($input['user_id'] ?? ''));
        $userId = ctype_digit($userRaw) && (int) $userRaw > 0 ? (int) $userRaw : null;
        if ($userId === null) {
            $errors['user_id'] = 'Please select the group member for this individual charge.';
        }

        $allowedTypes = ['fine', 'penalty', 'extra_bill', 'custom'];
        $typeRaw = strtolower(trim((string) ($input['expense_type'] ?? 'extra_bill')));
        $expenseType = $typeRaw === '' ? 'extra_bill' : $typeRaw;
        if (!in_array($expenseType, $allowedTypes, true)) {
            $errors['expense_type'] = 'Please select a valid individual expense type.';
        }

        $description = trim((string) ($input['description'] ?? ''));
        $descLength = mb_strlen($description, 'UTF-8');
        if ($descLength === 0) {
            $errors['description'] = 'Description is required.';
        } elseif ($descLength < 2 || $descLength > 255) {
            $errors['description'] = 'Description must be between 2 and 255 characters.';
        }

        $amountRaw = $input['amount'] ?? '';
        $amountCents = Money::parsePositiveCents(is_string($amountRaw) || is_int($amountRaw) ? $amountRaw : '');
        if ($amountCents === null) {
            $errors['amount'] = 'Enter a valid amount between 0.01 and 999,999.99 (max 2 decimal places).';
        }

        $expenseDate = trim((string) ($input['expense_date'] ?? ''));
        if ($err = self::validateCalendarDate($expenseDate, 'Expense date')) {
            $errors['expense_date'] = $err;
        }

        return [
            'errors'       => $errors,
            'user_id'      => $userId,
            'expense_type' => $expenseType,
            'description'  => $description,
            'amount_cents' => $amountCents,
            'expense_date' => $expenseDate,
        ];
    }

    /**
     * Validate an optional YYYY-MM-DD query filter date; returns '' if invalid
     * so malformed user query strings never trigger MySQL strict DATE errors.
     */
    public static function sanitizeDateFilter(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);

        return ($parsed !== false && $parsed->format('Y-m-d') === $trimmed) ? $trimmed : '';
    }
}
