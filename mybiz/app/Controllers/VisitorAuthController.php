<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\GoogleOAuth;
use App\Services\Visitor;

/**
 * Visitor sign-in (V01) for reviews, fanwall and likes. Completely separate from owner accounts:
 * a visitor identity never grants CMS access. Uses the same Google client + callback URL as owners.
 */
final class VisitorAuthController
{
    /** 'google' | 'dev' | '' */
    public static function available(): string
    {
        if (GoogleOAuth::configured()) {
            return 'google';
        }
        return AuthController::devLoginEnabled() ? 'dev' : '';
    }

    private static function slug(): string
    {
        $s = strtolower((string)($_GET['slug'] ?? $_POST['slug'] ?? ''));
        return preg_match('/^[a-z0-9-]{3,40}$/', $s) ? $s : '';
    }

    public function start(): void
    {
        $slug = self::slug();
        if (!$slug || !DB::value("SELECT id FROM sites WHERE slug = ? AND status = 'published'", [$slug])) {
            not_found();
        }
        Session::set('visitor_return', $slug);
        $mode = self::available();
        $via = (string)($_GET['via'] ?? '');
        $social = \App\Services\SocialLogin\SocialLogin::enabledProviders();
        // With more than one option, visitors choose first (Facebook / Apple / Microsoft are optional extras).
        if ($social !== [] && $via === '') {
            render('auth/visitor_choose', [
                'title' => 'Sign in', 'slug' => $slug, 'google' => $mode === 'google', 'dev' => $mode === 'dev',
                'social' => $social, 'names' => \App\Services\SocialLogin\SocialLogin::PROVIDERS,
            ], 'layouts/plain');
        }
        if ($mode === 'google' && in_array($via, ['', 'google'], true)) {
            Session::set('oauth_purpose', 'visitor');
            redirect(GoogleOAuth::authUrl());
        }
        if ($mode === 'dev') {
            render('auth/visitor_dev', ['title' => 'Sign in', 'slug' => $slug], 'layouts/plain');
        }
        not_found();
    }

    public function devLogin(): void
    {
        if (self::available() !== 'dev') {
            not_found();
        }
        Csrf::check();
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            abort(422, 'Enter your name and a valid email.');
        }
        Visitor::signIn('dev', $email, $name, $email, null);
        $this->back();
    }

    /** Called from AuthController::googleCallback when oauth_purpose = visitor. */
    public static function completeGoogle(array $p): never
    {
        Visitor::signIn('google', $p['uid'], $p['name'] ?: strtok($p['email'], '@'), $p['email'], $p['avatar']);
        (new self())->back();
    }

    public function logout(): void
    {
        Visitor::signOut();
        $this->back();
    }

    private function back(): never
    {
        $slug = (string)Session::get('visitor_return', self::slug());
        Session::forget('visitor_return');
        Session::forget('oauth_purpose');
        redirect($slug ? '/' . $slug . '#reviews' : '/');
    }
}
