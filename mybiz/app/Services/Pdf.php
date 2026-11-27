<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Minimal dependency-free PDF writer (A4, Helvetica / Helvetica-Bold, text, lines, filled rects).
 * Enough for invoices. Coordinates in points from the top-left; text is WinAnsi (Latin-1).
 */
final class Pdf
{
    private const W = 595.28;
    private const H = 841.89;
    private array $ops = [];

    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, string $align = 'left', array $rgb = [0, 0, 0]): self
    {
        $s = self::encode($text);
        if ($align !== 'left') {
            $w = self::width($text, $size, $bold);
            $x = $align === 'right' ? $x - $w : $x - $w / 2;
        }
        $this->ops[] = sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET',
            self::rgb($rgb), $bold ? 'F2' : 'F1', $size, $x, self::H - $y, $s);
        return $this;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0.8, 0.8, 0.8]): self
    {
        $this->ops[] = sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S', self::rgb($rgb), $width, $x1, self::H - $y1, $x2, self::H - $y2);
        return $this;
    }

    public function rect(float $x, float $y, float $w, float $h, array $rgb): self
    {
        $this->ops[] = sprintf('%s rg %.2F %.2F %.2F %.2F re f', self::rgb($rgb), $x, self::H - $y - $h, $w, $h);
        return $this;
    }

    public function output(): string
    {
        $content = implode("\n", $this->ops);
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>', self::W, self::H),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream",
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        return $pdf . 'trailer' . "\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }

    private static function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0], $c[1], $c[2]);
    }

    private static function encode(string $s): string
    {
        $s = strtr($s, ['€' => 'EUR ', '₹' => 'INR ', '—' => '-', '–' => '-', '…' => '...', '’' => "'", '“' => '"', '”' => '"']);
        $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $latin === false ? $s : $latin);
    }

    /** Approximate Helvetica width (average glyph widths) — sufficient for right/center alignment. */
    private static function width(string $text, float $size, bool $bold): float
    {
        $w = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $w += match (true) {
                str_contains('il.,:;|!\'', $ch) => 0.28,
                str_contains('mwMW', $ch) => 0.85,
                ctype_upper($ch) || ctype_digit($ch) => 0.64,
                $ch === ' ' => 0.28,
                default => 0.53,
            };
        }
        return $w * $size * ($bold ? 1.05 : 1.0);
    }
}
