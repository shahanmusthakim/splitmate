<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;

/**
 * Displays and updates the authenticated user's profile and password.
 */
final class ProfileController extends BaseController
{
    private AuthService $auth;

    public function __construct(?AuthService $auth = null)
    {
        $this->auth = $auth ?? new AuthService();
    }

    public function show(Request $request): void
    {
        $user = Auth::user();
        if ($user === null) {
            throw new HttpException(401);
        }

        View::render('profile/show', [
            'title'  => 'Profile — ' . Config::get('app.name', 'SplitMate'),
            'user'   => $user,
            'errors' => Session::pullErrors(),
            'old'    => Session::pullOldInput(),
        ]);
    }

    public function update(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $input = $request->all();
        $result = $this->auth->updateProfile($userId, $input);

        if (!$result['success']) {
            $this->redirectWithErrors(
                '/profile',
                $result['errors'],
                $input,
                'Could not update your profile.'
            );
            return;
        }

        Session::flash('success', 'Profile updated successfully.');
        $this->redirect('/profile');
    }

    public function updatePassword(Request $request): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            throw new HttpException(401);
        }

        $result = $this->auth->changePassword($userId, $request->all());

        if (!$result['success']) {
            $this->redirectWithErrors(
                '/profile',
                $result['errors'],
                [],
                'Could not change your password. Please check the errors below.'
            );
            return;
        }

        Session::flash('success', 'Your password has been updated.');
        $this->redirect('/profile');
    }
}
