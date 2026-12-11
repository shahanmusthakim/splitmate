<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Services\GoogleOAuthService;

/**
 * Handles Google OAuth 2.0 redirect, callback, and authenticated Profile linking/unlinking.
 */
final class GoogleAuthController extends BaseController
{
    private GoogleOAuthService $oauth;

    public function __construct(?GoogleOAuthService $oauth = null)
    {
        $this->oauth = $oauth ?? new GoogleOAuthService();
    }

    public function redirectToGoogle(Request $request): void
    {
        if (!$this->oauth->isConfigured()) {
            Session::flash('error', 'Google Sign-In is not configured on this server.');
            $this->redirect('/login');
            return;
        }

        $url = $this->oauth->beginAuth('auth', null);
        $this->redirectExternal($url);
    }

    public function callback(Request $request): void
    {
        $query = [
            'code'  => $request->query('code', ''),
            'state' => $request->query('state', ''),
            'error' => $request->query('error', ''),
        ];

        $result = $this->oauth->handleCallback($query, Auth::id());
        Session::flash($result['success'] ? 'success' : 'error', $result['message']);
        $this->redirect($result['redirect']);
    }

    public function connect(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        if (!$this->oauth->isConfigured()) {
            Session::flash('error', 'Google Sign-In is not configured on this server.');
            $this->redirect('/profile');
            return;
        }

        $url = $this->oauth->beginAuth('link', $userId);
        $this->redirectExternal($url);
    }

    public function disconnect(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $result = $this->oauth->unlinkGoogle($userId);
        Session::flash($result['success'] ? 'success' : 'error', $result['message']);
        $this->redirect('/profile');
    }

    private function redirectExternal(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme !== 'https' || ($host !== 'accounts.google.com' && !str_ends_with($host, '.google.com'))) {
            Session::flash('error', 'Invalid Google authorization redirect URL.');
            $this->redirect(Auth::check() ? '/profile' : '/login');
            return;
        }

        if (!headers_sent()) {
            header('Location: ' . $url);
        }

        if (!defined('SPLITMATE_TESTING')) {
            exit;
        }

        throw new HttpException(302, 'Redirecting to Google.');
    }
}
