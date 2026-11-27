<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Auth;
use App\Services\Directory;

/** Public business directory (G19). /directory, /directory/{category}, /directory/{category}/{city} */
final class DirectoryController
{
    public function index(string $category = '', string $city = ''): void
    {
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
        $category = preg_replace('/[^a-z0-9_]/', '', strtolower($category ?: (string)($_GET['category'] ?? '')));
        $city = mb_substr(trim($city ?: (string)($_GET['city'] ?? '')), 0, 80);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $cat = $category ? DB::one('SELECT * FROM categories WHERE `key` = ? AND is_active = 1', [$category]) : null;
        if ($category && !$cat) {
            not_found('Unknown category.');
        }
        $res = Directory::search($q, $category, $city, $page);
        $cityName = $city;
        if ($city && $res['rows']) {
            $cityName = $res['rows'][0]['city'];
        }
        $title = trim(($cat ? $cat['name'] : 'Local businesses') . ($cityName ? ' in ' . ucwords(str_replace('-', ' ', $cityName)) : '') . ($q ? " · “{$q}”" : '')) . ' — BizPage directory';
        header('Cache-Control: public, max-age=300');
        render('directory', [
            'title' => $title, 'user' => Auth::user(), 'q' => $q, 'cat' => $cat, 'city' => $city, 'cityName' => $cityName, 'page' => $page,
            'res' => $res, 'categories' => DB::all('SELECT `key`, name FROM categories WHERE is_active = 1 ORDER BY sort'),
            'cities' => Directory::cities($category ?: null),
        ], 'layouts/marketing');
    }

    public function category(string $category): void
    {
        $this->index($category);
    }

    public function city(string $category, string $city): void
    {
        $this->index($category, $city);
    }
}
