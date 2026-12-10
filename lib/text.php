<?php
declare(strict_types=1);

/**
 * Helpers texte (URLs, affichage, etc.)
 */

function day_en_to_fr(string $dayEn): string
{
    static $map = [
        'Monday' => 'lundi', 'Tuesday' => 'mardi', 'Wednesday' => 'mercredi',
        'Thursday' => 'jeudi', 'Friday' => 'vendredi', 'Saturday' => 'samedi', 'Sunday' => 'dimanche',
    ];
    return $map[$dayEn] ?? $dayEn;
}

function slugify(string $str): string
{
    // Enlève les accents
    $str = iconv('UTF-8', 'ASCII//TRANSLIT', $str);
    $str = strtolower($str);

    // Remplace tout ce qui n'est pas lettre ou chiffre par un tiret
    $str = preg_replace('/[^a-z0-9]+/', '-', $str);

    // Supprime les tirets en trop au début/fin
    $str = trim($str, '-');

    return $str !== '' ? $str : 'circuit';
}

/**
 * Drapeau d'un pays à partir du code OpenF1 (3 lettres, ex. "ITA").
 * Renvoie le chemin relatif de l'image si elle existe dans img/drapeaux/, sinon null.
 */
function country_flag_path(?string $countryCode): ?string
{
    static $map = [
        'ARE' => 'ae', 'UAE' => 'ae', 'AUT' => 'at', 'AUS' => 'au', 'AZE' => 'az',
        'BEL' => 'be', 'BRN' => 'bh', 'BHR' => 'bh', 'BRA' => 'br', 'CAN' => 'ca',
        'CHN' => 'cn', 'ESP' => 'es', 'GBR' => 'gb', 'HUN' => 'hu', 'ITA' => 'it',
        'JPN' => 'jp', 'MON' => 'mc', 'MCO' => 'mc', 'MEX' => 'mx', 'NED' => 'nl',
        'NLD' => 'nl', 'QAT' => 'qa', 'KSA' => 'sa', 'SAU' => 'sa', 'SGP' => 'sg',
        'USA' => 'us',
    ];

    $iso = $map[strtoupper((string)$countryCode)] ?? null;
    if ($iso === null) {
        return null;
    }

    $path = "img/drapeaux/{$iso}.png";
    return is_file(__DIR__ . '/../' . $path) ? $path : null;
}

/**
 * Plan du circuit à partir de son slug (ex. "yas-marina-circuit").
 * Essaie aussi les variantes connues des noms de fichiers (tirets bas, suffixe "-circuit").
 * Renvoie le chemin relatif de l'image si elle existe dans img/circuits/, sinon null.
 */
function circuit_image_path(string $slug): ?string
{
    $base       = preg_replace('/-circuit$/', '', $slug);
    $candidates = array_unique([$slug, $base, str_replace('-', '_', $base)]);

    foreach ($candidates as $candidate) {
        $path = "img/circuits/{$candidate}.png";
        if (is_file(__DIR__ . '/../' . $path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Icône (trait 1,5 px, 16 px) en SVG inline : pas de dépendance externe (CSP 'self').
 * $name : 'chevron-left' | 'chevron-right' | 'expand'
 */
function icon(string $name): string
{
    static $paths = [
        'chevron-left'  => '<path d="m10 4-4 4 4 4"/>',
        'chevron-right' => '<path d="m6 4 4 4-4 4"/>',
        'expand'        => '<path d="M10 2.5h3.5V6M6 13.5H2.5V10M13.5 2.5 9 7M2.5 13.5 7 9"/>',
    ];
    return '<svg class="icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}
