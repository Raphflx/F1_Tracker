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
 * Chemin d'un CSS ou d'un JS du site suivi de sa version (?v=date de modification).
 * Le .htaccess met ces adresses en cache un an ; une modification change l'adresse,
 * donc le navigateur télécharge la nouvelle version. Fichier absent : chemin inchangé.
 */
function asset(string $path): string
{
    $fichier = __DIR__ . '/../' . $path;
    return is_file($fichier) ? $path . '?v=' . filemtime($fichier) : $path;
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

    $path = "img/drapeaux/{$iso}.webp";
    return is_file(__DIR__ . '/../' . $path) ? $path : null;
}

/**
 * Couleur d'écurie OpenF1 ("3671C6") en "#3671c6", ou null si ce n'est pas
 * un hexadécimal à 6 chiffres (aucune autre valeur n'atteint le CSS).
 */
function team_colour_hex(mixed $value): ?string
{
    $hex = strtolower(ltrim(trim((string)$value), '#'));
    return preg_match('/^[0-9a-f]{6}$/', $hex) ? '#' . $hex : null;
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
        $path = "img/circuits/{$candidate}.webp";
        if (is_file(__DIR__ . '/../' . $path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Icône (trait 1,5 px, 16 px) en SVG inline : pas de dépendance externe (CSP 'self').
 * $name : 'chevron-left' | 'chevron-right' | 'expand' | 'sun' | 'moon' | 'home' | 'calendar' | 'trophy' | 'timer' | 'info' | 'refresh' | 'list'
 */
function icon(string $name): string
{
    static $paths = [
        'chevron-left'  => '<path d="m10 4-4 4 4 4"/>',
        'chevron-right' => '<path d="m6 4 4 4-4 4"/>',
        'expand'        => '<path d="M10 2.5h3.5V6M6 13.5H2.5V10M13.5 2.5 9 7M2.5 13.5 7 9"/>',
        'sun'           => '<circle cx="8" cy="8" r="3"/><path d="M8 1.5v1.5M8 13v1.5M1.5 8H3M13 8h1.5M3.4 3.4l1 1M11.6 11.6l1 1M3.4 12.6l1-1M11.6 4.4l1-1"/>',
        'moon'          => '<path d="M13.5 9.5A5.5 5.5 0 0 1 6.5 2.5a5.5 5.5 0 1 0 7 7Z"/>',
        'home'          => '<path d="M2.5 7 8 2.5 13.5 7v6a.5.5 0 0 1-.5.5H10v-4H6v4H3a.5.5 0 0 1-.5-.5Z"/>',
        'calendar'      => '<rect x="2.5" y="3.5" width="11" height="10" rx="1.5"/><path d="M2.5 6.5h11M5.5 2v3M10.5 2v3"/>',
        'trophy'        => '<path d="M5 2.5h6v3.5a3 3 0 0 1-6 0Z"/><path d="M5 4H3a2 2 0 0 0 2 3M11 4h2a2 2 0 0 1-2 3M8 9v3M5.5 13.5h5"/>',
        'timer'         => '<circle cx="8" cy="9" r="5"/><path d="M8 9V6.5M6.5 1.5h3"/>',
        'info'          => '<circle cx="8" cy="8" r="6"/><path d="M8 7.5v3.5M8 5h.01"/>',
        'refresh'       => '<path d="M13.5 8a5.5 5.5 0 1 1-1.6-3.9M13.5 2v3h-3"/>',
        'list'          => '<path d="M5.5 4h8M5.5 8h8M5.5 12h8M2.5 4h.01M2.5 8h.01M2.5 12h.01"/>',
    ];
    return '<svg class="icon icon--' . htmlspecialchars($name, ENT_QUOTES) . '" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Points : 25.0 → "25", 0.5 → "0,5", null → "".
 */
function format_points(?float $points): string
{
    if ($points === null) {
        return '';
    }
    return rtrim(rtrim(number_format($points, 1, ',', ''), '0'), ',');
}

/**
 * Points marqués sur un week-end : 25 → "+25", 0 → "".
 */
function format_points_gained(float $points): string
{
    return $points > 0 ? '+' . format_points($points) : '';
}

/**
 * Places gagnées ou perdues au championnat, en HTML : flèche + nombre, avec un texte
 * pour les lecteurs d'écran (l'information ne repose jamais sur la couleur seule).
 */
function format_positions_gained_html(?int $n): string
{
    if ($n === null || $n === 0) {
        return '<span class="ch-move ch-move--same"><span aria-hidden="true">=</span><span class="visually-hidden">Même place</span></span>';
    }
    $gain = $n > 0;
    $abs  = abs($n);
    return sprintf(
        '<span class="ch-move ch-move--%s"><span aria-hidden="true">%s%d</span><span class="visually-hidden">%s %d %s</span></span>',
        $gain ? 'up' : 'down', $gain ? '▲' : '▼', $abs, $gain ? 'Gagne' : 'Perd', $abs, $abs > 1 ? 'places' : 'place'
    );
}

// ---------------------------------------------------------
// iCalendar (RFC 5545) : export des sessions vers un agenda
// ---------------------------------------------------------

/**
 * Échappe un texte iCalendar : antislash, point-virgule, virgule, retours à la ligne.
 */
function ics_escape(string $texte): string
{
    $texte = str_replace(["\r\n", "\r"], "\n", $texte);
    return strtr($texte, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\n" => '\n']);
}

/**
 * Replie une ligne à 75 octets maximum (suite précédée d'une espace), sans couper
 * un caractère UTF-8 en deux.
 */
function ics_fold(string $ligne): string
{
    $morceaux = [];
    $limite = 75;
    while (strlen($ligne) > $limite) {
        $coupe = $limite;
        // Ne pas couper au milieu d'un caractère multi-octets (octets de continuation 10xxxxxx)
        while ($coupe > 0 && (ord($ligne[$coupe]) & 0xC0) === 0x80) {
            $coupe--;
        }
        $morceaux[] = substr($ligne, 0, $coupe);
        $ligne = substr($ligne, $coupe);
        $limite = 74; // la ligne de suite commence par une espace
    }
    $morceaux[] = $ligne;
    return implode("\r\n ", $morceaux);
}

/**
 * Construit un fichier iCalendar complet (lignes CRLF, repliées).
 * $evenements : liste de [uid, start (ISO 8601), end, summary, location, description, url, cancelled].
 * Les heures sont écrites en UTC : l'agenda les affiche dans le fuseau de l'utilisateur.
 */
function ics_build_calendar(string $nom, array $evenements): string
{
    $utc = static fn(?string $iso): string =>
        (new DateTime((string)$iso))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $maintenant = gmdate('Ymd\THis\Z');

    $lignes = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//F1 Tracker//Calendrier F1//FR',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . ics_escape($nom),
        // Abonnement : l'agenda vérifie les changements (horaires, annulations) toutes les 6 h
        'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
        'X-PUBLISHED-TTL:PT6H',
    ];

    foreach ($evenements as $e) {
        $lignes[] = 'BEGIN:VEVENT';
        $lignes[] = 'UID:' . ics_escape((string)$e['uid']);
        $lignes[] = 'DTSTAMP:' . $maintenant;
        $lignes[] = 'DTSTART:' . $utc($e['start']);
        $lignes[] = 'DTEND:' . $utc($e['end']);
        $lignes[] = 'SUMMARY:' . ics_escape(($e['cancelled'] ? 'Annulée : ' : '') . $e['summary']);
        if (!empty($e['location']))    $lignes[] = 'LOCATION:' . ics_escape($e['location']);
        if (!empty($e['description'])) $lignes[] = 'DESCRIPTION:' . ics_escape($e['description']);
        if (!empty($e['url']))         $lignes[] = 'URL:' . $e['url'];
        $lignes[] = 'STATUS:' . ($e['cancelled'] ? 'CANCELLED' : 'CONFIRMED');
        $lignes[] = 'TRANSP:TRANSPARENT'; // n'occupe pas l'agenda (on peut regarder en travaillant)
        $lignes[] = 'END:VEVENT';
    }
    $lignes[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('ics_fold', $lignes)) . "\r\n";
}

/**
 * URL absolue du site pour un chemin (liens dans les fichiers .ics, abonnement).
 * L'hôte vient de la requête : il est validé pour éviter toute injection d'en-tête.
 */
function site_url(string $chemin): string
{
    $hote = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/i', $hote)) {
        $hote = 'localhost';
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $dossier = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    // Depuis api/, le site est un niveau au-dessus
    $dossier = preg_replace('#/api$#', '', $dossier);
    return ($https ? 'https' : 'http') . '://' . $hote . $dossier . '/' . ltrim($chemin, '/');
}
