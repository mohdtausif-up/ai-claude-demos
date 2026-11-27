<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\GoogleOAuth;
use App\Services\Mailer;

/** Owner authentication: Google OAuth only (FR-A1). Password login is never offered to owners. */
final class AuthController
{
    public static function devLoginEnabled(): bool
    {
        return is_local() && env('DEV_LOGIN', 'false') === 'true';
    }

    public function login(): void
    {
        \App\Services\Referrals::capture();
        if (Auth::user()) {
            redirect('/dashboard');
        }
        render('auth/login', [
            'title' => 'Sign in — BizPage',
            'google' => GoogleOAuth::configured(),
            'socials' => \App\Services\SocialLogin\SocialLogin::enabledProviders(),
            'social_names' => \App\Services\SocialLogin\SocialLogin::PROVIDERS,
            'dev' => self::devLoginEnabled(),
            'error' => Session::flash('error'),
        ], 'layouts/marketing');
    }

    public function google(): void
    {
        if (!GoogleOAuth::configured()) {
            Session::flash('error', 'Google sign-in is not configured yet.');
            redirect('/login');
        }
        Session::forget('oauth_purpose');
        redirect(GoogleOAuth::authUrl());
    }

    public function googleCallback(): void
    {
        if (isset($_GET['error'])) {
            if (Session::get('oauth_purpose') === 'visitor') {
                Session::forget('oauth_purpose');
                redirect('/' . Session::get('visitor_return', ''));
            }
            Session::flash('error', 'Google sign-in was cancelled.');
            redirect('/login');
        }
        try {
            $p = GoogleOAuth::handleCallback((string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''));
        } catch (\Throwable $e) {
            error_log('OAuth: ' . $e->getMessage());
            Session::flash('error', 'We could not sign you in with Google. Please try again.');
            redirect('/login');
        }
        if (Session::get('oauth_purpose') === 'visitor') {
            VisitorAuthController::completeGoogle($p);
        }
        $this->complete('google', $p['uid'], $p['email'], $p['name'], $p['avatar']);
    }

    /** Local development only: sign in as any email without Google. */
    public function devLogin(): void
    {
        if (!self::devLoginEnabled()) {
            not_found();
        }
        Csrf::check();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter a valid email.');
            redirect('/login');
        }
        $this->complete('dev', $email, $email, ucfirst(strtok($email, '@')), null);
    }

    public function logout(): void
    {
        Csrf::check();
        Auth::logoutOwner();
        redirect('/');
    }

    private function complete(string $provider, string $uid, string $email, string $name, ?string $avatar): never
    {
        $u = Auth::findOrCreateFromIdentity($provider, $uid, $email, $name, $avatar);
        $this->finishResolved($provider, $u);
    }

    /**
     * Finishes an owner sign-in for a user row that has already been resolved (Google via Auth, social
     * providers via SocialLogin::resolveOwner). Handles suspension, restore-on-return, welcome and redirects.
     */
    public function finishResolved(string $provider, array $u): never
    {
        $email = (string)$u['email'];
        $name = (string)$u['name'];
        if ($u['status'] === 'suspended') {
            Session::flash('error', 'Your account is suspended. Please contact support.');
            redirect('/login');
        }
        if ($u['deleted_at']) {
            // Within the 30-day grace period signing in restores the account (FR-A5).
            DB::update('users', ['deleted_at' => null], ['id' => $u['id']]);
            Session::flash('notice', 'Welcome back! Your account has been restored. Your sites are unpublished — publish them again when ready.');
        }
        Auth::loginOwner((int)$u['id']);
        Audit::log('owner', (int)$u['id'], 'owner.login', 'user', (int)$u['id'], ['provider' => $provider]);
        if (!empty($u['_new'])) {
            \App\Services\Referrals::attach($u);
            Mailer::send($email, 'Welcome to BizPage!', "Hi $name,\n\nWelcome to BizPage. Create your business page in minutes: " . app_url('/dashboard/new') . "\n\n— The BizPage team");
            redirect('/dashboard/new');
        }
        $to = (string)Session::get('intended', '/dashboard');
        Session::forget('intended');
        redirect(str_starts_with($to, '/') && !str_starts_with($to, '//') ? $to : '/dashboard');
    }
}
