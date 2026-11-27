<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Tax;

/** Owner tax-invoice settings (legal name, registration number, tax rate, HSN/SAC code). Phase 5 / regional. */
final class TaxController
{
    public function show(): void
    {
        $user = Auth::requireOwner();
        $errors = json_decode((string)(Session::flash('errors') ?? '[]'), true) ?: [];
        render('dashboard/tax', [
            'title' => 'Tax invoice settings', 'user' => $user, 'p' => Tax::profile((int)$user['id']), 'errors' => $errors,
            'notice' => Session::flash('notice'), 'error' => Session::flash('error'),
        ], 'layouts/dashboard');
    }

    public function save(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        [$clean, $errors] = Tax::save((int)$user['id'], input());
        if ($errors) {
            Session::flash('errors', jencode($errors));
            Session::flash('error', 'Please fix the highlighted fields.');
            redirect('/dashboard/billing/tax');
        }
        Session::flash('notice', $clean['tax_rate'] > 0
            ? 'Saved. New invoices will show a tax breakdown; existing invoices keep their original details.'
            : 'Saved. Invoices will not show a tax breakdown until you set a tax rate.');
        redirect('/dashboard/billing/tax');
    }
}
