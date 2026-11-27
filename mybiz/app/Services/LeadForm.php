<?php
declare(strict_types=1);

namespace App\Services;

final class LeadForm
{
    /**
     * Pure: parse "Label | type | required | opt1, opt2" lines into field specs (max 8).
     * @return array<int,array{label:string,type:string,required:bool,options:array}>
     */
    public static function parseFields(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line));
            $label = mb_substr($parts[0] ?? '', 0, 60);
            if ($label === '') {
                continue;
            }
            $type = in_array(strtolower($parts[1] ?? ''), ['text', 'select', 'date'], true) ? strtolower($parts[1]) : 'text';
            $options = $type === 'select'
                ? array_values(array_slice(array_filter(array_map(fn($o) => mb_substr(trim($o), 0, 60), explode(',', $parts[3] ?? '')), 'strlen'), 0, 20))
                : [];
            if ($type === 'select' && !$options) {
                $type = 'text';
            }
            $out[] = ['label' => $label, 'type' => $type, 'required' => strtolower($parts[2] ?? '') === 'required', 'options' => $options];
            if (count($out) === 8) {
                break;
            }
        }
        return $out;
    }

    /**
     * CSV-injection-safe cell: values starting with = + - @ TAB CR are prefixed with '
     * — except plain numbers such as phone numbers ("+91 98765 43210", "-12.5").
     */
    public static function csvCell(string $v): string
    {
        if (preg_match('/^[+\-][\d\s().]+$/', $v)) {
            return $v;
        }
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}
