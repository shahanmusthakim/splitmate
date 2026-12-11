<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use Google\Client as GoogleClient;
use Throwable;

/**
 * Production Google OAuth 2.0 adapter backed by google/apiclient.
 */
final class GoogleApiClientAdapter implements GoogleClientInterface
{
    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;

    public function __construct(?string $clientId = null, ?string $clientSecret = null, ?string $redirectUri = null)
    {
        $this->clientId = trim((string) ($clientId ?? Config::get('app.google.client_id', '')));
        $this->clientSecret = trim((string) ($clientSecret ?? Config::get('app.google.client_secret', '')));
        $this->redirectUri = trim((string) ($redirectUri ?? Config::get('app.google.redirect_uri', '')));
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== ''
            && $this->clientSecret !== ''
            && $this->redirectUri !== ''
            && class_exists(GoogleClient::class);
    }

    public function createAuthUrl(string $state): string
    {
        $client = $this->buildClient();
        $client->setState($state);

        return $client->createAuthUrl();
    }

    /** @return array<string, mixed>|null */
    public function verifyAuthorizationCode(string $code): ?array
    {
        if (trim($code) === '' || !$this->isConfigured()) {
            return null;
        }

        try {
            $client = $this->buildClient();
            $token = $client->fetchAccessTokenWithAuthCode($code);

            if (!is_array($token) || isset($token['error']) || empty($token['id_token'])) {
                Logger::warning('Google OAuth token exchange returned an error or missing id_token.');
                return null;
            }

            $payload = $client->verifyIdToken((string) $token['id_token']);

            return is_array($payload) ? $payload : null;
        } catch (Throwable $e) {
            Logger::warning('Google OAuth token verification exception', ['message' => $e->getMessage()]);
            return null;
        }
    }

    private function buildClient(): GoogleClient
    {
        $client = new GoogleClient();
        $client->setClientId($this->clientId);
        $client->setClientSecret($this->clientSecret);
        $client->setRedirectUri($this->redirectUri);
        $client->setScopes(['openid', 'email', 'profile']);
        $client->setAccessType('online');
        $client->setPrompt('select_account');

        return $client;
    }
}
