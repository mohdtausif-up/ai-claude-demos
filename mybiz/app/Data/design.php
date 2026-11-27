<?php
declare(strict_types=1);

/**
 * Templates, themes and font pairs (PRD §17.4). Phase 1: 3 templates / 6 free + 2 premium themes.
 * Phase 3: +5 templates (8 total) and +10 themes. System font stacks only (no web-font downloads → fast LCP).
 * Every theme must meet WCAG AA: text/bg ≥ 4.5 and primary-ink/primary ≥ 4.5 (enforced by tests/Phase3Test.php).
 */
$sans = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
$serif = 'Georgia, "Iowan Old Style", "Palatino Linotype", "Times New Roman", serif';
$rounded = '"Trebuchet MS", "Segoe UI", system-ui, sans-serif';
$elegant = '"Didot", "Bodoni MT", "Book Antiqua", Palatino, Georgia, serif';
$mono = 'ui-monospace, "SF Mono", Menlo, Consolas, monospace';
$condensed = '"Arial Narrow", "Roboto Condensed", "Helvetica Neue", Arial, sans-serif';

return [
    'templates' => [
        // key, name, description, config, tier
        ['classic', 'Classic', 'Centered hero, calm layout. Works for every business.', ['hero' => 'center', 'cards' => 'grid'], 'free'],
        ['modern', 'Modern', 'Split hero with large imagery and soft cards.', ['hero' => 'split', 'cards' => 'grid'], 'free'],
        ['bold', 'Bold', 'Full-bleed cover, strong type. Great for clubs & gyms.', ['hero' => 'cover', 'cards' => 'list'], 'free'],
        ['elegant', 'Elegant', 'Refined serif type, generous spacing and framed imagery — florists, hotels, salons.', ['hero' => 'center', 'cards' => 'grid'], 'premium'],
        ['minimal', 'Minimal', 'Typography-first, no shadows, hairline dividers — studios and freelancers.', ['hero' => 'center', 'cards' => 'list'], 'premium'],
        ['magazine', 'Magazine', 'Editorial layout with a big headline and asymmetric image grid.', ['hero' => 'split', 'cards' => 'grid'], 'premium'],
        ['mosaic', 'Mosaic', 'Image-led tiles and a photo-mosaic hero — cafés, bakeries, shops.', ['hero' => 'cover', 'cards' => 'grid'], 'premium'],
        ['stadium', 'Stadium', 'Dark scoreboard header, big numbers and badges — sports teams and events.', ['hero' => 'cover', 'cards' => 'list'], 'premium'],
    ],
    'themes' => [
        ['ocean', 'Ocean', 'free', ['--primary' => '#0b6bcb', '--primary-ink' => '#ffffff', '--accent' => '#00a3a3', '--bg' => '#f5f9fc', '--surface' => '#ffffff', '--text' => '#0f2236', '--muted' => '#4d6278', '--border' => '#dbe5ee', '--radius' => '14px', '--font-head' => $sans, '--font-body' => $sans]],
        ['sunset', 'Sunset', 'free', ['--primary' => '#c2410c', '--primary-ink' => '#ffffff', '--accent' => '#e11d48', '--bg' => '#fff8f3', '--surface' => '#ffffff', '--text' => '#2b1a10', '--muted' => '#6b4f3f', '--border' => '#f1dfd2', '--radius' => '16px', '--font-head' => $rounded, '--font-body' => $sans]],
        ['forest', 'Forest', 'free', ['--primary' => '#2f6b3a', '--primary-ink' => '#ffffff', '--accent' => '#a16207', '--bg' => '#f6f8f3', '--surface' => '#ffffff', '--text' => '#17251a', '--muted' => '#4f5f52', '--border' => '#dde5d8', '--radius' => '10px', '--font-head' => $serif, '--font-body' => $sans]],
        ['royal', 'Royal', 'free', ['--primary' => '#5b21b6', '--primary-ink' => '#ffffff', '--accent' => '#b7791f', '--bg' => '#f8f6fd', '--surface' => '#ffffff', '--text' => '#1e1433', '--muted' => '#5a5070', '--border' => '#e4def3', '--radius' => '12px', '--font-head' => $serif, '--font-body' => $sans]],
        ['mono', 'Mono', 'free', ['--primary' => '#111111', '--primary-ink' => '#ffffff', '--accent' => '#555555', '--bg' => '#fafafa', '--surface' => '#ffffff', '--text' => '#111111', '--muted' => '#555555', '--border' => '#e5e5e5', '--radius' => '4px', '--font-head' => $sans, '--font-body' => $sans]],
        ['rose', 'Rose', 'free', ['--primary' => '#be185d', '--primary-ink' => '#ffffff', '--accent' => '#7c3aed', '--bg' => '#fff6f9', '--surface' => '#ffffff', '--text' => '#2d1320', '--muted' => '#6e4a5b', '--border' => '#f3dbe5', '--radius' => '20px', '--font-head' => $serif, '--font-body' => $sans]],
        ['midnight', 'Midnight (dark)', 'premium', ['--primary' => '#60a5fa', '--primary-ink' => '#0b1220', '--accent' => '#f59e0b', '--bg' => '#0b1220', '--surface' => '#141d2f', '--text' => '#e8eef8', '--muted' => '#9fb0c8', '--border' => '#24314a', '--radius' => '14px', '--font-head' => $sans, '--font-body' => $sans]],
        ['charcoal', 'Charcoal (dark)', 'premium', ['--primary' => '#f97316', '--primary-ink' => '#1a1a1a', '--accent' => '#facc15', '--bg' => '#151515', '--surface' => '#202020', '--text' => '#f2f2f2', '--muted' => '#a8a8a8', '--border' => '#333333', '--radius' => '8px', '--font-head' => $rounded, '--font-body' => $sans]],
        // ---- Phase 3 additions
        ['saffron', 'Saffron', 'premium', ['--primary' => '#b45309', '--primary-ink' => '#ffffff', '--accent' => '#15803d', '--bg' => '#fffaf0', '--surface' => '#ffffff', '--text' => '#2a1b05', '--muted' => '#6b5530', '--border' => '#f3e3c3', '--radius' => '14px', '--font-head' => $serif, '--font-body' => $sans]],
        ['teal', 'Lagoon', 'premium', ['--primary' => '#0f766e', '--primary-ink' => '#ffffff', '--accent' => '#ea580c', '--bg' => '#f2faf9', '--surface' => '#ffffff', '--text' => '#0d2523', '--muted' => '#476461', '--border' => '#d3ebe8', '--radius' => '12px', '--font-head' => $sans, '--font-body' => $sans]],
        ['terracotta', 'Terracotta', 'premium', ['--primary' => '#9a3412', '--primary-ink' => '#ffffff', '--accent' => '#a16207', '--bg' => '#fbf5f1', '--surface' => '#ffffff', '--text' => '#2b140b', '--muted' => '#6e5045', '--border' => '#eedfd6', '--radius' => '6px', '--font-head' => $elegant, '--font-body' => $sans]],
        ['lavender', 'Lavender', 'premium', ['--primary' => '#6d28d9', '--primary-ink' => '#ffffff', '--accent' => '#db2777', '--bg' => '#faf7ff', '--surface' => '#ffffff', '--text' => '#21173a', '--muted' => '#5d527a', '--border' => '#e9e1fa', '--radius' => '22px', '--font-head' => $rounded, '--font-body' => $sans]],
        ['mint', 'Mint', 'premium', ['--primary' => '#047857', '--primary-ink' => '#ffffff', '--accent' => '#2563eb', '--bg' => '#f3fbf7', '--surface' => '#ffffff', '--text' => '#0b241a', '--muted' => '#466155', '--border' => '#d4ece0', '--radius' => '16px', '--font-head' => $sans, '--font-body' => $sans]],
        ['navy', 'Navy', 'premium', ['--primary' => '#1e3a8a', '--primary-ink' => '#ffffff', '--accent' => '#b45309', '--bg' => '#f6f8fc', '--surface' => '#ffffff', '--text' => '#0f1b3a', '--muted' => '#4a5675', '--border' => '#dde3f0', '--radius' => '8px', '--font-head' => $serif, '--font-body' => $sans]],
        ['coffee', 'Coffee', 'premium', ['--primary' => '#6f4e37', '--primary-ink' => '#ffffff', '--accent' => '#b45309', '--bg' => '#f8f4f0', '--surface' => '#ffffff', '--text' => '#261a12', '--muted' => '#65544a', '--border' => '#eae0d7', '--radius' => '12px', '--font-head' => $serif, '--font-body' => $sans]],
        ['berry', 'Berry', 'premium', ['--primary' => '#9d174d', '--primary-ink' => '#ffffff', '--accent' => '#4338ca', '--bg' => '#fdf5f8', '--surface' => '#ffffff', '--text' => '#2b0f1c', '--muted' => '#6b4757', '--border' => '#f2dbe5', '--radius' => '18px', '--font-head' => $elegant, '--font-body' => $sans]],
        ['slate', 'Slate (dark)', 'premium', ['--primary' => '#38bdf8', '--primary-ink' => '#0b1520', '--accent' => '#a3e635', '--bg' => '#0f172a', '--surface' => '#1e293b', '--text' => '#e2e8f0', '--muted' => '#94a3b8', '--border' => '#334155', '--radius' => '10px', '--font-head' => $condensed, '--font-body' => $sans]],
        ['gold', 'Noir & Gold (dark)', 'premium', ['--primary' => '#d4a017', '--primary-ink' => '#14110a', '--accent' => '#f5f0e1', '--bg' => '#14110a', '--surface' => '#1f1a10', '--text' => '#f5f0e1', '--muted' => '#b8ad92', '--border' => '#3a3222', '--radius' => '2px', '--font-head' => $elegant, '--font-body' => $sans]],
    ],
    'dark_themes' => ['midnight', 'charcoal', 'slate', 'gold'],
    // Style customiser (M11)
    'font_pairs' => [
        'theme' => ['Theme default', null, null],
        'modern' => ['Modern sans', $sans, $sans],
        'classic' => ['Classic serif', $serif, $sans],
        'elegant' => ['Elegant display', $elegant, $sans],
        'friendly' => ['Friendly rounded', $rounded, $rounded],
        'condensed' => ['Condensed sporty', $condensed, $sans],
        'typewriter' => ['Typewriter', $mono, $sans],
    ],
    'radius' => ['theme' => null, 'square' => '2px', 'soft' => '10px', 'round' => '20px'],
    'buttons' => ['pill' => 'Pill', 'rounded' => 'Rounded', 'square' => 'Square'],
];
