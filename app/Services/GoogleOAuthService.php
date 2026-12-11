<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Session;
use App\Models\OAuthAccount;
use App\Models\User;
use PDOException;

/**
 * Handles Google OAuth 2.0 Authorization Code flow, OAuth state validation,
 * ID token claim verification, new-user registration, conflict prevention,
 * and secure Profile connect/disconnect rules.
 */
final class GoogleOAuthService
{
    public const PROVIDER = 'google';
    public const STATE_SESSION_KEY = '_google_oauth_state';
    private const STATE_TTL_SECONDS = 600;

    private GoogleClientInterface $client;
    private User $users;
    private OAuthAccount $oauthAccounts;

    public function __construct(
        ?GoogleClientInterface $client = null,
        ?User $users = null,
        ?OAuthAccount $oauthAccounts = null
    ) {
        $this->client = $client ?? new GoogleApiClientAdapter();
        $this->users = $users ?? new User();
        $this->oauthAccounts = $oauthAccounts ?? new OAuthAccount();
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * Generate a one-time CSRF state token and return the Google consent URL.
     */
    public function beginAuth(string $mode = 'auth', ?int $userId = null): string
    {
        $normalizedMode = $mode === 'link' ? 'link' : 'auth';
        $state = bin2hex(random_bytes(32));

        Session::set(self::STATE_SESSION_KEY, [
            'token'      => $state,
            'mode'       => $normalizedMode,
            'user_id'    => $normalizedMode === 'link' ? $userId : null,
            'expires_at' => time() + self::STATE_TTL_SECONDS,
        ]);

        return $this->client->createAuthUrl($state);
    }

    /**
     * Process the OAuth callback query parameters (`code`, `state`, or `error`).
     *
     * @param array<string, mixed> $query
     * @return array{success: bool, redirect: string, message: string, is_new_user?: bool}
     */
    public function handleCallback(array $query, ?int $currentUserId = null): array
    {
        $fallbackRedirect = $currentUserId !== null ? '/profile' : '/login';

        if (!$this->client->isConfigured()) {
            Session::forget(self::STATE_SESSION_KEY);
            return [
                'success'  => false,
                'redirect' => $fallbackRedirect,
                'message'  => 'Google Sign-In is not configured on this server.',
            ];
        }

        if (isset($query['error']) && (string) $query['error'] !== '') {
            Session::forget(self::STATE_SESSION_KEY);
            $errorCode = (string) $query['error'];
            return [
                'success'  => false,
                'redirect' => $fallbackRedirect,
                'message'  => $errorCode === 'access_denied'
                    ? 'Google sign-in was cancelled.'
                    : 'Google sign-in could not be completed. Please try again.',
            ];
        }

        $returnedState = trim((string) ($query['state'] ?? ''));
        $stateRecord = $this->consumeAndValidateState($returnedState, $currentUserId);
        if ($stateRecord === null) {
            return [
                'success'  => false,
                'redirect' => $fallbackRedirect,
                'message'  => 'Invalid or expired Google authentication state. Please try again.',
            ];
        }

        $mode = (string) $stateRecord['mode'];
        $targetRedirect = $mode === 'link' ? '/profile' : '/login';

        $code = trim((string) ($query['code'] ?? ''));
        if ($code === '') {
            return [
                'success'  => false,
                'redirect' => $targetRedirect,
                'message'  => 'Missing Google authorization code. Please try again.',
            ];
        }

        $payload = $this->client->verifyAuthorizationCode($code);
        if ($payload === null) {
            return [
                'success'  => false,
                'redirect' => $targetRedirect,
                'message'  => 'Could not verify your Google ID token. Please try again.',
            ];
        }

        $sub = trim((string) ($payload['sub'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $rawVerified = $payload['email_verified'] ?? false;
        $emailVerified = $rawVerified === true || $rawVerified === 1 || $rawVerified === '1' || $rawVerified === 'true';

        if ($sub === '' || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'success'  => false,
                'redirect' => $targetRedirect,
                'message'  => 'Google did not return a valid account identifier and email.',
            ];
        }

        if (!$emailVerified) {
            return [
                'success'  => false,
                'redirect' => $targetRedirect,
                'message'  => 'Your Google email address must be verified before signing in.',
            ];
        }

        if ($mode === 'link') {
            return $this->linkVerifiedAccount((int) $stateRecord['user_id'], $sub, $email);
        }

        $displayName = $this->normalizeDisplayName((string) ($payload['name'] ?? ''), $email);

        return $this->loginOrRegisterVerifiedUser($sub, $email, $displayName);
    }

    /**
     * Disconnect Google from an authenticated user's account, refusing if
     * Google is their only authentication method (no local password set).
     *
     * @return array{success: bool, message: string}
     */
    public function unlinkGoogle(int $userId): array
    {
        $existing = $this->oauthAccounts->findByUserIdAndProvider($userId, self::PROVIDER);
        if ($existing === null) {
            return [
                'success' => false,
                'message' => 'No Google account is currently connected to your profile.',
            ];
        }

        if (!$this->users->hasPassword($userId)) {
            return [
                'success' => false,
                'message' => 'Set a local password first before disconnecting your Google account.',
            ];
        }

        $this->oauthAccounts->deleteByUserIdAndProvider($userId, self::PROVIDER);

        return [
            'success' => true,
            'message' => 'Google account disconnected.',
        ];
    }

    /** @return array<string, mixed>|null */
    public function getLinkedAccount(int $userId): ?array
    {
        return $this->oauthAccounts->findByUserIdAndProvider($userId, self::PROVIDER);
    }

    /** @return array<string, mixed>|null */
    private function consumeAndValidateState(string $returnedState, ?int $currentUserId): ?array
    {
        $stored = Session::get(self::STATE_SESSION_KEY);
        Session::forget(self::STATE_SESSION_KEY);

        if ($returnedState === '' || !is_array($stored)) {
            return null;
        }

        $expectedToken = (string) ($stored['token'] ?? '');
        $expiresAt = (int) ($stored['expires_at'] ?? 0);
        $mode = (string) ($stored['mode'] ?? '');

        if ($expectedToken === '' || !hash_equals($expectedToken, $returnedState) || $expiresAt < time()) {
            return null;
        }

        if ($mode === 'link') {
            $stateUserId = $stored['user_id'] ?? null;
            if (!is_int($stateUserId) || $currentUserId === null || $stateUserId !== $currentUserId) {
                return null;
            }
        } elseif ($mode !== 'auth') {
            return null;
        }

        return $stored;
    }

    /** @return array{success: bool, redirect: string, message: string} */
    private function linkVerifiedAccount(int $userId, string $sub, string $email): array
    {
        try {
            return Database::transaction(function () use ($userId, $sub, $email): array {
                $existingBySub = $this->oauthAccounts->findByProviderUserId(self::PROVIDER, $sub);
                if ($existingBySub !== null) {
                    if ((int) $existingBySub['user_id'] === $userId) {
                        if ($existingBySub['provider_email'] !== $email) {
                            $this->oauthAccounts->updateProviderEmail((int) $existingBySub['id'], $email);
                        }
                        return [
                            'success'  => true,
                            'redirect' => '/profile',
                            'message'  => 'Your Google account is connected.',
                        ];
                    }

                    return [
                        'success'  => false,
                        'redirect' => '/profile',
                        'message'  => 'This Google account is already connected to another SplitMate account.',
                    ];
                }

                $existingForUser = $this->oauthAccounts->findByUserIdAndProvider($userId, self::PROVIDER);
                if ($existingForUser !== null) {
                    return [
                        'success'  => false,
                        'redirect' => '/profile',
                        'message'  => 'Another Google account is already connected. Disconnect it first.',
                    ];
                }

                $this->oauthAccounts->create($userId, self::PROVIDER, $sub, $email);

                return [
                    'success'  => true,
                    'redirect' => '/profile',
                    'message'  => 'Google account connected successfully.',
                ];
            });
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return [
                    'success'  => false,
                    'redirect' => '/profile',
                    'message'  => 'This Google account could not be linked because it is already connected.',
                ];
            }
            throw $e;
        }
    }

    /** @return array{success: bool, redirect: string, message: string, is_new_user?: bool} */
    private function loginOrRegisterVerifiedUser(string $sub, string $email, string $displayName): array
    {
        $linked = $this->oauthAccounts->findByProviderUserId(self::PROVIDER, $sub);
        if ($linked !== null) {
            $user = $this->users->findById((int) $linked['user_id']);
            if ($user === null) {
                return [
                    'success'  => false,
                    'redirect' => '/login',
                    'message'  => 'Your linked account could not be found.',
                ];
            }

            if ($linked['provider_email'] !== $email) {
                $this->oauthAccounts->updateProviderEmail((int) $linked['id'], $email);
            }

            Auth::login((int) $user['id']);

            return [
                'success'     => true,
                'redirect'    => '/dashboard',
                'message'     => 'Welcome back!',
                'is_new_user' => false,
            ];
        }

        // Prevent silent account merging when an Email/Password account already uses this email.
        $existingUser = $this->users->findByEmail($email);
        if ($existingUser !== null) {
            return [
                'success'  => false,
                'redirect' => '/login',
                'message'  => 'An account with this email already exists. Log in with your email and password, then connect Google from Profile.',
            ];
        }

        try {
            $userId = Database::transaction(function () use ($displayName, $email, $sub): int {
                $newUserId = $this->users->createWithoutPassword($displayName, $email);
                $this->oauthAccounts->create($newUserId, self::PROVIDER, $sub, $email);

                return $newUserId;
            });
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return [
                    'success'  => false,
                    'redirect' => '/login',
                    'message'  => 'An account with this email already exists. Log in with your email and password, then connect Google from Profile.',
                ];
            }
            throw $e;
        }

        Auth::login($userId);

        return [
            'success'     => true,
            'redirect'    => '/dashboard',
            'message'     => 'Your SplitMate account has been created with Google!',
            'is_new_user' => true,
        ];
    }

    private function normalizeDisplayName(string $name, string $email): string
    {
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $name));
        if (mb_strlen($cleaned, 'UTF-8') < 2) {
            $local = strstr($email, '@', true) ?: 'SplitMate User';
            $cleaned = trim((string) preg_replace('/[^a-zA-Z0-9 \-\']+/', ' ', $local));
        }
        if (mb_strlen($cleaned, 'UTF-8') < 2) {
            $cleaned = 'SplitMate User';
        }
        if (mb_strlen($cleaned, 'UTF-8') > 100) {
            $cleaned = mb_substr($cleaned, 0, 100, 'UTF-8');
        }

        return $cleaned;
    }
}
