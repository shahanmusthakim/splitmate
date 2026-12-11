<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\User;
use App\Services\AuthService;
use App\Services\GoogleOAuthService;

/**
 * Displays and updates the authenticated user's profile and password.
 */
final class ProfileController extends BaseController
{
    private AuthService $auth;
    private GoogleOAuthService $google;
    private User $users;

    public function __construct(
        ?AuthService $auth = null,
        ?GoogleOAuthService $google = null,
        ?User $users = null
    ) {
        $this->auth = $auth ?? new AuthService();
        $this->google = $google ?? new GoogleOAuthService();
        $this->users = $users ?? new User();
    }

    public function show(Request $request): void
    {
        $user = Auth::user();
        if ($user === null) {
            throw new HttpException(401);
        }

        $userId = (int) $user['id'];

        View::render('profile/show', [
            'title'         => 'Profile — ' . Config::get('app.name', 'SplitMate'),
            'user'          => $user,
            'hasPassword'   => $this->users->hasPassword($userId),
            'googleAccount' => $this->google->getLinkedAccount($userId),
            'googleEnabled' => $this->google->isConfigured(),
            'errors'        => Session::pullErrors(),
            'old'           => Session::pullOldInput(),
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
