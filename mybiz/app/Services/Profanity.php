<?php
declare(strict_types=1);

namespace App\Services;

/** Minimal profanity mask for visitor content (NFR Content safety). Extend the list via admin settings later. */
final class Profanity
{
    private const WORDS = ['fuck', 'shit', 'bitch', 'bastard', 'asshole', 'cunt', 'dick', 'slut', 'whore', 'motherfucker'];

    public static function clean(string $text): string
    {
        $pattern = '/\b(' . implode('|', array_map('preg_quote', self::WORDS)) . ')\w*\b/iu';
        return (string)preg_replace_callback($pattern, fn($m) => mb_substr($m[0], 0, 1) . str_repeat('*', max(1, mb_strlen($m[0]) - 1)), $text);
    }

    public static function contains(string $text): bool
    {
        return self::clean($text) !== $text;
    }
}
