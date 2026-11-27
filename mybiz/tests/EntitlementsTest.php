<?php
declare(strict_types=1);

use App\Services\Entitlements as E;

// Entitlement matrix: plan × override × expiry (PRD §16 Phase 1 key risk mitigation).
$now = new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC'));
$feature = ['key' => 'catalog', 'is_active' => 1, 'is_core' => 0, 'default_tier' => 'free', 'default_limits' => ['items' => 10, 'categories' => 3]];
$premiumFeature = ['key' => 'fanwall', 'is_active' => 1, 'is_core' => 0, 'default_tier' => 'premium', 'default_limits' => ['posts' => 0]];
$planIncl = ['is_included' => 1, 'limits' => ['items' => 500]];
$planExcl = ['is_included' => 0, 'limits' => null];
$future = '2026-06-02 12:00:00';
$past = '2026-05-31 12:00:00';

test('globally disabled feature is OFF even with override + plan', function () use ($feature, $planIncl, $now) {
    $r = E::decide(['is_active' => 0] + $feature, ['is_enabled' => 1, 'limits' => null, 'expires_at' => null], null, $planIncl, $now);
    eq('off', $r['status']);
    eq('global', $r['source']);
});

test('core feature is always ON', function () use ($feature, $now) {
    $r = E::decide(['is_core' => 1] + $feature, ['is_enabled' => 0, 'limits' => null, 'expires_at' => null], null, null, $now);
    eq('on', $r['status']);
});

test('plan includes → ON with plan limits merged over defaults', function () use ($feature, $planIncl, $now) {
    $r = E::decide($feature, null, null, $planIncl, $now);
    eq('on', $r['status']);
    eq('plan', $r['source']);
    eq(500, $r['limits']['items']);
    eq(3, $r['limits']['categories'], 'default limit kept');
});

test('plan excludes, no override → LOCKED', function () use ($premiumFeature, $planExcl, $now) {
    $r = E::decide($premiumFeature, null, null, $planExcl, $now);
    eq('locked', $r['status']);
});

test('no plan row at all → LOCKED', function () use ($premiumFeature, $now) {
    eq('locked', E::decide($premiumFeature, null, null, null, $now)['status']);
});

test('user override ON unlocks a premium feature (trial)', function () use ($premiumFeature, $planExcl, $now, $future) {
    $r = E::decide($premiumFeature, null, ['is_enabled' => 1, 'limits' => ['posts' => 200], 'expires_at' => $future], $planExcl, $now);
    eq('on', $r['status']);
    eq('user_override', $r['source']);
    eq(200, $r['limits']['posts']);
    eq($future, $r['expires_at']);
});

test('expired user override reverts to plan default (locked)', function () use ($premiumFeature, $planExcl, $now, $past) {
    $r = E::decide($premiumFeature, null, ['is_enabled' => 1, 'limits' => null, 'expires_at' => $past], $planExcl, $now);
    eq('locked', $r['status']);
});

test('expired override reverts to plan default (on)', function () use ($feature, $planIncl, $now, $past) {
    $r = E::decide($feature, null, ['is_enabled' => 0, 'limits' => null, 'expires_at' => $past], $planIncl, $now);
    eq('on', $r['status']);
    eq('plan', $r['source']);
});

test('user override OFF disables a plan-included feature', function () use ($feature, $planIncl, $now) {
    $r = E::decide($feature, null, ['is_enabled' => 0, 'limits' => null, 'expires_at' => null], $planIncl, $now);
    eq('off', $r['status']);
});

test('site override beats user override', function () use ($feature, $planIncl, $now) {
    $r = E::decide($feature, ['is_enabled' => 1, 'limits' => ['items' => 42], 'expires_at' => null], ['is_enabled' => 0, 'limits' => null, 'expires_at' => null], $planIncl, $now);
    eq('on', $r['status']);
    eq('site_override', $r['source']);
    eq(42, $r['limits']['items']);
});

test('expired site override falls through to user override', function () use ($feature, $planIncl, $now, $past) {
    $r = E::decide($feature, ['is_enabled' => 1, 'limits' => null, 'expires_at' => $past], ['is_enabled' => 0, 'limits' => null, 'expires_at' => null], $planIncl, $now);
    eq('off', $r['status']);
    eq('user_override', $r['source']);
});

test('override without limits inherits plan limits', function () use ($feature, $planIncl, $now) {
    $r = E::decide($feature, ['is_enabled' => 1, 'limits' => null, 'expires_at' => null], null, $planIncl, $now);
    eq(500, $r['limits']['items']);
});

test('override expiring exactly now is expired', function () use ($now) {
    eq(true, E::expired('2026-06-01 12:00:00', $now));
    eq(false, E::expired('2026-06-01 12:00:01', $now));
    eq(false, E::expired(null, $now));
});

test('withinLimit handles unlimited, numbers and booleans', function () {
    eq(true, E::withinLimit(9, 10));
    eq(false, E::withinLimit(10, 10), '11th item blocked');
    eq(true, E::withinLimit(100000, -1));
    eq(false, E::withinLimit(0, 0));
    eq(false, E::withinLimit(0, false));
    eq(true, E::withinLimit(5, true));
});
