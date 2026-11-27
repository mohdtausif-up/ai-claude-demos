<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Bulk catalog import / export (M05). Columns: category,title,price,description,tags,available */
final class CatalogCsv
{
    public const COLUMNS = ['category', 'title', 'price', 'description', 'tags', 'available'];

    /**
     * Pure: parse CSV text into validated rows. Header row required (case-insensitive, any order).
     * @return array{rows:array,errors:array}
     */
    public static function parse(string $csv, array $tagOptions): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv); // strip BOM
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, (string)$csv);
        rewind($fh);
        $header = fgetcsv($fh, 0, ',', '"', '\\');
        if (!$header) {
            return ['rows' => [], 'errors' => ['The file is empty.']];
        }
        $header = array_map(fn($h) => strtolower(trim((string)$h)), $header);
        if (!in_array('title', $header, true)) {
            return ['rows' => [], 'errors' => ['A "title" column is required. Expected columns: ' . implode(', ', self::COLUMNS)]];
        }
        $rows = [];
        $errors = [];
        $line = 1;
        while (($r = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $line++;
            if ($r === [null] || !array_filter($r, fn($v) => trim((string)$v) !== '')) {
                continue;
            }
            $row = array_combine($header, array_pad(array_slice($r, 0, count($header)), count($header), ''));
            $title = mb_substr(trim((string)($row['title'] ?? '')), 0, 150);
            if ($title === '') {
                $errors[] = "Row $line: title is empty — skipped.";
                continue;
            }
            $given = trim(str_replace([',', ' '], '', (string)($row['price'] ?? '')));
            $priceRaw = (string)preg_replace('/^[^\d.]+/u', '', $given); // drop currency symbols like ₹ $ Rs.
            if ($given !== '' && ($priceRaw === '' || !is_numeric($priceRaw))) {
                $errors[] = "Row $line: price “{$row['price']}” is not a number — imported without price.";
                $priceRaw = '';
            }
            $tags = array_values(array_intersect(
                array_map(fn($t) => strtolower(trim($t)), preg_split('/[|;,]/', (string)($row['tags'] ?? '')) ?: []),
                $tagOptions
            ));
            $avail = strtolower(trim((string)($row['available'] ?? 'yes')));
            $rows[] = [
                'category' => mb_substr(trim((string)($row['category'] ?? '')), 0, 100),
                'title' => $title,
                'price' => $priceRaw === '' ? null : round((float)$priceRaw, 2),
                'description' => mb_substr(trim((string)($row['description'] ?? '')), 0, 1000),
                'tags' => $tags,
                'is_available' => in_array($avail, ['0', 'no', 'false', 'n', 'out'], true) ? 0 : 1,
            ];
        }
        fclose($fh);
        return ['rows' => $rows, 'errors' => $errors];
    }

    /** Import respecting plan limits; existing items with the same title are updated, not duplicated. */
    public static function import(array $site, array $rows): array
    {
        $ent = Entitlements::forSite($site)['catalog'];
        $itemLimit = $ent['limits']['items'] ?? 10;
        $catLimit = $ent['limits']['categories'] ?? 3;
        $created = $updated = $skipped = 0;
        $msgs = [];
        DB::transaction(function () use ($site, $rows, $itemLimit, $catLimit, &$created, &$updated, &$skipped, &$msgs) {
            $cats = array_column(DB::all('SELECT id, name FROM catalog_categories WHERE site_id = ?', [$site['id']]), 'id', 'name');
            $existing = array_column(DB::all('SELECT id, title FROM catalog_items WHERE site_id = ?', [$site['id']]), 'id', 'title');
            $count = count($existing);
            $sort = (int)DB::value('SELECT COALESCE(MAX(sort_order), 0) FROM catalog_items WHERE site_id = ?', [$site['id']]);
            foreach ($rows as $r) {
                $catId = null;
                if ($r['category'] !== '') {
                    if (!isset($cats[$r['category']])) {
                        if (!Entitlements::withinLimit(count($cats), $catLimit)) {
                            $msgs['cat'] = "Category limit reached ($catLimit) — some items were imported without a category.";
                        } else {
                            $cats[$r['category']] = DB::insert('catalog_categories', ['site_id' => $site['id'], 'name' => $r['category'], 'sort_order' => count($cats) + 1]);
                        }
                    }
                    $catId = $cats[$r['category']] ?? null;
                }
                $data = ['category_id' => $catId, 'title' => $r['title'], 'price' => $r['price'], 'description' => $r['description'],
                    'tags' => jencode($r['tags']), 'is_available' => $r['is_available']];
                if (isset($existing[$r['title']])) {
                    DB::update('catalog_items', $data, ['id' => $existing[$r['title']], 'site_id' => $site['id']]);
                    $updated++;
                } elseif (Entitlements::withinLimit($count, $itemLimit)) {
                    $existing[$r['title']] = DB::insert('catalog_items', $data + ['site_id' => $site['id'], 'sort_order' => ++$sort]);
                    $count++;
                    $created++;
                } else {
                    $skipped++;
                }
            }
        });
        if ($skipped) {
            $msgs[] = "$skipped item(s) skipped: your plan allows up to $itemLimit items.";
        }
        Sites::touch($site);
        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'messages' => array_values($msgs)];
    }

    public static function export(array $site): string
    {
        $rows = DB::all('SELECT c.name AS category, i.title, i.price, i.description, i.tags, i.is_available FROM catalog_items i
                          LEFT JOIN catalog_categories c ON c.id = i.category_id WHERE i.site_id = ? ORDER BY i.sort_order, i.id', [$site['id']]);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, self::COLUMNS, ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($fh, array_map([LeadForm::class, 'csvCell'], [(string)$r['category'], $r['title'], (string)$r['price'], (string)$r['description'],
                implode('|', (array)jdecode($r['tags'])), $r['is_available'] ? 'yes' : 'no']), ',', '"', '\\');
        }
        rewind($fh);
        return (string)stream_get_contents($fh);
    }
}
