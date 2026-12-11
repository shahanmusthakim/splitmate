<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\GoogleOAuthService;

/**
 * Handles user registration, login, and logout.
 */
final class AuthController extends BaseController
{
    private AuthService $auth;
    private GoogleOAuthService $google;

    public function __construct(?AuthService $auth = null, ?GoogleOAuthService $google = null)
    {
        $this->auth = $auth ?? new AuthService();
        $this->google = $google ?? new GoogleOAuthService();
    }

    public function showSignup(Request $request): void
    {
        View::render('auth/signup', [
            'title'         => 'Sign up — ' . Config::get('app.name', 'SplitMate'),
            'errors'        => Session::pullErrors(),
            'old'           => Session::pullOldInput(),
            'googleEnabled' => $this->google->isConfigured(),
        ]);
    }

    public function signup(Request $request): void
    {
        $input = $request->all();
        $result = $this->auth->register($input);

        if (!$result['success']) {
            $this->redirectWithErrors(
                '/signup',
                $result['errors'],
                $input,
                'Please fix the highlighted errors below.'
            );
            return;
        }

        Session::flash('success', 'Your account has been created! Please log in.');
        $this->redirect('/login');
    }

    public function showLogin(Request $request): void
    {
        View::render('auth/login', [
            'title'         => 'Log in — ' . Config::get('app.name', 'SplitMate'),
            'errors'        => Session::pullErrors(),
            'old'           => Session::pullOldInput(),
            'googleEnabled' => $this->google->isConfigured(),
        ]);
    }

    public function login(Request $request): void
    {
        $input = $request->all();
        $result = $this->auth->attemptLogin($input);

        if (!$result['success']) {
            $this->redirectWithErrors(
                '/login',
                $result['errors'],
                $input,
                $result['message']
            );
            return;
        }

        Session::flash('success', 'Welcome back!');
        $this->redirect('/dashboard');
    }

    public function logout(Request $request): void
    {
        $this->auth->logout();

        // Start a fresh anonymous session so the logout confirmation banner can be shown.
        if (session_status() === PHP_SESSION_NONE && !defined('SPLITMATE_TESTING')) {
            Session::start(Config::get('app.session'), $request->isSecure());
        }
        Session::flash('info', 'You have been logged out.');

        $this->redirect('/login');
    }
}
