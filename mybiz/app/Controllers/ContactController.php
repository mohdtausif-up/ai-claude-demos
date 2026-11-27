<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Services\Auth;
use App\Services\ContactRequests;
use App\Services\RateLimit;

/** Public "Contact us" page: the way to get a paid plan or paid feature while online payments are off. */
final class ContactController
{
    /** GET /contact?plan=&feature= */
    public function form(): void
    {
        $plan = ContactRequests::cleanKey((string)($_GET['plan'] ?? ''));
        $feature = ContactRequests::cleanKey((string)($_GET['feature'] ?? ''));
        $user = Auth::user();
        $this->render([
            'values' => [
                'name' => $user['name'] ?? '', 'email' => $user['email'] ?? '',
                'business_name' => '', 'phone' => '', 'message' => '',
            ],
            'errors' => [],
            'plan' => $plan,
            'feature' => $feature,
        ]);
    }

    /** POST /contact */
    public function submit(): void
    {
        Csrf::check();
        $in = input();
        $plan = ContactRequests::cleanKey((string)($in['plan'] ?? ''));
        $feature = ContactRequests::cleanKey((string)($in['feature'] ?? ''));

        // Honeypot: bots fill the hidden "website" field. Pretend success, store nothing.
        if (!empty($in['website'])) {
            $this->render(['thanks' => 'CR-000000', 'values' => [], 'errors' => [], 'plan' => '', 'feature' => '']);
        }
        if (!RateLimit::hit('contact:' . ip_hash(), 5, 3600)) {
            $this->render(['values' => $in, 'errors' => ['_' => 'Too many messages from your network. Please try again later.'], 'plan' => $plan, 'feature' => $feature], 429);
        }

        $v = ContactRequests::validate($in);
        if ($v['errors']) {
            $this->render(['values' => $in, 'errors' => $v['errors'], 'plan' => $plan, 'feature' => $feature], 422);
        }

        $user = Auth::user();
        $ref = ContactRequests::create($v['data'], $user ? (int)$user['id'] : null, ip_hash());
        ContactRequests::notifySupport($ref, $v['data']);
        $this->render(['thanks' => $ref, 'values' => [], 'errors' => [], 'plan' => '', 'feature' => '']);
    }

    private function render(array $data, int $status = 200): never
    {
        http_response_code($status);
        render('contact/form', $data + ['title' => 'Contact us']);
    }
}
