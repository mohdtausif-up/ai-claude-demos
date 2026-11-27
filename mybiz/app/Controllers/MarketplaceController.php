<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\Session;
use App\Services\Auth;
use App\Services\Marketplace;
use App\Services\Media;

/** Designer side of the template marketplace (A12): profile, drafts, submission. */
final class MarketplaceController
{
    public function index(): void
    {
        $user = Auth::requireOwner();
        $designer = Marketplace::designerFor((int)$user['id']);
        $editId = (int)($_GET['edit'] ?? 0);
        $editing = $designer && $editId ? DB::one('SELECT * FROM marketplace_templates WHERE id = ? AND designer_id = ?', [$editId, $designer['id']]) : null;
        $errors = json_decode((string)(Session::flash('errors') ?? '[]'), true) ?: [];
        render('dashboard/designer', [
            'title' => 'Designer · template marketplace', 'user' => $user, 'designer' => $designer,
            'items' => $designer ? Marketplace::forDesigner((int)$designer['id']) : [],
            'editing' => $editing ? $editing + ['layout_arr' => jdecode($editing['layout'], [])] : null,
            'hero' => Marketplace::HERO, 'cards' => Marketplace::CARDS, 'tiers' => Marketplace::TIERS,
            'labels' => Marketplace::STATUS_LABELS, 'notice' => Session::flash('notice'), 'error' => Session::flash('error'),
            'errors' => $errors,
        ], 'layouts/dashboard');
    }

    public function saveProfile(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        [$clean, $errors] = Marketplace::validateDesigner(input());
        if ($errors) {
            Session::flash('errors', jencode($errors));
            Session::flash('error', 'Please fix the highlighted fields.');
            redirect('/dashboard/designer');
        }
        Marketplace::saveDesigner((int)$user['id'], $clean);
        Session::flash('notice', 'Designer profile saved.');
        redirect('/dashboard/designer');
    }

    public function saveTemplate(): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $designer = Marketplace::designerFor((int)$user['id']);
        if (!$designer) {
            Session::flash('error', 'Create your designer profile first.');
            redirect('/dashboard/designer');
        }
        $in = input();
        [$clean, $errors] = Marketplace::validateTemplate($in);
        if ($errors) {
            Session::flash('errors', jencode($errors));
            Session::flash('error', 'Please fix the highlighted fields.');
            redirect('/dashboard/designer' . (!empty($in['id']) ? '?edit=' . (int)$in['id'] : ''));
        }

        $previewId = null;
        $file = $_FILES['preview'] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$media, $err] = Media::upload($user, null, $file, $clean['title']);
            if ($err) {
                Session::flash('error', $err);
                redirect('/dashboard/designer');
            }
            $previewId = (int)$media['id'];
        }

        [$id, $formErrors] = Marketplace::saveDraft((int)$designer['id'], (int)($in['id'] ?? 0) ?: null, $clean, $previewId);
        if ($formErrors) {
            Session::flash('error', reset($formErrors));
            redirect('/dashboard/designer');
        }
        Session::flash('notice', 'Draft saved. Submit it when you are ready for review.');
        redirect('/dashboard/designer?edit=' . $id);
    }

    public function submit(string $id): void
    {
        $user = Auth::requireOwner();
        Csrf::check();
        $designer = Marketplace::designerFor((int)$user['id']) ?? not_found();
        [$ok, $msg] = Marketplace::act((int)$id, 'submit', [], null, null, (int)$designer['id']);
        Session::flash($ok ? 'notice' : 'error', $msg);
        redirect('/dashboard/designer');
    }
}
