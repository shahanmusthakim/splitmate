<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Abstraction over the Google OAuth 2.0 client so production uses Google\Client
 * while unit tests can inject deterministic mocks without external HTTP calls.
 */
interface GoogleClientInterface
{
    public function isConfigured(): bool;

    public function createAuthUrl(string $state): string;

    /**
     * Exchange an authorization code for tokens and return the verified ID token claims
     * (`sub`, `email`, `email_verified`, `name`, etc.), or null if verification fails.
     *
     * @return array<string, mixed>|null
     */
    public function verifyAuthorizationCode(string $code): ?array;
}
