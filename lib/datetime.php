<?php
declare(strict_types=1);

require_once __DIR__ . '/text.php';

/**
 * Helpers date/heure
 */

function parse_gmt_offset_to_minutes(?string $offset): int
{
    // Formats possibles : "02:00:00" (format OpenF1, signe absent si positif),
    // "+02:00", "-05:00", "+02:00:00", "-05:00:00"
    if ($offset === null || $offset === '') {
        return 0;
    }

    if (!preg_match('/^([+-]?)(\d{2}):(\d{2})(?::(\d{2}))?$/', $offset, $m)) {
        return 0;
    }

    $sign = ($m[1] === '-') ? -1 : 1;
    $h = (int)$m[2];
    $min = (int)$m[3];
    $sec = isset($m[4]) ? (int)$m[4] : 0;

    return $sign * ($h * 60 + $min + intdiv($sec, 60));
}

/**
 * Convertit une date UTC vers le fuseau du circuit (décalage en minutes).
 * Le DateTime renvoyé porte le bon décalage (ex. "+02:00" en ISO 8601).
 */
function utc_to_local_with_offset(DateTime $utc, int $offsetMinutes): DateTime
{
    $sign = $offsetMinutes < 0 ? '-' : '+';
    $abs  = abs($offsetMinutes);
    $tz   = new DateTimeZone(sprintf('%s%02d:%02d', $sign, intdiv($abs, 60), $abs % 60));

    // On clone pour éviter de modifier l'objet initial
    return (clone $utc)->setTimezone($tz);
}

/**
 * Convertit une date UTC (chaîne OpenF1) en heure de Paris.
 */
function utc_string_to_paris(?string $utc): ?DateTime
{
    if ($utc === null || $utc === '') {
        return null;
    }
    return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Paris'));
}

function format_date_fr(DateTime $dt): string
{
    return day_en_to_fr($dt->format('l')) . ' ' . $dt->format('d/m/Y H:i');
}

/**
 * Mois abrégés en français (1 → "janv.").
 */
function month_short_fr(int $month): string
{
    static $mois = [
        1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.',
        5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août',
        9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.',
    ];
    return $mois[$month] ?? '';
}

/**
 * Jour court en français, ex. "ven. 11 déc."
 */
function format_day_short_fr(DateTime $dt): string
{
    $jour = day_en_to_fr($dt->format('l'));
    $jour = in_array($jour, ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'], true)
        ? mb_substr($jour, 0, 3) . '.'
        : $jour;
    return $jour . ' ' . $dt->format('j') . ' ' . month_short_fr((int)$dt->format('n'));
}

/**
 * Jour long en français, ex. "vendredi 11 décembre" (mois abrégé conservé pour rester court).
 */
function format_day_long_fr(DateTime $dt): string
{
    return day_en_to_fr($dt->format('l')) . ' ' . $dt->format('j') . ' ' . month_short_fr((int)$dt->format('n'));
}

/**
 * Plage d'un week-end, ex. "11–13 déc. 2026" ou "28 mars – 1 avr. 2026".
 */
function format_weekend_range(DateTime $start, DateTime $end): string
{
    $startDay   = (int)$start->format('j');
    $startMonth = (int)$start->format('n');
    $startYear  = $start->format('Y');

    $endDay   = (int)$end->format('j');
    $endMonth = (int)$end->format('n');
    $endYear  = $end->format('Y');

    if ($startYear !== $endYear) {
        return sprintf('%d %s %s – %d %s %s',
            $startDay, month_short_fr($startMonth), $startYear,
            $endDay, month_short_fr($endMonth), $endYear);
    }

    if ($startMonth === $endMonth) {
        return sprintf('%d–%d %s %s', $startDay, $endDay, month_short_fr($endMonth), $endYear);
    }

    return sprintf('%d %s – %d %s %s',
        $startDay, month_short_fr($startMonth),
        $endDay, month_short_fr($endMonth), $endYear);
}
