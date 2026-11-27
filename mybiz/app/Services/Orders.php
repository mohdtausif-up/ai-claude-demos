<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Orders-lite (PRD Phase 5): cart-less order requests with status tracking. No prices are summed and no payment is
 * taken — the owner confirms, prepares and completes the request, and the customer can follow it with a reference code.
 */
final class Orders
{
    public const STATUSES = ['new', 'confirmed', 'ready', 'completed', 'cancelled'];

    /** Allowed owner transitions. Terminal states have no outgoing edges. */
    public const TRANSITIONS = [
        'new' => ['confirmed', 'cancelled'],
        'confirmed' => ['ready', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public const LABELS = [
        'new' => 'Received', 'confirmed' => 'Confirmed', 'ready' => 'Ready for pickup',
        'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    /** No look-alike characters (0/O, 1/I/L). */
    private const REF_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public const MAX_ITEMS = 25;
    public const MAX_QTY = 99;

    public static function settings(array $site): array
    {
        $cfg = Sites::featureConfig($site, 'order_requests');
        return [
            'intro' => (string)($cfg['intro'] ?? ''),
            'cta' => (string)(($cfg['cta'] ?? '') ?: 'Send order request'),
            'pickup' => !empty($cfg['pickup']),
            'notice_hours' => max(0, min(168, (int)($cfg['notice_hours'] ?? 2))),
            'use_catalog' => !isset($cfg['use_catalog']) || (bool)$cfg['use_catalog'],
        ];
    }

    public static function newRef(): string
    {
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= self::REF_ALPHABET[random_int(0, strlen(self::REF_ALPHABET) - 1)];
        }
        return 'OR-' . $s;
    }

    /** Normalise a reference typed by a customer: spaces and case are ignored. */
    public static function normaliseRef(string $ref): string
    {
        $r = strtoupper(preg_replace('/\s+/', '', $ref));
        return preg_match('/^OR-[A-Z0-9]{8}$/', $r) ? $r : '';
    }

    public static function phoneDigits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    /**
     * Pure: parse "qty x title" lines from free text. Accepts "2 x Masala dosa", "2× Chai", "Masala dosa" (qty 1).
     * @return array<int, array{title:string,qty:int}>
     */
    public static function parseItemLines(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $qty = 1;
            if (preg_match('/^(\d{1,3})\s*(?:x|×)?\s+(.+)$/iu', $line, $m)) {
                $qty = (int)$m[1];
                $line = trim($m[2]);
            }
            $out[] = ['title' => mb_substr($line, 0, 120), 'qty' => $qty];
        }
        return $out;
    }

    /**
     * Pure validation of a submitted order. $catalog maps catalog item id → ['title' => ..] for items that are
     * available on this site. $now is the site-local time.
     * @return array{0:?array,1:?string} [clean, error]
     */
    public static function validate(array $in, array $settings, array $catalog, DateTimeImmutable $now): array
    {
        $name = trim((string)($in['name'] ?? ''));
        $phone = trim((string)($in['phone'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        if (mb_strlen($name) < 2) {
            return [null, 'Please enter your name.'];
        }
        if (strlen(self::phoneDigits($phone)) < 6) {
            return [null, 'Please enter a phone number.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Please enter a valid email, or leave it empty.'];
        }

        $items = [];
        $selected = is_array($in['catalog'] ?? null) ? $in['catalog'] : [];
        if ($settings['use_catalog']) {
            foreach ($selected as $id => $qty) {
                $qty = (int)$qty;
                if ($qty < 1) {
                    continue;
                }
                if (!isset($catalog[(int)$id])) {
                    return [null, 'One of the selected items is no longer available. Please refresh the page.'];
                }
                $items[] = ['title' => (string)$catalog[(int)$id]['title'], 'qty' => min(self::MAX_QTY, $qty), 'catalog_item_id' => (int)$id];
            }
        }
        foreach (self::parseItemLines((string)($in['items_text'] ?? '')) as $extra) {
            $items[] = $extra + ['catalog_item_id' => null];
        }
        if (!$items) {
            return [null, 'Please choose at least one item.'];
        }
        if (count($items) > self::MAX_ITEMS) {
            return [null, 'Please keep your request to ' . self::MAX_ITEMS . ' items or fewer.'];
        }
        foreach ($items as $it) {
            if ($it['title'] === '' || $it['qty'] < 1) {
                return [null, 'Each item needs a name and a quantity of at least 1.'];
            }
        }

        $pickup = null;
        if ($settings['pickup'] && trim((string)($in['pickup_at'] ?? '')) !== '') {
            $raw = str_replace('T', ' ', trim((string)$in['pickup_at']));
            $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i', substr($raw, 0, 16), $now->getTimezone());
            if (!$dt) {
                return [null, 'Please choose a valid pickup time.'];
            }
            if ($dt < $now->modify('+' . $settings['notice_hours'] . ' hours')) {
                return [null, $settings['notice_hours'] ? "Pickup must be at least {$settings['notice_hours']} hour(s) from now." : 'Pickup time has already passed.'];
            }
            if ($dt > $now->modify('+14 days')) {
                return [null, 'Pickup can be booked up to 14 days ahead.'];
            }
            $pickup = $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }

        return [[
            'customer_name' => mb_substr($name, 0, 100),
            'phone' => mb_substr($phone, 0, 40),
            'phone_digits' => substr(self::phoneDigits($phone), 0, 20),
            'email' => mb_substr($email, 0, 190),
            'items' => $items,
            'notes' => mb_substr(trim((string)($in['notes'] ?? '')), 0, 1000),
            'pickup_at' => $pickup,
        ], null];
    }

    /** Catalog items offered on the order form (available, active, this site). */
    public static function catalogOptions(array $site): array
    {
        $rows = DB::all('SELECT id, title, price FROM catalog_items WHERE site_id = ? AND is_active = 1 AND is_available = 1 ORDER BY sort_order, id LIMIT 100', [$site['id']]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['id']] = ['title' => (string)$r['title'], 'price' => $r['price']];
        }
        return $out;
    }

    /** Pure: may the owner move an order from $from to $to? */
    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function describeItems(array $items): string
    {
        return implode(', ', array_map(fn($i) => $i['qty'] . ' × ' . $i['title'], $items));
    }

    /** Pure: the status a customer sees, with a short note for each stage. */
    public static function customerMessage(string $status): string
    {
        return match ($status) {
            'new' => 'We have received your request and will confirm it shortly.',
            'confirmed' => 'Your order is confirmed and being prepared.',
            'ready' => 'Your order is ready.',
            'completed' => 'Thank you — this order is complete.',
            'cancelled' => 'This order was cancelled. Please contact the business if you have questions.',
            default => '',
        };
    }

    /** Look up an order by reference and contact (phone digits or email). Returns null if nothing matches. */
    public static function track(int $siteId, string $ref, string $contact): ?array
    {
        $ref = self::normaliseRef($ref);
        $contact = trim($contact);
        if ($ref === '' || $contact === '') {
            return null;
        }
        $row = DB::one('SELECT * FROM order_requests WHERE site_id = ? AND ref = ?', [$siteId, $ref]);
        if (!$row) {
            return null;
        }
        $isEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
        $ok = $isEmail
            ? strcasecmp((string)$row['email'], $contact) === 0
            : self::phoneMatches((string)$row['phone_digits'], self::phoneDigits($contact));
        return $ok ? $row : null;
    }

    /**
     * Pure: do two phone numbers refer to the same line? Equal digit strings match, and so does a national
     * number typed without its country code (suffix match, at least 7 digits so short inputs never match).
     */
    public static function phoneMatches(string $stored, string $typed): bool
    {
        if ($stored === '' || $typed === '') {
            return false;
        }
        if ($stored === $typed) {
            return true;
        }
        [$short, $long] = strlen($stored) <= strlen($typed) ? [$stored, $typed] : [$typed, $stored];
        return strlen($short) >= 7 && str_ends_with($long, $short);
    }

    /** Owner status change with audit-friendly return value. @return array{0:bool,1:string} [ok, message] */
    public static function setStatus(array $order, string $to, string $note = ''): array
    {
        if (!in_array($to, self::STATUSES, true)) {
            return [false, 'Unknown status.'];
        }
        if ($to === $order['status']) {
            DB::update('order_requests', ['owner_note' => mb_substr($note, 0, 500)], ['id' => $order['id']]);
            return [true, 'Note saved.'];
        }
        if (!self::canTransition((string)$order['status'], $to)) {
            return [false, 'An order cannot move from “' . self::LABELS[$order['status']] . '” to “' . self::LABELS[$to] . '”.'];
        }
        DB::update('order_requests', ['status' => $to, 'owner_note' => mb_substr($note, 0, 500)], ['id' => $order['id']]);
        return [true, 'Order ' . $order['ref'] . ' is now ' . strtolower(self::LABELS[$to]) . '.'];
    }
}
