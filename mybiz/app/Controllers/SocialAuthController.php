<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Session;
use App\Services\SocialLogin\SocialLogin;
use App\Services\SocialLogin\SocialLoginException;
use App\Services\Visitor;

/**
 * Facebook / Apple / Microsoft sign-in for owners (/auth/social/...) and visitors (/auth/visitor/social/...).
 * Google keeps its own controllers. Callbacks accept GET and POST (Apple uses form_post).
 */
final class SocialAuthController
{
    private static function provider(string $p): string
    {
        if (!isset(SocialLogin::PROVIDERS[$p]) || !SocialLogin::configured($p)) {
            not_found();
        }
        return $p;
    }

    /** GET /auth/social/{provider} */
    public function start(string $provider): void
    {
        $p = self::provider($provider);
        try {
            redirect(SocialLogin::authUrl($p, 'owner'));
        } catch (SocialLoginException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/login');
        }
    }

    /** GET /auth/visitor/social/{provider}?slug= */
    public function visitorStart(string $provider): void
    {
        $p = self::provider($provider);
        $slug = strtolower((string)($_GET['slug'] ?? ''));
        if (!preg_match('/^[a-z0-9-]{3,40}$/', $slug) || !DB::value("SELECT id FROM sites WHERE slug = ? AND status = 'published'", [$slug])) {
            not_found();
        }
        try {
            redirect(SocialLogin::authUrl($p, 'visitor', $slug));
        } catch (SocialLoginException $e) {
            abort(422, $e->getMessage());
        }
    }

    /** GET|POST /auth/social/{provider}/callback */
    public function callback(string $provider): void
    {
        $p = self::provider($provider);
        $params = array_merge($_GET, $_POST);
        try {
            $id = SocialLogin::complete($p, $params);
        } catch (SocialLoginException $e) {
            $this->fail($e->getMessage(), $params);
        } catch (\Throwable $e) {
            // Log the class and message only; provider responses and tokens are never written to logs.
            error_log('social login (' . $p . '): ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 200));
            $this->fail('We could not sign you in with ' . SocialLogin::PROVIDERS[$p] . '. Please try again.', $params);
        }

        if (($id['purpose'] ?? '') === 'visitor') {
            $slug = (string)$id['slug'];
            $verifiedEmail = $id['email_verified'] ? $id['email'] : null;
            Visitor::signIn($p, (string)$id['subject'], $id['name'] !== '' ? $id['name'] : (string)strtok($id['email'] ?: 'Guest', '@'), $verifiedEmail, $id['avatar'] ?? null);
            redirect('/' . $slug . '#reviews');
        }

        try {
            $user = SocialLogin::resolveOwner($id);
        } catch (SocialLoginException $e) {
            $this->fail($e->getMessage(), $params);
        } catch (\Throwable $e) {
            error_log('social login account (' . $p . '): ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 200));
            $this->fail('We could not sign you in. Please try again.', $params);
        }
        (new AuthController())->finishResolved($p, $user); // logs owner.login with the provider
    }

    /** Owners go back to /login with a message; visitors go back to the business page they came from. */
    private function fail(string $message, array $params): never
    {
        try {
            $st = SocialLogin::openState((string)($params['state'] ?? ''));
        } catch (\Throwable) {
            $st = [];
        }
        if (($st['purpose'] ?? '') === 'visitor' && preg_match('/^[a-z0-9-]{3,40}$/', (string)($st['slug'] ?? ''))) {
            redirect('/' . $st['slug'] . '#reviews');
        }
        Session::flash('error', $message);
        redirect('/login');
    }
}
