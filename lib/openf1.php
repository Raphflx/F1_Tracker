<?php
declare(strict_types=1);

/**
 * Petit client OpenF1 (API non officielle).
 * Centralise la récupération JSON avec timeout + gestion d’erreurs,
 * ainsi que les services métier utilisés par les pages et par api/.
 */

require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/text.php';
require_once __DIR__ . '/simulation.php';
require_once __DIR__ . '/cache.php';

// URL de l'API. Surchargeable par la variable d'environnement F1_OPENF1_BASE_URL
// (tests : fausse API locale, cf. tests/README.md). Aucune clé n'est nécessaire.
define('OPENF1_BASE_URL', getenv('F1_OPENF1_BASE_URL') ?: 'https://api.openf1.org/v1');

/**
 * Mode démo : active ou désactive le simulateur pour la requête en cours.
 * $phase : 'live' | 'upcoming' | 'finished', ou null pour les données réelles.
 * $overrides : valeurs forcées validées (cf. demo_overrides_from_query()).
 * Appelé uniquement par les pages / endpoints du live timing.
 */
function f1_set_demo_phase(?string $phase, array $overrides = []): void
{
    $GLOBALS['f1_demo_phase']     = in_array($phase, DEMO_PHASES, true) ? $phase : null;
    $GLOBALS['f1_demo_overrides'] = $overrides;
}

function f1_demo_phase(): ?string
{
    return $GLOBALS['f1_demo_phase'] ?? null;
}

/**
 * Récupère une URL OpenF1 et renvoie un tableau PHP (JSON décodé).
 * Passe par le cache fichier (lib/cache.php) : copie fraîche servie directement,
 * copie périmée servie puis rafraîchie en arrière-plan. $ttl impose une durée de vie
 * (sinon déduite du type de donnée).
 *
 * @throws RuntimeException si OpenF1 échoue et qu'aucune copie n'est en cache
 */
function openf1_get(string $pathAndQuery, ?int $ttl = null): array
{
    // Mode démo : réponses simulées, aucun appel réseau ni cache
    if (($demoPhase = f1_demo_phase()) !== null) {
        return demo_openf1_get($pathAndQuery, $demoPhase, $GLOBALS['f1_demo_overrides'] ?? []);
    }

    $pathAndQuery = ltrim($pathAndQuery, '/');
    return cache_remember(
        $pathAndQuery,
        static function (int $timeoutSeconds) use ($pathAndQuery): array {
            // Sans réponse au préchargement de cette page : pas de deuxième attente
            if (isset($GLOBALS['openf1_muettes'][$pathAndQuery])) {
                throw new RuntimeException("OpenF1 ne répond pas : {$pathAndQuery}");
            }
            return openf1_fetch($pathAndQuery, $timeoutSeconds);
        },
        $ttl
    );
}

/**
 * Appel réseau réel à OpenF1 (sans cache).
 *
 * @throws RuntimeException si erreur réseau/HTTP/JSON
 */
function openf1_fetch(string $pathAndQuery, int $timeoutSeconds): array
{
    $url = rtrim(OPENF1_BASE_URL, '/') . '/' . $pathAndQuery;
    if (defined('OPENF1_PAUSE_MS')) usleep(OPENF1_PAUSE_MS * 1000); // tools/prechauffer.php

    $http = [
        'method'  => 'GET',
        'timeout' => $timeoutSeconds,
        'header'  => "Accept: application/json\r\nUser-Agent: F1Tracker\r\n",
        // Lire le corps même en cas d'erreur HTTP (cf. 404 « No results found » ci-dessous)
        'ignore_errors' => true,
    ];

    // Proxy sortant éventuel (variable standard https_proxy) : file_get_contents ne la
    // lit pas tout seul. Sans cette variable, connexion directe.
    $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY');
    if ($proxy && str_starts_with($url, 'https://') && preg_match('#^https?://([^/:@]+):(\d+)/?$#', $proxy, $m)) {
        $http['proxy'] = 'tcp://' . $m[1] . ':' . $m[2];
    }

    $context = stream_context_create(['http' => $http]);

    $raw = @file_get_contents($url, false, $context);

    // Statut HTTP de la dernière réponse (après redirections éventuelles).
    // http_get_last_response_headers() remplace $http_response_header (déprécié en PHP 8.5).
    $headers = function_exists('http_get_last_response_headers')
        ? (http_get_last_response_headers() ?? [])
        : ($http_response_header ?? []);
    $statusLines = array_values(array_filter($headers, static fn($h) => str_starts_with((string)$h, 'HTTP/')));
    $statusLine  = (string)($statusLines[count($statusLines) - 1] ?? '');

    return openf1_decode($url, $raw, $statusLine);
}

/**
 * Corps d'une réponse OpenF1 → tableau PHP.
 * OpenF1 répond 404 {"detail":"No results found."} quand un filtre ne trouve rien :
 * c'est une liste vide, pas une panne (sinon une page entière tombe en erreur).
 *
 * @throws RuntimeException si erreur réseau/HTTP/JSON
 */
function openf1_decode(string $url, string|false|null $raw, string $statusLine): array
{
    if ($raw && preg_match('#^HTTP/\S+\s+404\b#', $statusLine)
        && str_contains((string)(json_decode($raw, true)['detail'] ?? ''), 'No results found')) {
        return [];
    }

    if (!$raw || !preg_match('#^HTTP/\S+\s+200\b#', $statusLine)) {
        throw new RuntimeException("Erreur lors de l'appel OpenF1: {$url} ({$statusLine})");
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException("Réponse JSON invalide OpenF1: {$url}");
    }

    return $data;
}

/**
 * Met en cache plusieurs URL OpenF1 en parallèle (cache vide : une attente au lieu de
 * plusieurs à la suite). Seules les URL sans copie sont demandées. Après une erreur,
 * openf1_get() refait l'appel ; après un délai dépassé, il échoue aussitôt (pas de deuxième
 * attente). Sans extension curl, ne fait rien.
 *
 * @param array<string, ?int> $urls  chemin OpenF1 => durée de vie en secondes, null = durée par défaut (4 au plus)
 */
function openf1_prefetch(array $urls): void
{
    // Appels espacés (tools/prechauffer.php) : pas de rafale en parallèle
    if (f1_demo_phase() !== null || defined('OPENF1_PAUSE_MS') || !function_exists('curl_multi_init')) return;
    $urls = array_filter($urls, static fn($chemin) => cache_read($chemin) === null, ARRAY_FILTER_USE_KEY);
    if (count($urls) < 2) return;
    cache_signaler_absence();

    $proxy  = getenv('https_proxy') ?: getenv('HTTPS_PROXY');
    $multi  = curl_multi_init();
    $appels = [];
    foreach ($urls as $chemin => $ttl) {
        $url = rtrim(OPENF1_BASE_URL, '/') . '/' . $chemin;
        $c   = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT        => CACHE_TIMEOUT_SYNC,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'User-Agent: F1Tracker'],
        ]);
        if ($proxy && str_starts_with($url, 'https://')) curl_setopt($c, CURLOPT_PROXY, $proxy);
        curl_multi_add_handle($multi, $c);
        $appels[$chemin] = $c;
    }

    do {
        $etat = curl_multi_exec($multi, $enCours);
        if ($enCours) curl_multi_select($multi, 0.2);
    } while ($enCours && $etat === CURLM_OK);

    foreach ($appels as $chemin => $c) {
        try {
            $data = openf1_decode($chemin, curl_multi_getcontent($c), 'HTTP/1.1 ' . curl_getinfo($c, CURLINFO_RESPONSE_CODE));
            cache_write($chemin, $data, null, $urls[$chemin]);
        } catch (Throwable) {
            // Aucune réponse (délai dépassé) : openf1_get() échoue aussitôt ; sinon il refait l'appel
            if (curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 0) $GLOBALS['openf1_muettes'][$chemin] = true;
        }
        curl_multi_remove_handle($multi, $c);
    }
    curl_multi_close($multi);
}

// --- Helpers de traitement des données OpenF1 ---

function track_status_from_race_control(array $raceControl): array
{
    if (empty($raceControl)) return ['Clair', 'track-status--green'];

    usort($raceControl, static fn($a, $b) =>
        strtotime((string)($a['date'] ?? '')) <=> strtotime((string)($b['date'] ?? ''))
    );
    $last = $raceControl[count($raceControl) - 1];

    $category = strtoupper((string)($last['category'] ?? ''));
    $flag     = strtoupper((string)($last['flag'] ?? ''));
    $message  = strtoupper((string)($last['message'] ?? ''));

    if ($category === 'SAFETYCAR' || str_contains($message, 'SAFETY CAR')) return ['Safety Car', 'track-status--yellow'];
    if (str_contains($flag, 'RED')    || str_contains($message, 'RED FLAG'))  return ['Drapeau rouge', 'track-status--red'];
    if (str_contains($flag, 'YELLOW'))                                         return ['Drapeau jaune', 'track-status--yellow'];
    if (str_contains($flag, 'GREEN'))                                          return ['Clair', 'track-status--green'];

    return ['Clair', 'track-status--green'];
}

function current_lap_from_race_control(array $raceControl): ?int
{
    $max = null;
    foreach ($raceControl as $e) {
        $n = (int)($e['lap_number'] ?? 0);
        if ($n > 0 && ($max === null || $n > $max)) $max = $n;
    }
    return $max;
}

/**
 * Détermine la session "focus" parmi une liste triée chronologiquement.
 * Priorité : live > prochaine à venir > dernière passée.
 */
function pick_focus_session(array $sessions, DateTime $nowParis): ?array
{
    $nowUtc = clone $nowParis;
    $nowUtc->setTimezone(new DateTimeZone('UTC'));

    $live = null;
    $next = null;
    $last = null;

    foreach ($sessions as $s) {
        if (empty($s['date_start']) || empty($s['date_end']) || !empty($s['is_cancelled'])) continue;

        $start = new DateTime((string)$s['date_start'], new DateTimeZone('UTC'));
        $end   = new DateTime((string)$s['date_end'],   new DateTimeZone('UTC'));

        if ($start <= $nowUtc && $nowUtc <= $end) {
            $live = $s;
            break;
        }
        if ($start > $nowUtc) {
            if ($next === null || new DateTime((string)$next['date_start'], new DateTimeZone('UTC')) > $start) {
                $next = $s;
            }
        }
        if ($end < $nowUtc) {
            $last = $s;
        }
    }

    return $live ?? $next ?? $last;
}

// ---------------------------------------------------------
// Services métier
// ---------------------------------------------------------
// Utilisés à la fois par les pages PHP (rendu serveur) et par les
// endpoints api/*.php (JSON pour le JS). Les dates sont renvoyées
// en ISO 8601 pour rester sérialisables.

/**
 * Trie une liste de sessions par date de début (ordre chronologique).
 */
function sort_sessions_by_start(array &$sessions): void
{
    usort($sessions, static fn($a, $b) =>
        strtotime((string)($a['date_start'] ?? '')) <=> strtotime((string)($b['date_start'] ?? ''))
    );
}

/**
 * Liste des saisons disponibles, de la plus récente à la plus ancienne.
 */
function f1_get_years(): array
{
    $set = [];
    foreach (openf1_get('meetings') as $m) {
        // 1) Priorité au champ year si présent
        if (isset($m['year']) && is_numeric($m['year'])) {
            $y = (int)$m['year'];
            if ($y > 1950 && $y < 2100) {
                $set[$y] = true;
                continue;
            }
        }
        // 2) Fallback : année de date_start
        if (!empty($m['date_start'])) {
            try {
                $y = (int)(new DateTime((string)$m['date_start'], new DateTimeZone('UTC')))->format('Y');
                if ($y > 1950 && $y < 2100) $set[$y] = true;
            } catch (Throwable) {
                // date illisible : ignorée
            }
        }
    }

    $years = array_keys($set);
    rsort($years);
    return $years;
}

/**
 * Meetings (GP) d'une saison, avec la plage du week-end en heure locale circuit.
 */
function f1_get_meetings(int $year): array
{
    openf1_prefetch(["meetings?year={$year}" => null, "sessions?year={$year}" => null]);
    $meetings = openf1_get("meetings?year={$year}");
    $sessions = openf1_get("sessions?year={$year}");

    // Plage week-end par meeting à partir des sessions + sessions maintenues
    $weekendRanges = [];
    $maintenues    = [];
    foreach ($sessions as $s) {
        if (isset($s['meeting_key']) && empty($s['is_cancelled'])) {
            $maintenues[(string)$s['meeting_key']] = true;
        }
        if (!isset($s['meeting_key'], $s['date_start'], $s['date_end'])) continue;

        $mk     = (string)$s['meeting_key'];
        $offset = parse_gmt_offset_to_minutes($s['gmt_offset'] ?? null);

        $localStart = utc_to_local_with_offset(new DateTime((string)$s['date_start'], new DateTimeZone('UTC')), $offset);
        $localEnd   = utc_to_local_with_offset(new DateTime((string)$s['date_end'],   new DateTimeZone('UTC')), $offset);

        if (!isset($weekendRanges[$mk])) {
            $weekendRanges[$mk] = ['start' => $localStart, 'end' => $localEnd];
            continue;
        }
        if ($localStart < $weekendRanges[$mk]['start']) $weekendRanges[$mk]['start'] = $localStart;
        if ($localEnd   > $weekendRanges[$mk]['end'])   $weekendRanges[$mk]['end']   = $localEnd;
    }

    $result = [];
    foreach ($meetings as $m) {
        $mk = (string)($m['meeting_key'] ?? '');
        if ($mk === '') continue;

        $circuit = (string)($m['circuit_short_name'] ?? ($m['location'] ?? ''));

        // Plage week-end : sessions en priorité, fallback meeting.date_start (+2 jours)
        if (isset($weekendRanges[$mk])) {
            $start = $weekendRanges[$mk]['start'];
            $end   = $weekendRanges[$mk]['end'];
        } elseif (!empty($m['date_start'])) {
            $offset = parse_gmt_offset_to_minutes($m['gmt_offset'] ?? null);
            $start  = utc_to_local_with_offset(new DateTime((string)$m['date_start'], new DateTimeZone('UTC')), $offset);
            $end    = (clone $start)->modify('+2 days');
        } else {
            $start = $end = null;
        }

        $result[] = [
            'meeting_key'   => (int)$mk,
            'meeting_name'  => $m['meeting_name'] ?? null,
            'meeting_label' => meeting_name_fr($m['meeting_name'] ?? null), // affiché (français)
            'country_name'  => (string)($m['country_name'] ?? ''),
            'country_code'  => (string)($m['country_code'] ?? ''),
            'location'      => $m['location'] ?? null,
            'circuit'       => $circuit,
            'circuit_slug'  => slugify($circuit),
            'weekend_start' => $start?->format(DateTime::ATOM),
            'weekend_end'   => $end?->format(DateTime::ATOM),
            // Annulé : signalé par OpenF1 sur le meeting, ou toutes ses sessions annulées
            'is_cancelled'  => !empty($m['is_cancelled']) || (isset($weekendRanges[$mk]) && !isset($maintenues[$mk])),
        ];
    }

    return $result;
}

/**
 * Vue d'ensemble d'une saison : meetings numérotés (manches) et état de chacun
 * par rapport à maintenant ('past' | 'live' | 'next' | 'upcoming' | 'cancelled').
 * Les essais de pré-saison et les Grands Prix annulés n'ont pas de numéro (round = null).
 */
function f1_get_season_overview(int $year): array
{
    $meetings = f1_get_meetings($year);
    usort($meetings, static fn($a, $b) =>
        strtotime((string)($a['weekend_start'] ?? '')) <=> strtotime((string)($b['weekend_start'] ?? ''))
    );

    $now        = time();
    $round      = 0;
    $roundsDone = 0;
    $nextIndex  = null;

    foreach ($meetings as $i => &$m) {
        // Annulé : ni numéro de manche, ni « prochain Grand Prix »
        if (!empty($m['is_cancelled'])) {
            $m['round'] = null;
            $m['state'] = 'cancelled';
            continue;
        }

        $isTesting   = stripos((string)($m['meeting_name'] ?? ''), 'testing') !== false;
        $m['round']  = $isTesting ? null : ++$round;

        $start = $m['weekend_start'] ? strtotime($m['weekend_start']) : null;
        $end   = $m['weekend_end'] ? strtotime($m['weekend_end']) : null;

        if ($start !== null && $end !== null && $start <= $now && $now <= $end) {
            $m['state'] = 'live';
        } elseif ($end !== null && $end < $now) {
            $m['state'] = 'past';
            if (!$isTesting) $roundsDone++;
        } else {
            $m['state'] = 'upcoming';
        }

        if ($nextIndex === null && $m['state'] !== 'past') {
            $nextIndex = $i;
            if ($m['state'] === 'upcoming') $m['state'] = 'next';
        }
    }
    unset($m);

    return [
        'year'         => $year,
        'meetings'     => $meetings,
        'next_index'   => $nextIndex,
        'rounds_total' => $round,
        'rounds_done'  => $roundsDone,
    ];
}

/**
 * Détail d'un meeting : infos + sessions triées (heure circuit et heure de Paris).
 * Renvoie null si le meeting n'existe pas.
 */
function f1_get_meeting(int $meetingKey): ?array
{
    $meeting = openf1_get('meetings?meeting_key=' . $meetingKey)[0] ?? null;
    if (!$meeting) {
        return null;
    }

    $sessions = openf1_get('sessions?meeting_key=' . $meetingKey);
    sort_sessions_by_start($sessions);

    $formatted = [];
    foreach ($sessions as $s) {
        $utcStart = new DateTime((string)($s['date_start'] ?? '1970-01-01T00:00:00Z'), new DateTimeZone('UTC'));
        $offset   = parse_gmt_offset_to_minutes($s['gmt_offset'] ?? null);

        $formatted[] = [
            'session_key'  => $s['session_key']  ?? null,
            'session_name' => $s['session_name'] ?? null,
            'session_label' => session_name_fr($s['session_name'] ?? null), // affiché (français)
            'session_type' => $s['session_type'] ?? null,
            'date_start'   => $s['date_start']   ?? null,
            'date_end'     => $s['date_end']     ?? null,
            'gmt_offset'   => $s['gmt_offset']   ?? null,
            'is_cancelled' => !empty($s['is_cancelled']),
            'local_start'  => utc_to_local_with_offset($utcStart, $offset)->format(DateTime::ATOM),
            'paris_start'  => (clone $utcStart)->setTimezone(new DateTimeZone('Europe/Paris'))->format(DateTime::ATOM),
        ];
    }

    // Plage week-end : début de la 1re session → fin de la dernière (heure locale circuit)
    $weekendStart = $weekendEnd = null;
    if (!empty($sessions)) {
        $first = $sessions[0];
        $last  = $sessions[count($sessions) - 1];

        $weekendStart = utc_to_local_with_offset(
            new DateTime((string)$first['date_start'], new DateTimeZone('UTC')),
            parse_gmt_offset_to_minutes($first['gmt_offset'] ?? null)
        )->format(DateTime::ATOM);
        $weekendEnd = utc_to_local_with_offset(
            new DateTime((string)$last['date_end'], new DateTimeZone('UTC')),
            parse_gmt_offset_to_minutes($last['gmt_offset'] ?? null)
        )->format(DateTime::ATOM);
    }

    $circuit = (string)($meeting['circuit_short_name'] ?? ($meeting['location'] ?? ''));

    return [
        'meeting' => [
            'meeting_key'   => $meeting['meeting_key']  ?? null,
            'meeting_name'  => $meeting['meeting_name'] ?? null,
            'country_name'  => $meeting['country_name'] ?? null,
            'country_code'  => $meeting['country_code'] ?? null,
            'location'      => $meeting['location']     ?? null,
            'is_cancelled'  => !empty($meeting['is_cancelled']),
            'circuit'       => $circuit,
            'circuit_slug'  => slugify($circuit),
            'weekend_start' => $weekendStart,
            'weekend_end'   => $weekendEnd,
        ],
        'sessions' => $formatted,
    ];
}

/**
 * Dernière mesure météo d'une session (valeurs arrondies), ou null.
 */
function f1_latest_weather(int $sessionKey): ?array
{
    $list = openf1_get('weather?session_key=' . $sessionKey);
    if (empty($list)) {
        return null;
    }

    usort($list, static fn($a, $b) => strtotime((string)$a['date']) <=> strtotime((string)$b['date']));
    $w = $list[count($list) - 1];

    $round = static fn(string $k, float $factor = 1.0): ?int =>
        isset($w[$k]) ? (int)round((float)$w[$k] * $factor) : null;

    return [
        'track_temp' => $round('track_temp'),
        'air_temp'   => $round('air_temp'),
        'humidity'   => $round('humidity'),
        'wind_speed' => $round('wind_speed', 3.6), // OpenF1 : m/s → km/h
    ];
}

/**
 * Messages race control des 2 dernières heures (limite le volume de données).
 */
function f1_recent_race_control(int $sessionKey): array
{
    // Arrondi aux 5 minutes : l'URL reste identique quelques minutes, donc cachable
    $since    = intdiv(time() - 2 * 3600, 300) * 300;
    $sinceUtc = (new DateTime('@' . $since))->setTimezone(new DateTimeZone('UTC'));

    return openf1_get(
        'race_control?session_key=' . $sessionKey .
        '&date>=' . urlencode($sinceUtc->format('Y-m-d\TH:i:s'))
    );
}

/**
 * Statut temps réel d'une session : météo, état de piste, tours.
 * $session (optionnel) évite de recharger la session si on l'a déjà.
 */
function f1_get_session_status(int $sessionKey, ?array $session = null): array
{
    $weather     = f1_latest_weather($sessionKey);
    $raceControl = f1_recent_race_control($sessionKey);

    [$trackStatusLabel, $trackStatusClass] = track_status_from_race_control($raceControl);

    $session ??= openf1_get('sessions?session_key=' . $sessionKey)[0] ?? [];

    return [
        'track_temp'         => $weather['track_temp'] ?? null,
        'air_temp'           => $weather['air_temp']   ?? null,
        'humidity'           => $weather['humidity']   ?? null,
        'wind_speed'         => $weather['wind_speed'] ?? null,
        'track_status'       => $trackStatusLabel,
        'track_status_class' => $trackStatusClass,
        'current_lap'        => current_lap_from_race_control($raceControl),
        'total_laps'         => (int)($session['total_laps'] ?? $session['lap_count'] ?? 0) ?: null,
        // Données de secours (OpenF1 indisponible) : date de la copie servie, sinon null
        'stale_since'        => ($since = cache_degraded_since()) !== null
            ? (new DateTime('@' . $since))->setTimezone(new DateTimeZone('Europe/Paris'))->format(DateTime::ATOM)
            : null,
    ];
}

/**
 * Session "focus" du live timing pour une saison (live > à venir > dernière),
 * ou la session $sessionKey si elle est fournie,
 * avec son meeting et son statut. Renvoie null si aucune session.
 * Si le meeting ou le statut ne peuvent pas être chargés, ils valent null
 * (la session reste affichable).
 */
function f1_get_livetiming_focus(int $year, ?int $sessionKey = null): ?array
{
    $nowParis = new DateTime('now', new DateTimeZone('Europe/Paris'));

    if ($sessionKey !== null) {
        // Session choisie dans la navigation saison > Grand Prix > session
        $focus = openf1_get('sessions?session_key=' . $sessionKey)[0] ?? null;
    } else {
        $sessions = openf1_get("sessions?year={$year}");
        sort_sessions_by_start($sessions);
        $focus = pick_focus_session($sessions, $nowParis);
    }
    if (!$focus) {
        return null;
    }

    $startParis = utc_string_to_paris($focus['date_start'] ?? null);
    $endParis   = utc_string_to_paris($focus['date_end']   ?? null);

    // Phase : upcoming / live / finished
    $phase = 'finished';
    if ($startParis && $endParis) {
        if ($nowParis < $startParis)    $phase = 'upcoming';
        elseif ($nowParis <= $endParis) $phase = 'live';
    }

    $meeting = null;
    $status  = null;
    try {
        $m = openf1_get('meetings?meeting_key=' . (int)$focus['meeting_key'])[0] ?? null;
        if ($m) {
            $meeting = [
                'meeting_key'  => $m['meeting_key']  ?? null,
                'meeting_name' => $m['meeting_name'] ?? null,
                'country_name' => $m['country_name'] ?? null,
            ];
        }
        $status = f1_get_session_status((int)$focus['session_key'], $focus);
    } catch (Throwable $e) {
        error_log('[F1Tracker] f1_get_livetiming_focus (meeting/statut) : ' . $e->getMessage());
    }

    return [
        'session' => [
            'session_key'  => $focus['session_key']  ?? null,
            'session_name' => $focus['session_name'] ?? null,
            'session_type' => $focus['session_type'] ?? null,
            'meeting_key'  => $focus['meeting_key']  ?? null,
            'year'         => isset($focus['year']) ? (int)$focus['year'] : ($startParis ? (int)$startParis->format('Y') : null),
            'date_start'   => $startParis?->format(DateTime::ATOM),
            'date_end'     => $endParis?->format(DateTime::ATOM),
            'phase'        => $phase,
        ],
        'meeting' => $meeting,
        'status'  => $status,
    ];
}

/**
 * Classement d'une session : une ligne par pilote, triée par position.
 * Vue essentielle : position, pilote, écart, pneu. Détails : derniers tours,
 * secteurs, relais, arrêts.
 * Pour l'instant utilisé uniquement en mode démo (live timing réel écarté).
 */
function f1_get_classification(int $sessionKey): array
{
    $q = 'session_key=' . $sessionKey;

    // Dernière valeur par pilote (les endpoints renvoient un historique daté)
    $latest = static function (array $list, string $dateField = 'date'): array {
        $out = [];
        foreach ($list as $e) {
            $n = (int)($e['driver_number'] ?? 0);
            if ($n <= 0) continue;
            if (!isset($out[$n]) || strcmp((string)($e[$dateField] ?? ''), (string)($out[$n][$dateField] ?? '')) >= 0) {
                $out[$n] = $e;
            }
        }
        return $out;
    };

    $drivers   = $latest(openf1_get('drivers?' . $q), 'driver_number');
    $positions = $latest(openf1_get('position?' . $q));
    $intervals = $latest(openf1_get('intervals?' . $q));

    $stints = [];
    foreach (openf1_get('stints?' . $q) as $s) {
        $stints[(int)($s['driver_number'] ?? 0)][] = $s;
    }

    $lapsByDriver = [];
    $overallBest  = null;
    foreach (openf1_get('laps?' . $q) as $l) {
        $n = (int)($l['driver_number'] ?? 0);
        $lapsByDriver[$n][(int)($l['lap_number'] ?? 0)] = $l;
        $d = isset($l['lap_duration']) ? (float)$l['lap_duration'] : null;
        if ($d !== null && $d > 0 && ($overallBest === null || $d < $overallBest)) $overallBest = $d;
    }

    $pits = [];
    foreach (openf1_get('pit?' . $q) as $p) {
        $pits[(int)($p['driver_number'] ?? 0)][] = (int)($p['lap_number'] ?? 0);
    }

    $num = static fn($v): ?float => is_numeric($v) ? round((float)$v, 3) : null;

    $rows = [];
    foreach ($drivers as $n => $d) {
        $laps = $lapsByDriver[$n] ?? [];
        ksort($laps);
        $last = $laps ? end($laps) : null;

        $best = null;
        foreach ($laps as $l) {
            $dur = $num($l['lap_duration'] ?? null);
            if ($dur !== null && $dur > 0 && ($best === null || $dur < $best)) $best = $dur;
        }

        $driverStints = $stints[$n] ?? [];
        usort($driverStints, static fn($a, $b) => ($a['stint_number'] ?? 0) <=> ($b['stint_number'] ?? 0));
        $current = $driverStints ? end($driverStints) : null;

        // Écart : nombre de secondes, ou texte OpenF1 du type "+1 LAP"
        $gap = $intervals[$n]['gap_to_leader'] ?? null;
        $gap = is_numeric($gap) ? round((float)$gap, 3) : (is_string($gap) ? mb_substr($gap, 0, 12) : null);

        // Couleur d'écurie : uniquement un hexadécimal valide (évite toute injection côté JS/CSS)
        $colour = team_colour_hex($d['team_colour'] ?? null);

        $rows[] = [
            'position'      => isset($positions[$n]['position']) ? (int)$positions[$n]['position'] : null,
            'driver_number' => $n,
            'acronym'       => (string)($d['name_acronym'] ?? ''),
            'name'          => trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: (string)($d['full_name'] ?? ''),
            'team'          => (string)($d['team_name'] ?? ''),
            'team_colour'   => $colour,
            'gap_to_leader' => $gap,
            'interval'      => $num($intervals[$n]['interval'] ?? null),
            'compound'      => $current ? strtoupper((string)($current['compound'] ?? '')) : null,
            'tyre_age'      => $current && $last
                ? max(0, (int)$last['lap_number'] - (int)($current['lap_start'] ?? 1) + 1 + (int)($current['tyre_age_at_start'] ?? 0))
                : null,
            'laps_completed' => $last ? (int)$last['lap_number'] : 0,
            'last_lap'      => $last ? $num($last['lap_duration'] ?? null) : null,
            'best_lap'      => $best,
            'has_overall_best' => $best !== null && $overallBest !== null && abs($best - $overallBest) < 0.0005,
            'sectors'       => $last ? [
                $num($last['duration_sector_1'] ?? null),
                $num($last['duration_sector_2'] ?? null),
                $num($last['duration_sector_3'] ?? null),
            ] : [],
            'stints'        => array_map(static fn($s) => [
                'compound' => strtoupper((string)($s['compound'] ?? '')),
                'laps'     => max(0, (int)($s['lap_end'] ?? 0) - (int)($s['lap_start'] ?? 0) + 1),
            ], $driverStints),
            'pit_count'     => count($pits[$n] ?? []),
            'last_pit_lap'  => ($pits[$n] ?? []) ? max($pits[$n]) : null,
        ];
    }

    usort($rows, static fn($a, $b) => ($a['position'] ?? 99) <=> ($b['position'] ?? 99));
    return $rows;
}

/**
 * Navigation en cascade saison > Grand Prix > session du live timing.
 * Résout la session à afficher à partir des choix de l'URL, en ignorant ceux
 * qui ne vont pas ensemble (ex. une session d'un autre Grand Prix que celui choisi).
 * Renvoie null pour laisser le choix par défaut (session en cours, sinon la prochaine,
 * sinon la dernière de la saison).
 */
function f1_resolve_session_choice(?int $year, ?int $meetingKey, ?int $sessionKey): ?int
{
    if ($sessionKey !== null) {
        $s = openf1_get('sessions?session_key=' . $sessionKey)[0] ?? null;
        $ok = $s !== null
            && ($meetingKey === null || (int)($s['meeting_key'] ?? 0) === $meetingKey)
            && ($year === null || (int)($s['year'] ?? 0) === $year);
        if ($ok) {
            return $sessionKey;
        }
    }

    if ($meetingKey !== null) {
        $sessions = openf1_get('sessions?meeting_key=' . $meetingKey);
        if ($sessions && ($year === null || (int)($sessions[0]['year'] ?? 0) === $year)) {
            sort_sessions_by_start($sessions);
            $pick = pick_focus_session($sessions, new DateTime('now', new DateTimeZone('Europe/Paris')));
            return $pick ? (int)$pick['session_key'] : null;
        }
    }

    if ($year !== null && $year !== (int)date('Y')) {
        // Autre saison : sa session focus (la dernière si la saison est terminée)
        $sessions = openf1_get("sessions?year={$year}");
        sort_sessions_by_start($sessions);
        $pick = pick_focus_session($sessions, new DateTime('now', new DateTimeZone('Europe/Paris')));
        return $pick ? (int)$pick['session_key'] : null;
    }

    return null;
}

/**
 * Options des trois listes de la navigation en cascade, pour la session affichée.
 */
function f1_get_session_picker(int $year, int $meetingKey): array
{
    $meetings = f1_get_meetings($year);
    usort($meetings, static fn($a, $b) =>
        strtotime((string)($a['weekend_start'] ?? '')) <=> strtotime((string)($b['weekend_start'] ?? ''))
    );

    return [
        'years'    => f1_get_years(),
        'meetings' => array_map(static fn($m) => [
            'meeting_key'  => $m['meeting_key'],
            'meeting_name' => $m['meeting_name'],
            'meeting_label' => $m['meeting_label'],
        ], $meetings),
        'sessions' => array_map(static fn($s) => [
            'session_key'  => $s['session_key'],
            'session_name' => $s['session_name'],
            'session_label' => $s['session_label'],
            'paris_start'  => $s['paris_start'],
            'is_cancelled' => $s['is_cancelled'],
        ], f1_get_meeting($meetingKey)['sessions'] ?? []),
    ];
}

/**
 * Résultats des sessions terminées d'un Grand Prix (essais, qualifications, sprint, course).
 * Une entrée par session ayant des résultats, dans l'ordre chronologique :
 *   [session_key, session_name, kind ('race' | 'qualifying' | 'practice'), winner, rows[]]
 * Chaque ligne : position (null si non classé), status ('classified' | 'dnf' | 'dns' | 'dsq' |
 * 'unclassified' : ni position ni cause fournies), pilote (acronym, name, first_name, last_name,
 * team, team_colour, second_car : plus grand numéro de l'écurie dans la session), laps, points, duration, gap_to_leader, q[3].
 * $sessions : sessions de f1_get_meeting() si déjà chargées (évite un appel).
 * $courseKey : course ou sprint affiché, dont la grille et les pneus seront demandés ensuite.
 */
function f1_get_meeting_results(int $meetingKey, ?array $sessions = null, ?int $courseKey = null): array
{
    $sessions ??= f1_get_meeting($meetingKey)['sessions'] ?? [];
    $now = time();

    $terminees = array_values(array_filter($sessions, static fn($s) =>
        empty($s['is_cancelled']) && !empty($s['date_end']) && strtotime((string)$s['date_end']) < $now
    ));
    if (!$terminees) {
        return [];
    }

    // Week-end terminé depuis plus de 6 h : les résultats ne bougent plus (30 j) ;
    // sinon ils peuvent encore être complétés ou corrigés (10 min)
    $finWeekend = max(array_map(static fn($s) => strtotime((string)($s['date_end'] ?? '')) ?: 0, $sessions));
    $ttl = $finWeekend < $now - 6 * 3600 ? CACHE_TTL_FINISHED : 600;

    // Cache vide : résultats, pilotes, grille et pneus de la session affichée d'un seul coup
    openf1_prefetch([
        'session_result?meeting_key=' . $meetingKey => $ttl,
        'drivers?meeting_key=' . $meetingKey        => $ttl,
    ] + ($courseKey !== null ? [
        'starting_grid?meeting_key=' . $meetingKey  => $ttl,
        'stints?session_key=' . $courseKey          => $ttl,
    ] : []));

    $resultats = openf1_get('session_result?meeting_key=' . $meetingKey, $ttl);
    if (!$resultats) {
        return [];
    }

    // Pilotes du week-end (une entrée par session côté OpenF1) : la plus récente l'emporte
    $pilotes = [];
    foreach (openf1_get('drivers?meeting_key=' . $meetingKey, $ttl) as $d) {
        $n = (int)($d['driver_number'] ?? 0);
        if ($n > 0 && (!isset($pilotes[$n]) || (int)($d['session_key'] ?? 0) >= (int)($pilotes[$n]['session_key'] ?? 0))) {
            $pilotes[$n] = $d;
        }
    }

    $parSession = [];
    foreach ($resultats as $r) {
        $parSession[(int)($r['session_key'] ?? 0)][] = $r;
    }

    $num = static fn($v): ?float => is_numeric($v) ? round((float)$v, 3) : null;
    $out = [];

    foreach ($terminees as $s) {
        $lignes = $parSession[(int)$s['session_key']] ?? [];
        if (!$lignes) continue;

        $type = (string)($s['session_type'] ?? '');
        $kind = $type === 'Race' ? 'race' : ($type === 'Qualifying' ? 'qualifying' : 'practice');

        $rows = [];
        foreach ($lignes as $r) {
            $n = (int)($r['driver_number'] ?? 0);
            $d = $pilotes[$n] ?? [];
            $nom = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: (string)($d['full_name'] ?? ('Pilote ' . $n));

            $duree = $r['duration'] ?? null;
            $ecart = $r['gap_to_leader'] ?? null;
            $q = [null, null, null];
            if (is_array($duree)) { // qualifications : [Q1, Q2, Q3]
                foreach (array_slice(array_values($duree), 0, 3) as $i => $v) $q[$i] = $num($v);
                $duree = null;
                foreach (array_reverse($q) as $v) { if ($v !== null) { $duree = $v; break; } }
                $ecart = is_array($ecart) ? null : $ecart;
            }

            $rows[] = [
                'position'      => isset($r['position']) && is_numeric($r['position']) ? (int)$r['position'] : null,
                'status'        => !empty($r['dsq']) ? 'dsq' : (!empty($r['dns']) ? 'dns' : (!empty($r['dnf']) ? 'dnf'
                    : (isset($r['position']) ? 'classified' : 'unclassified'))),
                'driver_number' => $n,
                'acronym'       => (string)($d['name_acronym'] ?? $n),
                'name'          => $nom,
                'first_name'    => (string)($d['first_name'] ?? ''),
                'last_name'     => (string)($d['last_name'] ?? '') ?: $nom,
                'team'          => (string)($d['team_name'] ?? ''),
                'team_colour'   => team_colour_hex($d['team_colour'] ?? null),
                'second_car'    => false,
                'laps'          => isset($r['number_of_laps']) ? (int)$r['number_of_laps'] : null,
                'points'        => $kind === 'race' && isset($r['points']) ? (float)$r['points'] : null,
                'duration'      => $num($duree),
                'gap_to_leader' => is_numeric($ecart) ? $num($ecart) : (is_string($ecart) ? mb_substr($ecart, 0, 12) : null),
                'q'             => $kind === 'qualifying' ? $q : null,
            ];
        }

        // Classés d'abord, puis non classés (abandons du plus long au plus court,
        // puis non classés, disqualifiés et non-partants)
        $rang = ['classified' => 0, 'dnf' => 1, 'unclassified' => 2, 'dsq' => 3, 'dns' => 4];
        $cle  = static fn($r) => [$r['position'] === null, $r['position'], $rang[$r['status']], -(int)$r['laps']];
        usort($rows, static fn($a, $b) => $cle($a) <=> $cle($b));

        // Coéquipiers : même couleur, le plus grand numéro a une barre évidée
        $premier = [];
        foreach ($rows as $r) {
            $premier[$r['team']] = min($premier[$r['team']] ?? PHP_INT_MAX, $r['driver_number']);
        }
        foreach ($rows as &$r) {
            $r['second_car'] = $r['team'] !== '' && $r['driver_number'] !== $premier[$r['team']];
        }
        unset($r);

        $out[] = [
            'session_key'  => (int)$s['session_key'],
            'session_name' => (string)($s['session_name'] ?? ''),
            'kind'         => $kind,
            'winner'       => $rows[0]['position'] === 1 ? $rows[0]['name'] : null,
            'rows'         => $rows,
        ];
    }

    return $out;
}

/**
 * Relais OpenF1 (endpoint stints) regroupés par pilote, un élément par train de pneus.
 * OpenF1 découpe parfois un même train en plusieurs relais : deux relais qui se suivent,
 * de même gomme et d'âge continu, n'en font qu'un. Fonction pure (tests/unit.php).
 *
 * @return array<int, list<array{compound: ?string, lap_start: int, lap_end: int, age: ?int}>>
 *   compound : 'soft' | 'medium' | 'hard' | 'intermediate' | 'wet', null si inconnu ;
 *   age : tours déjà faits par le train au début du relais
 */
function stints_merge(array $relais): array
{
    $gommes = ['SOFT', 'MEDIUM', 'HARD', 'INTERMEDIATE', 'WET'];
    usort($relais, static fn($a, $b) => [(int)($a['lap_start'] ?? 0), (int)($a['stint_number'] ?? 0)]
        <=> [(int)($b['lap_start'] ?? 0), (int)($b['stint_number'] ?? 0)]);

    $out = [];
    foreach ($relais as $r) {
        $n     = (int)($r['driver_number'] ?? 0);
        $debut = (int)($r['lap_start'] ?? 0);
        $fin   = (int)($r['lap_end'] ?? 0);
        if ($n <= 0 || $debut <= 0 || $fin < $debut) continue;

        $gomme = strtoupper((string)($r['compound'] ?? ''));
        $gomme = in_array($gomme, $gommes, true) ? strtolower($gomme) : null;
        $age   = isset($r['tyre_age_at_start']) && is_numeric($r['tyre_age_at_start']) ? (int)$r['tyre_age_at_start'] : null;

        $dernier = isset($out[$n]) ? array_key_last($out[$n]) : null;
        if ($dernier !== null) {
            $prec  = $out[$n][$dernier];
            $debut = max($debut, $prec['lap_end'] + 1); // relais qui se chevauchent
            if ($fin < $debut) continue;
            if ($gomme !== null && $gomme === $prec['compound'] && $age !== null && $prec['age'] !== null
                && $debut === $prec['lap_end'] + 1 && $age === $prec['age'] + $prec['lap_end'] - $prec['lap_start'] + 1) {
                $out[$n][$dernier]['lap_end'] = $fin;
                continue;
            }
        }
        $out[$n][] = ['compound' => $gomme, 'lap_start' => $debut, 'lap_end' => $fin, 'age' => $age];
    }
    return $out;
}

/**
 * Grille de départ et relais de pneus d'une course ou d'un sprint terminé.
 * La grille est publiée par OpenF1 sous la séance qui la fixe : qualifications pour la
 * course, qualifications sprint pour le sprint (pénalités comprises).
 * $sessions : sessions de f1_get_meeting().
 *
 * @return array{grid: array<int, int>, stints: array<int, list<array>>}  clés : numéros des pilotes
 */
function f1_get_race_strategy(int $meetingKey, int $sessionKey, array $sessions): array
{
    $course = null;
    foreach ($sessions as $s) {
        if ((int)$s['session_key'] === $sessionKey) $course = $s;
    }
    if (!$course || ($course['session_type'] ?? '') !== 'Race') {
        return ['grid' => [], 'stints' => []];
    }

    $fin = strtotime((string)($course['date_end'] ?? '')) ?: time();
    $ttl = $fin < time() - 6 * 3600 ? CACHE_TTL_FINISHED : 600;

    $sprint = ($course['session_name'] ?? '') === 'Sprint';
    $seance = null;
    foreach ($sessions as $s) {
        if (($s['session_type'] ?? '') === 'Qualifying' && str_starts_with((string)$s['session_name'], 'Sprint') === $sprint) {
            $seance = (int)$s['session_key'];
        }
    }

    $grille = [];
    foreach ($seance ? openf1_get('starting_grid?meeting_key=' . $meetingKey, $ttl) : [] as $g) {
        if ((int)($g['session_key'] ?? 0) === $seance && (int)($g['position'] ?? 0) > 0) {
            $grille[(int)$g['driver_number']] = (int)$g['position'];
        }
    }

    return ['grid' => $grille, 'stints' => stints_merge(openf1_get('stints?session_key=' . $sessionKey, $ttl))];
}

/**
 * Dernière course terminée d'une saison (accueil) : les trois premiers et leurs pneus.
 * $saison : f1_get_season_overview(). Renvoie [meeting, session_key, date_start, total (tours),
 * rows (3 premières lignes de f1_get_meeting_results()), stints, strategy_error], ou null si
 * aucune course n'est terminée ou publiée.
 */
function f1_get_last_race(array $saison): ?array
{
    $courus = array_filter($saison['meetings'], static fn($m) => $m['state'] === 'past' && $m['round'] !== null);
    $m = $courus ? end($courus) : null;
    if (!$m) {
        return null;
    }
    $cle = (int)$m['meeting_key'];
    $sessions = array_values(array_filter(
        openf1_get('sessions?year=' . (int)$saison['year']),
        static fn($s) => (int)($s['meeting_key'] ?? 0) === $cle
    ));
    sort_sessions_by_start($sessions);
    $course = null;
    foreach ($sessions as $s) {
        if (($s['session_name'] ?? '') === 'Race') $course = $s;
    }
    if (!$course) {
        return null;
    }

    $courseKey = (int)$course['session_key'];
    $res = null;
    foreach (f1_get_meeting_results($cle, $sessions, $courseKey) as $r) {
        if ($r['session_key'] === $courseKey) $res = $r;
    }
    if (!$res || !$res['rows']) {
        return null;
    }

    // Les pneus sont un complément : leur échec ne prive pas du podium
    $relais = [];
    $erreur = false;
    try {
        $relais = f1_get_race_strategy($cle, $courseKey, $sessions)['stints'];
    } catch (Throwable $e) {
        error_log('[F1Tracker] f1_get_last_race pneus : ' . $e->getMessage());
        $erreur = true;
    }
    $podium = array_slice($res['rows'], 0, 3);
    return [
        'meeting'        => $m,
        'session_key'    => $courseKey,
        'date_start'     => (string)$course['date_start'],
        'total'          => (int)max(array_map(static fn($r) => (int)$r['laps'], $res['rows'])),
        'rows'           => $podium,
        'stints'         => array_intersect_key($relais, array_flip(array_column($podium, 'driver_number'))),
        'strategy_error' => $erreur,
    ];
}

/**
 * Classement d'un championnat à partir des lignes OpenF1 (championship_drivers ou
 * championship_teams) d'un week-end. Un week-end avec sprint a deux sessions :
 * le départ vient de la première, l'état actuel de la dernière.
 * $cle : 'driver_number' ou 'team_name'. Fonction pure (testée dans tests/unit.php).
 *
 * @return array<int, array{key: int|string, position: ?int, points: float,
 *   points_gained: float, positions_gained: ?int, gap_to_leader: float}>
 */
function championship_standings(array $lignes, string $cle): array
{
    $parCle = [];
    foreach ($lignes as $l) {
        if (!isset($l[$cle])) continue;
        $parCle[(string)$l[$cle]][] = $l;
    }

    $classement = [];
    foreach ($parCle as $k => $liste) {
        usort($liste, static fn($a, $b) => (int)($a['session_key'] ?? 0) <=> (int)($b['session_key'] ?? 0));
        $debut = $liste[0];
        $fin   = $liste[count($liste) - 1];

        $points      = (float)($fin['points_current'] ?? 0);
        $pointsAvant = (float)($debut['points_start'] ?? $points);
        $posAvant    = isset($debut['position_start']) ? (int)$debut['position_start'] : null;
        $pos         = isset($fin['position_current']) ? (int)$fin['position_current'] : null;

        $classement[] = [
            'key'              => $cle === 'driver_number' ? (int)$k : (string)$k,
            'position'         => $pos,
            'points'           => $points,
            'points_gained'    => round($points - $pointsAvant, 1),
            'positions_gained' => $pos !== null && $posAvant !== null ? $posAvant - $pos : null,
            'gap_to_leader'    => 0.0,
        ];
    }

    usort($classement, static fn($a, $b) =>
        [$a['position'] === null, $a['position'], -$a['points']] <=> [$b['position'] === null, $b['position'], -$b['points']]
    );

    $tete = $classement[0]['points'] ?? 0.0;
    foreach ($classement as &$c) {
        $c['gap_to_leader'] = round($tete - $c['points'], 1);
    }
    unset($c);

    return $classement;
}

/**
 * Championnats pilotes et constructeurs d'une saison, après un Grand Prix donné
 * ($meetingKey, sinon le dernier couru). Renvoie :
 *   year, meetings (GP courus : meeting_key, meeting_name, round), meeting (GP affiché),
 *   rounds_total, complete (saison terminée et GP affiché = dernière manche),
 *   drivers[] (classement + acronym, name, first_name, last_name, team, team_colour, second_car),
 *   teams[] (+ team_colour).
 */
function f1_get_championship(int $year, ?int $meetingKey = null): array
{
    $saison = f1_get_season_overview($year);
    $courus = array_values(array_filter($saison['meetings'], static fn($m) =>
        $m['state'] === 'past' && $m['round'] !== null
    ));

    $vide = [
        'year' => $year, 'meetings' => [], 'meeting' => null, 'rounds_total' => $saison['rounds_total'],
        'complete' => false, 'drivers' => [], 'teams' => [],
    ];
    if (!$courus) {
        return $vide;
    }

    $options = array_map(static fn($m) => [
        'meeting_key'  => (int)$m['meeting_key'],
        'meeting_name' => (string)$m['meeting_name'],
        'round'        => (int)$m['round'],
    ], $courus);

    // GP demandé s'il a été couru cette saison, sinon le dernier couru
    $indexes = array_column($options, 'meeting_key');
    $index   = $meetingKey !== null && in_array($meetingKey, $indexes, true)
        ? array_search($meetingKey, $indexes, true)
        : count($courus) - 1;

    // Classement pas encore publié pour le dernier GP : on remonte d'un Grand Prix
    $pilotesBruts = $equipesBrutes = [];
    for ($essai = 0; $essai < 2 && $index >= 0; $essai++, $index--) {
        $m   = $courus[$index];
        $fin = $m['weekend_end'] ? strtotime($m['weekend_end']) : time();
        $ttl = $fin < time() - 6 * 3600 ? CACHE_TTL_FINISHED : 600;

        openf1_prefetch(array_fill_keys([
            'championship_drivers?meeting_key=' . (int)$m['meeting_key'],
            'championship_teams?meeting_key=' . (int)$m['meeting_key'],
            'drivers?meeting_key=' . (int)$m['meeting_key'],
        ], $ttl));
        $pilotesBruts = openf1_get('championship_drivers?meeting_key=' . (int)$m['meeting_key'], $ttl);
        if ($pilotesBruts) {
            $equipesBrutes = openf1_get('championship_teams?meeting_key=' . (int)$m['meeting_key'], $ttl);
            break;
        }
        if ($meetingKey !== null) break; // GP choisi explicitement : pas de repli
    }
    if (!$pilotesBruts) {
        return ['meetings' => $options] + $vide;
    }

    // Noms, écuries et couleurs des pilotes de ce week-end
    $infos = [];
    $couleurEcurie = [];
    foreach (openf1_get('drivers?meeting_key=' . (int)$m['meeting_key'], $ttl) as $d) {
        $n = (int)($d['driver_number'] ?? 0);
        if ($n <= 0) continue;
        if (!isset($infos[$n]) || (int)($d['session_key'] ?? 0) >= (int)($infos[$n]['session_key'] ?? 0)) {
            $infos[$n] = $d;
        }
        if (!empty($d['team_name']) && ($c = team_colour_hex($d['team_colour'] ?? null))) {
            $couleurEcurie[(string)$d['team_name']] = $c;
        }
    }

    // Pilotes classés mais absents de ce week-end (remplacés, blessés…) : leur dernière
    // apparition dans la saison, jusqu'au Grand Prix affiché
    $premierGp = (int)$options[0]['meeting_key'];
    $manquants = [];
    foreach (array_column($pilotesBruts, 'driver_number') as $n) {
        $n = (int)$n;
        if ($n <= 0 || isset($infos[$n])) continue;
        $manquants[$n] = sprintf('drivers?driver_number=%d&meeting_key>=%d&meeting_key<=%d',
            $n, $premierGp, (int)$m['meeting_key']);
    }
    openf1_prefetch(array_fill_keys(array_slice(array_values($manquants), 0, 4), $ttl));
    foreach ($manquants as $n => $chemin) {
        $historique = openf1_get($chemin, $ttl);
        usort($historique, static fn($a, $b) => (int)($a['session_key'] ?? 0) <=> (int)($b['session_key'] ?? 0));
        if ($historique) {
            $infos[$n] = $historique[count($historique) - 1];
        }
    }

    $pilotes = array_map(static function ($c) use ($infos) {
        $d = $infos[$c['key']] ?? [];
        return $c + [
            'acronym'     => (string)($d['name_acronym'] ?? $c['key']),
            'name'        => trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: (string)($d['full_name'] ?? ('Pilote ' . $c['key'])),
            'first_name'  => (string)($d['first_name'] ?? ''),
            'last_name'   => (string)($d['last_name'] ?? ''),
            'team'        => (string)($d['team_name'] ?? ''),
            'team_colour' => team_colour_hex($d['team_colour'] ?? null),
        ];
    }, championship_standings($pilotesBruts, 'driver_number'));

    // Coéquipiers : barre évidée sauf pour le plus petit numéro de l'écurie (DESIGN.md, section 3)
    $premier = [];
    foreach ($pilotes as $p) {
        $premier[$p['team']] = min($premier[$p['team']] ?? PHP_INT_MAX, $p['key']);
    }
    foreach ($pilotes as &$p) {
        $p['second_car'] = $p['team'] !== '' && $p['key'] !== $premier[$p['team']];
    }
    unset($p);

    $equipes = array_map(static fn($c) => $c + [
        'team_colour' => $couleurEcurie[$c['key']] ?? null,
    ], championship_standings($equipesBrutes, 'team_name'));

    return [
        'year'         => $year,
        'meetings'     => $options,
        'meeting'      => $options[$index],
        'rounds_total' => $saison['rounds_total'],
        'complete'     => $saison['rounds_done'] >= $saison['rounds_total'] && $index === count($options) - 1,
        'drivers'      => $pilotes,
        'teams'        => $equipes,
    ];
}

/**
 * Évolution du championnat des pilotes, manche par manche (fonction pure).
 * $lignes : `championship_drivers` de toute la saison (une ligne par pilote et par séance
 * qui compte : course, et sprint les week-ends qui en ont) ; $manches : Grands Prix courus
 * dans l'ordre ([meeting_key, …]). Pour chaque manche, la dernière séance du week-end
 * (sprint compris) donne les points et la place. Un pilote absent d'une manche garde ses
 * points et sa place précédents ; avant sa première apparition : null (pas de ligne).
 * Renvoie [numéro => ['points' => [...], 'positions' => [...]]] (un indice par manche).
 */
function championship_progression_compute(array $lignes, array $manches): array
{
    $derniere = []; // meeting_key => session_key de la dernière séance du week-end
    foreach ($lignes as $l) {
        $mk = (int)($l['meeting_key'] ?? 0);
        $derniere[$mk] = max($derniere[$mk] ?? 0, (int)($l['session_key'] ?? 0));
    }
    $parManche = [];
    foreach ($lignes as $l) {
        $mk = (int)($l['meeting_key'] ?? 0);
        $n  = (int)($l['driver_number'] ?? 0);
        if ($n > 0 && (int)($l['session_key'] ?? 0) === $derniere[$mk]) {
            $parManche[$mk][$n] = [(float)($l['points_current'] ?? 0), isset($l['position_current']) ? (int)$l['position_current'] : null];
        }
    }

    $series = [];
    foreach ($manches as $i => $mk) {
        foreach ($parManche[(int)$mk] ?? [] as $n => [$pts, $pos]) {
            $series[$n] ??= ['points' => array_fill(0, count($manches), null), 'positions' => array_fill(0, count($manches), null)];
            $series[$n]['points'][$i] = $pts;
            $series[$n]['positions'][$i] = $pos;
        }
    }
    // Absent d'une manche après sa première apparition : valeurs reprises de la précédente
    foreach ($series as &$s) {
        for ($i = 1, $c = count($manches); $i < $c; $i++) {
            if ($s['points'][$i] === null && $s['points'][$i - 1] !== null) {
                $s['points'][$i] = $s['points'][$i - 1];
                $s['positions'][$i] = $s['positions'][$i - 1];
            }
        }
    }
    unset($s);
    return $series;
}

/**
 * Évolution du championnat des pilotes jusqu'au Grand Prix affiché (championship.php) :
 *   rounds[]  : round, meeting_key, meeting_name
 *   drivers[] : pilotes du classement affiché (même ordre, mêmes champs), plus serie[]
 *               (points cumulés) et serie_positions[] : un indice par manche, null avant
 *               leur première course
 * Un seul appel OpenF1 pour la saison (`championship_drivers` filtré sur les numéros de
 * Grand Prix), refiltré sur les manches de la saison. Même cache que le championnat.
 */
function f1_get_championship_progression(int $year, ?int $meetingKey = null): array
{
    $championnat = f1_get_championship($year, $meetingKey);
    $vide = ['year' => $year, 'rounds' => [], 'drivers' => []];
    if (!$championnat['drivers'] || !$championnat['meeting']) {
        return $vide;
    }
    // Manches jusqu'à celle du classement affiché
    $manches = [];
    foreach ($championnat['meetings'] as $m) {
        $manches[] = $m;
        if ($m['meeting_key'] === $championnat['meeting']['meeting_key']) break;
    }
    $cles = array_map(static fn($m) => (int)$m['meeting_key'], $manches);

    // Saison finie, ou classement d'une manche passée : plus rien ne bouge
    $derniere = end($championnat['meetings']);
    $ttl = $championnat['complete'] || $derniere['meeting_key'] !== $championnat['meeting']['meeting_key'] ? CACHE_TTL_FINISHED : 600;
    $lignes = array_filter(
        openf1_get(sprintf('championship_drivers?meeting_key>=%d&meeting_key<=%d', min($cles), max($cles)), $ttl),
        static fn($l) => in_array((int)($l['meeting_key'] ?? 0), $cles, true)
    );
    $series = championship_progression_compute(array_values($lignes), $cles);

    $pilotes = [];
    foreach ($championnat['drivers'] as $d) {
        if (!isset($series[(int)$d['key']])) continue;
        $s = $series[(int)$d['key']];
        $pilotes[] = $d + ['serie' => $s['points'], 'serie_positions' => $s['positions']];
    }
    return [
        'year'    => $year,
        'rounds'  => $manches,
        'drivers' => $pilotes,
    ];
}

/**
 * Saison d'une écurie à partir des fiches de ses pilotes (fonction pure, team.php).
 * $saisons : résultats de f1_get_driver_season() pour chacun de ses pilotes.
 *   stats  : wins, podiums, poles, dnfs (cumulés), best (meilleur résultat en course), rounds
 *            (Grands Prix disputés par au moins un de ses pilotes)
 *   rounds : une ligne par Grand Prix couru : meilleur résultat en course de l'écurie
 *            (position et acronyme ; null si aucun de ses pilotes n'est classé), points du
 *            week-end (sprint compris), absent si aucun de ses pilotes n'y était
 */
function team_season_compute(array $saisons): array
{
    $stats = ['wins' => 0, 'podiums' => 0, 'poles' => 0, 'dnfs' => 0, 'best' => null, 'rounds' => 0];
    $manches = [];
    foreach ($saisons as $s) {
        foreach (['wins', 'podiums', 'poles', 'dnfs'] as $k) {
            $stats[$k] += (int)($s['stats'][$k] ?? 0);
        }
        $meilleur = $s['stats']['best'] ?? null;
        if ($meilleur !== null && ($stats['best'] === null || $meilleur < $stats['best'])) {
            $stats['best'] = $meilleur;
        }
        foreach ($s['rounds'] as $r) {
            $mk = (int)$r['meeting_key'];
            $manches[$mk] ??= ['round' => $r['round'], 'meeting_key' => $mk, 'meeting_name' => $r['meeting_name'],
                'country_code' => $r['country_code'] ?? null, 'absent' => true, 'best' => null, 'points' => 0.0];
            if (!empty($r['absent'])) continue;
            $manches[$mk]['absent'] = false;
            $manches[$mk]['points'] = round($manches[$mk]['points'] + (float)$r['points'], 1);
            // Un abandon classé (90 % de la distance) garde sa position ; un disqualifié n'en a pas
            $pos = in_array($r['race']['status'] ?? null, ['classified', 'dnf'], true) ? ($r['race']['position'] ?? null) : null;
            if ($pos !== null && ($manches[$mk]['best'] === null || $pos < $manches[$mk]['best']['position'])) {
                $manches[$mk]['best'] = ['position' => (int)$pos, 'acronym' => $s['driver']['acronym'],
                    'name' => ($s['driver']['last_name'] ?? '') ?: $s['driver']['acronym']];
            }
        }
    }
    usort($manches, static fn($a, $b) => $a['round'] <=> $b['round']);
    $stats['rounds'] = count(array_filter($manches, static fn($m) => !$m['absent']));
    return ['stats' => $stats, 'rounds' => $manches];
}

/**
 * Fiche d'une écurie pour une saison (team.php) : null si l'écurie n'y figure pas.
 * Place et points au championnat des constructeurs, pilotes (comme sur drivers.php),
 * bilan et Grand Prix par Grand Prix (team_season_compute() sur les fiches de ses pilotes,
 * même cache que driver.php). $nom : nom OpenF1 exact (« Red Bull Racing »).
 */
function f1_get_team_season(int $year, string $nom): ?array
{
    $liste = f1_get_drivers_list($year);
    foreach ($liste['teams'] as $ecurie) {
        if ($ecurie['team'] !== $nom) continue;
        $saisons = array_values(array_filter(array_map(
            static fn($p) => f1_get_driver_season($year, (int)$p['key']), $ecurie['drivers'])));
        return $ecurie + team_season_compute($saisons) + [
            'year' => $year, 'complete' => $liste['complete'], 'meeting' => $liste['meeting'],
        ];
    }
    return null;
}

/**
 * Pilotes regroupés par écurie (fonction pure, page des pilotes).
 * $pilotes : lignes de f1_get_championship()['drivers'] (key = numéro, name, acronym, team,
 * team_colour, position, points) ; $ecuries : ['teams'] (key = nom, position, points).
 * Écuries dans l'ordre du championnat des constructeurs (celles absentes du classement à
 * la fin, par ordre alphabétique) ; pilotes d'une écurie dans l'ordre du championnat.
 * Un pilote qui a changé d'écurie apparaît dans sa dernière écurie.
 */
function drivers_by_team(array $pilotes, array $ecuries): array
{
    $rang = [];
    foreach ($ecuries as $e) {
        $rang[(string)$e['key']] = $e;
    }

    $groupes = [];
    foreach ($pilotes as $p) {
        $nom = (string)($p['team'] ?? '') ?: 'Écurie inconnue';
        $groupes[$nom] ??= [
            'team'        => $nom,
            'team_colour' => $rang[$nom]['team_colour'] ?? null,
            'position'    => isset($rang[$nom]['position']) ? (int)$rang[$nom]['position'] : null,
            'points'      => $rang[$nom]['points'] ?? null,
            'drivers'     => [],
        ];
        $groupes[$nom]['team_colour'] ??= $p['team_colour'] ?? null;
        $groupes[$nom]['drivers'][] = $p;
    }

    $ordre = static fn(?int $pos): int => $pos ?? PHP_INT_MAX;
    foreach ($groupes as &$g) {
        usort($g['drivers'], static fn($a, $b) => [$ordre($a['position'] ?? null), (int)$a['key']]
            <=> [$ordre($b['position'] ?? null), (int)$b['key']]);
    }
    unset($g);
    usort($groupes, static fn($a, $b) => [$ordre($a['position']), $a['team']] <=> [$ordre($b['position']), $b['team']]);
    return $groupes;
}

/**
 * Pilotes d'une saison, par écurie (drivers.php) : ceux du championnat après le dernier
 * Grand Prix couru (place et points). Avant la première course, les engagés du dernier
 * week-end disputé (essais de pré-saison), sans classement. Aucun appel OpenF1 en plus
 * du championnat (même cache), sauf dans ce cas de repli.
 *   teams[] : drivers_by_team() ; meeting : Grand Prix du classement (null si repli)
 */
function f1_get_drivers_list(int $year): array
{
    $championnat = f1_get_championship($year);
    if ($championnat['drivers']) {
        return ['year' => $year, 'meeting' => $championnat['meeting'], 'complete' => $championnat['complete'],
            'teams' => drivers_by_team($championnat['drivers'], $championnat['teams'])];
    }

    // Repli : dernier week-end commencé de la saison (essais compris)
    $commences = array_filter(f1_get_meetings($year), static fn($m) => !$m['is_cancelled']
        && $m['weekend_start'] && strtotime($m['weekend_start']) <= time());
    usort($commences, static fn($a, $b) => strtotime((string)$a['weekend_start']) <=> strtotime((string)$b['weekend_start']));
    $dernier = $commences ? end($commences) : null;
    $pilotes = [];
    if ($dernier) {
        foreach (openf1_get('drivers?meeting_key=' . (int)$dernier['meeting_key']) as $d) {
            $n = (int)($d['driver_number'] ?? 0);
            if ($n <= 0) continue;
            $pilotes[$n] = [
                'key'         => $n,
                'acronym'     => (string)($d['name_acronym'] ?? $n),
                'name'        => trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: (string)($d['full_name'] ?? ('Pilote ' . $n)),
                'first_name'  => (string)($d['first_name'] ?? ''),
                'last_name'   => (string)($d['last_name'] ?? ''),
                'team'        => (string)($d['team_name'] ?? ''),
                'team_colour' => team_colour_hex($d['team_colour'] ?? null),
                'position'    => null,
                'points'      => null,
            ];
        }
    }
    return ['year' => $year, 'meeting' => null, 'complete' => false, 'teams' => drivers_by_team(array_values($pilotes), [])];
}

/**
 * Sessions à exporter vers un agenda (.ics) : tout un Grand Prix ($meetingKey) ou toute
 * une saison ($year). $coursesSeules : uniquement les courses et les sprints.
 * Les sessions annulées restent présentes (STATUS:CANCELLED) pour que les agendas abonnés
 * les retirent ou les barrent.
 * Renvoie [nom du calendrier, événements, nom de fichier] — cf. ics_build_calendar().
 */
function f1_get_agenda(?int $year, ?int $meetingKey, bool $coursesSeules = false): array
{
    if ($meetingKey !== null) {
        $detail = f1_get_meeting($meetingKey);
        if (!$detail) {
            return [null, [], null];
        }
        $meetings = [$detail['meeting']];
        // Les sessions de f1_get_meeting() ne portent pas leur meeting_key
        $sessions = array_map(static fn($s) => $s + ['meeting_key' => $meetingKey], $detail['sessions']);
        $annee    = $detail['meeting']['weekend_start'] ? (int)substr($detail['meeting']['weekend_start'], 0, 4) : (int)date('Y');
        $base     = meeting_name_fr($detail['meeting']['meeting_name'] ?? null) . ' ' . $annee;
        $nom      = $base . ' – F1 Tracker';
    } else {
        $meetings = f1_get_meetings((int)$year);
        $sessions = openf1_get("sessions?year=" . (int)$year);
        $base     = 'F1 ' . (int)$year . ($coursesSeules ? ' courses' : '');
        $nom      = 'F1 ' . (int)$year . ($coursesSeules ? ' (courses)' : '') . ' – F1 Tracker';
    }

    $parCle = [];
    foreach ($meetings as $m) {
        $parCle[(int)$m['meeting_key']] = $m;
    }

    $evenements = [];
    foreach ($sessions as $s) {
        $m = $parCle[(int)($s['meeting_key'] ?? 0)] ?? null;
        if (!$m || empty($s['date_start']) || empty($s['date_end'])) continue;
        if ($coursesSeules && ($s['session_type'] ?? '') !== 'Race') continue;

        $local = utc_to_local_with_offset(
            new DateTime((string)$s['date_start'], new DateTimeZone('UTC')),
            parse_gmt_offset_to_minutes($s['gmt_offset'] ?? null)
        );
        $annule = !empty($s['is_cancelled']) || !empty($m['is_cancelled']);

        $evenements[] = [
            'uid'         => 'session-' . (int)$s['session_key'] . '@f1-tracker',
            'start'       => (string)$s['date_start'],
            'end'         => (string)$s['date_end'],
            'summary'     => (session_name_fr($s['session_name'] ?? null) ?: 'Session') . ' – ' . (meeting_name_fr($m['meeting_name'] ?? null) ?: 'Grand Prix'),
            'location'    => trim(($m['circuit'] ?? '') . ', ' . country_name_fr($m['country_name'] ?? null), ', '),
            'description' => 'Heure locale du circuit : ' . format_day_long_fr($local) . ' à ' . $local->format('H:i') . '.'
                . ($annule ? "\nSession annulée." : ''),
            'meeting_key' => (int)$m['meeting_key'],
            'cancelled'   => $annule,
        ];
    }

    usort($evenements, static fn($a, $b) => strtotime($a['start']) <=> strtotime($b['start']));
    return [$nom, $evenements, slugify($base) . '.ics'];
}

/**
 * Faits marquants d'une course, à partir des lignes brutes OpenF1 (fonction pure,
 * testée dans tests/unit.php) :
 *   fastest_lap  : [driver_number, time, lap]     — tour le plus rapide
 *   top_speed    : [driver_number, speed]         — vitesse maximale au piège à vitesse (st_speed)
 *   fastest_stop : [driver_number, duration, lap, kind] — arrêt le plus court : temps à l'arrêt
 *                  (kind 'stop', depuis 2025) ou, à défaut, temps dans la voie des stands ('lane')
 *   overtakes    : [count, driver_number, driver_count] — total et pilote qui a le plus dépassé
 * Chaque entrée vaut null si la donnée manque.
 */
function race_highlights_compute(array $tours, array $arrets, array $depassements): array
{
    $meilleur = null;
    $vitesse  = null;
    foreach ($tours as $t) {
        $d = isset($t['lap_duration']) && is_numeric($t['lap_duration']) ? (float)$t['lap_duration'] : null;
        if ($d !== null && $d > 0 && ($meilleur === null || $d < $meilleur['time'])) {
            $meilleur = ['driver_number' => (int)$t['driver_number'], 'time' => round($d, 3), 'lap' => (int)($t['lap_number'] ?? 0)];
        }
        $v = isset($t['st_speed']) && is_numeric($t['st_speed']) ? (int)$t['st_speed'] : null;
        if ($v !== null && $v > 0 && ($vitesse === null || $v > $vitesse['speed'])) {
            $vitesse = ['driver_number' => (int)$t['driver_number'], 'speed' => $v];
        }
    }

    // Arrêt le plus court : temps à l'arrêt s'il existe (≥ 1,5 s pour écarter les valeurs aberrantes),
    // sinon temps passé dans la voie des stands
    $arret = null;
    $avecArret = array_filter($arrets, static fn($a) => isset($a['stop_duration']) && is_numeric($a['stop_duration']) && (float)$a['stop_duration'] >= 1.5);
    $source = $avecArret ? 'stop' : 'lane';
    // Sans temps à l'arrêt, les passages du 1er tour sont ignorés : ce sont souvent des
    // rentrées au stand sous drapeau rouge, pas des arrêts
    $candidats = $avecArret ?: array_filter($arrets, static fn($a) => (int)($a['lap_number'] ?? 0) > 1);
    foreach ($candidats as $a) {
        $d = $source === 'stop' ? (float)$a['stop_duration'] : (is_numeric($a['pit_duration'] ?? null) ? (float)$a['pit_duration'] : null);
        if ($d !== null && $d > 0 && ($arret === null || $d < $arret['duration'])) {
            $arret = ['driver_number' => (int)$a['driver_number'], 'duration' => round($d, 1), 'lap' => (int)($a['lap_number'] ?? 0), 'kind' => $source];
        }
    }

    $parPilote = [];
    foreach ($depassements as $o) {
        $n = (int)($o['overtaking_driver_number'] ?? 0);
        if ($n > 0) $parPilote[$n] = ($parPilote[$n] ?? 0) + 1;
    }
    arsort($parPilote);
    $depasse = $depassements ? [
        'count'         => count($depassements),
        'driver_number' => $parPilote ? (int)array_key_first($parPilote) : null,
        'driver_count'  => $parPilote ? (int)reset($parPilote) : null,
    ] : null;

    return ['fastest_lap' => $meilleur, 'top_speed' => $vitesse, 'fastest_stop' => $arret, 'overtakes' => $depasse];
}

/**
 * Faits marquants d'une course terminée (session OpenF1 de type Race), avec le nom,
 * l'acronyme, l'écurie et la couleur de chaque pilote cité. null si la session n'est
 * pas une course terminée.
 */
function f1_get_race_highlights(int $sessionKey): ?array
{
    $session = openf1_get('sessions?session_key=' . $sessionKey)[0] ?? null;
    $fin = $session ? strtotime((string)($session['date_end'] ?? '')) : false;
    if (!$session || ($session['session_type'] ?? '') !== 'Race' || !empty($session['is_cancelled']) || !$fin || $fin > time()) {
        return null;
    }

    // Course finie depuis plus de 6 h : ces données ne bougent plus
    $ttl = $fin < time() - 6 * 3600 ? CACHE_TTL_FINISHED : 600;
    $q   = 'session_key=' . $sessionKey;
    $faits = race_highlights_compute(
        openf1_get('laps?' . $q, $ttl),
        openf1_get('pit?' . $q, $ttl),
        openf1_get('overtakes?' . $q, $ttl)
    );

    $pilotes = [];
    foreach (openf1_get('drivers?meeting_key=' . (int)$session['meeting_key'], $ttl) as $d) {
        $n = (int)($d['driver_number'] ?? 0);
        if ($n > 0 && (!isset($pilotes[$n]) || (int)($d['session_key'] ?? 0) >= (int)($pilotes[$n]['session_key'] ?? 0))) {
            $pilotes[$n] = $d;
        }
    }

    foreach ($faits as &$f) {
        if ($f === null || empty($f['driver_number'])) continue;
        $d = $pilotes[$f['driver_number']] ?? [];
        $f['acronym']     = (string)($d['name_acronym'] ?? $f['driver_number']);
        $f['name']        = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: ('Pilote ' . $f['driver_number']);
        $f['team']        = (string)($d['team_name'] ?? '');
        $f['team_colour'] = team_colour_hex($d['team_colour'] ?? null);
    }
    unset($f);

    return $faits;
}

/**
 * Tracé d'un circuit à partir des positions d'une voiture pendant un tour (fonction pure).
 * $positions : lignes OpenF1 `location` (date, x, y) couvrant le tour ; $tour : ligne `laps`
 * (date_start, duration_sector_1, duration_sector_2). Les points sont lissés (moyenne
 * glissante sur 5) puis rééchantillonnés tous les CIRCUIT_PAS unités (1 unité ≈ 10 cm)
 * pour un tracé régulier. Renvoie null si les données sont trop maigres ou trouées.
 *   points  : [[x, y], …] dans l'ordre du tour, le premier sur la ligne de chronométrage
 *   sectors : [i2, i3], indices du premier point des secteurs 2 et 3
 */
const CIRCUIT_PAS = 60;

function circuit_trace_compute(array $positions, array $tour): ?array
{
    $instant = static fn(string $d): float => (float)(new DateTime($d))->format('U.u');
    if (empty($tour['date_start']) || empty($tour['duration_sector_1']) || empty($tour['duration_sector_2'])) {
        return null;
    }
    $t0 = $instant((string)$tour['date_start']);

    $bruts = [];
    foreach ($positions as $p) {
        $x = (float)($p['x'] ?? 0);
        $y = (float)($p['y'] ?? 0);
        if (($x == 0.0 && $y == 0.0) || empty($p['date'])) continue; // position absente
        $bruts[] = [$instant((string)$p['date']) - $t0, $x, $y];
    }
    usort($bruts, static fn($a, $b) => $a[0] <=> $b[0]);
    $n = count($bruts);
    if ($n < 100) {
        return null;
    }

    // Trou dans les données (plus de 150 m entre deux positions brutes) : tour inutilisable.
    // À vérifier avant le lissage, qui étalerait le saut sur plusieurs points.
    for ($i = 1; $i < $n; $i++) {
        if (hypot($bruts[$i][1] - $bruts[$i - 1][1], $bruts[$i][2] - $bruts[$i - 1][2]) > 1500) return null;
    }

    // Lissage (le tour est une boucle : les voisins du premier point sont les derniers)
    $lisses = [];
    for ($i = 0; $i < $n; $i++) {
        $sx = $sy = 0.0;
        for ($k = -2; $k <= 2; $k++) {
            $q = $bruts[($i + $k + $n) % $n];
            $sx += $q[1];
            $sy += $q[2];
        }
        $lisses[] = [$bruts[$i][0], $sx / 5, $sy / 5];
    }

    $cumul = [0.0];
    for ($i = 1; $i < $n; $i++) {
        $cumul[] = $cumul[$i - 1] + hypot($lisses[$i][1] - $lisses[$i - 1][1], $lisses[$i][2] - $lisses[$i - 1][2]);
    }

    // Rééchantillonnage à pas constant (abscisse curviligne), l'instant est interpolé
    $points = [];
    $instants = [];
    for ($d = 0.0, $j = 0; $d < $cumul[$n - 1]; $d += CIRCUIT_PAS) {
        while ($cumul[$j + 1] < $d) $j++;
        $f = ($d - $cumul[$j]) / max($cumul[$j + 1] - $cumul[$j], 1e-9);
        $a = $lisses[$j];
        $b = $lisses[$j + 1];
        $points[]   = [round($a[1] + ($b[1] - $a[1]) * $f, 1), round($a[2] + ($b[2] - $a[2]) * $f, 1)];
        $instants[] = $a[0] + ($b[0] - $a[0]) * $f;
    }

    // Limites de secteur : premiers points après la fin des secteurs 1 et 2
    $fin1 = (float)$tour['duration_sector_1'];
    $fin2 = $fin1 + (float)$tour['duration_sector_2'];
    $i2 = $i3 = null;
    foreach ($instants as $i => $t) {
        if ($i2 === null && $t >= $fin1) $i2 = $i;
        if ($i3 === null && $t >= $fin2) { $i3 = $i; break; }
    }
    if ($i2 === null || $i3 === null || $i2 < 1 || $i3 <= $i2) {
        return null;
    }

    return ['points' => $points, 'sectors' => [$i2, $i3]];
}

/**
 * Tracé d'un circuit pour un Grand Prix terminé (plans de img/circuits/, générés par
 * tools/tracer-circuits.php) : meilleur tour complet (3 secteurs chronométrés, pas une
 * sortie des stands) de la qualification, sinon d'une autre session. Jusqu'à 3 tours
 * essayés par session si les positions sont trouées. null si aucun tour exploitable.
 * Ajoute session_key, session_name, driver_number et lap_number (traçabilité).
 */
function f1_get_circuit_trace(int $meetingKey): ?array
{
    $ordre = ['Qualifying', 'Sprint Qualifying', 'Sprint Shootout', 'Race', 'Sprint', 'Practice 3', 'Practice 2', 'Practice 1'];
    $sessions = array_values(array_filter(
        openf1_get('sessions?meeting_key=' . $meetingKey, CACHE_TTL_FINISHED),
        static fn($s) => empty($s['is_cancelled']) && !empty($s['date_end'])
            && strtotime((string)$s['date_end']) < time() - 6 * 3600
    ));
    $rang = static function (array $s) use ($ordre): int {
        $i = array_search($s['session_name'] ?? '', $ordre, true);
        return $i === false ? count($ordre) : $i;
    };
    usort($sessions, static fn($a, $b) => $rang($a) <=> $rang($b));

    foreach ($sessions as $s) {
        $cle = (int)$s['session_key'];
        $tours = array_filter(openf1_get('laps?session_key=' . $cle, CACHE_TTL_FINISHED),
            static fn($l) => !empty($l['lap_duration']) && !empty($l['duration_sector_1'])
                && !empty($l['duration_sector_2']) && !empty($l['duration_sector_3'])
                && empty($l['is_pit_out_lap']) && !empty($l['date_start']));
        usort($tours, static fn($a, $b) => $a['lap_duration'] <=> $b['lap_duration']);

        foreach (array_slice($tours, 0, 3) as $tour) {
            $debut = new DateTime((string)$tour['date_start']);
            $debut->setTimezone(new DateTimeZone('UTC'));
            $fin = (clone $debut)->modify('+' . (int)ceil(((float)$tour['lap_duration'] + 0.5) * 1000) . ' milliseconds');
            $positions = openf1_get('location?session_key=' . $cle . '&driver_number=' . (int)$tour['driver_number']
                . '&date>=' . urlencode($debut->format('Y-m-d\TH:i:s.v'))
                . '&date<=' . urlencode($fin->format('Y-m-d\TH:i:s.v')), CACHE_TTL_FINISHED);
            $trace = circuit_trace_compute($positions, $tour);
            if ($trace !== null) {
                return $trace + ['session_key' => $cle, 'session_name' => (string)($s['session_name'] ?? ''),
                    'driver_number' => (int)$tour['driver_number'], 'lap_number' => (int)($tour['lap_number'] ?? 0)];
            }
        }
    }
    return null;
}

/**
 * Bilan d'une saison pour un pilote (fiche pilote). Renvoie null si le pilote n'a aucun
 * résultat cette saison. Sinon :
 *   driver   : number, acronym, name, team, team_colour (dernière apparition de la saison)
 *   standing : position et points au championnat (null si pas encore publié)
 *   stats    : races, wins, podiums, poles, dnfs, best (meilleur résultat en course)
 *   rounds[] : une ligne par Grand Prix couru (manche, nom, qualification, sprint, course,
 *              points du week-end), « absent » si le pilote n'y a pas participé
 * Deux appels OpenF1 filtrés par pilote (résultats, identité) pour toute la saison.
 */
function f1_get_driver_season(int $year, int $number): ?array
{
    $saison = f1_get_season_overview($year);
    $courus = array_values(array_filter($saison['meetings'], static fn($m) => $m['state'] === 'past' && $m['round'] !== null));
    if (!$courus) {
        return null;
    }

    // Plage des Grands Prix de la saison (les numéros ne se suivent pas : on refiltre ensuite)
    $cles = array_map(static fn($m) => (int)$m['meeting_key'], $saison['meetings']);
    $plage = sprintf('meeting_key>=%d&meeting_key<=%d', min($cles), max($cles));
    // Saison terminée : plus rien ne bouge ; sinon les résultats changent après chaque GP
    $ttl = $saison['rounds_done'] >= $saison['rounds_total'] ? CACHE_TTL_FINISHED : 3600;

    // Sessions de la saison : session_key → Grand Prix et nom de session
    $sessions = [];
    foreach (openf1_get("sessions?year={$year}") as $s) {
        $sessions[(int)$s['session_key']] = $s;
    }

    openf1_prefetch(array_fill_keys([
        sprintf('session_result?driver_number=%d&%s', $number, $plage),
        sprintf('drivers?driver_number=%d&%s', $number, $plage),
    ], $ttl));
    $resultats = array_values(array_filter(
        openf1_get(sprintf('session_result?driver_number=%d&%s', $number, $plage), $ttl),
        static fn($r) => isset($sessions[(int)($r['session_key'] ?? 0)])
    ));
    if (!$resultats) {
        return null;
    }

    // Identité : dernière apparition dans la saison
    $identite = array_values(array_filter(
        openf1_get(sprintf('drivers?driver_number=%d&%s', $number, $plage), $ttl),
        static fn($d) => isset($sessions[(int)($d['session_key'] ?? 0)])
    ));
    usort($identite, static fn($a, $b) => (int)$a['session_key'] <=> (int)$b['session_key']);
    $d = $identite ? $identite[count($identite) - 1] : [];

    // Résultats par Grand Prix et par session (Qualifying, Sprint, Race)
    $parGp = [];
    foreach ($resultats as $r) {
        $s = $sessions[(int)$r['session_key']];
        $nomSession = (string)($s['session_name'] ?? '');
        if (!in_array($nomSession, ['Qualifying', 'Sprint', 'Race'], true)) continue;
        $parGp[(int)$s['meeting_key']][$nomSession] = [
            'position' => isset($r['position']) && is_numeric($r['position']) ? (int)$r['position'] : null,
            'status'   => !empty($r['dsq']) ? 'dsq' : (!empty($r['dns']) ? 'dns' : (!empty($r['dnf']) ? 'dnf' : (isset($r['position']) ? 'classified' : 'unclassified'))),
            'points'   => isset($r['points']) ? (float)$r['points'] : 0.0,
        ];
    }

    $stats = ['races' => 0, 'wins' => 0, 'podiums' => 0, 'poles' => 0, 'dnfs' => 0, 'best' => null];
    $rounds = [];
    foreach ($courus as $m) {
        $gp = $parGp[(int)$m['meeting_key']] ?? [];
        $course = $gp['Race'] ?? null;
        if ($course) {
            $stats['races']++;
            $p = $course['position'];
            if ($p === 1) $stats['wins']++;
            if ($p !== null && $p <= 3) $stats['podiums']++;
            if ($course['status'] === 'dnf') $stats['dnfs']++;
            if ($p !== null && ($stats['best'] === null || $p < $stats['best'])) $stats['best'] = $p;
        }
        if (($gp['Qualifying']['position'] ?? null) === 1) $stats['poles']++;

        $rounds[] = [
            'round'        => (int)$m['round'],
            'meeting_key'  => (int)$m['meeting_key'],
            'meeting_name' => (string)$m['meeting_name'],
            'country_code' => $m['country_code'] ?? null,
            'absent'       => !$gp,
            'qualifying'   => $gp['Qualifying'] ?? null,
            'sprint'       => $gp['Sprint'] ?? null,
            'race'         => $course,
            'points'       => round(($course['points'] ?? 0) + ($gp['Sprint']['points'] ?? 0), 1),
        ];
    }

    // Place au championnat (même cache que la page Championnat)
    $standing = null;
    foreach (f1_get_championship($year)['drivers'] as $c) {
        if ($c['key'] === $number) {
            $standing = ['position' => $c['position'], 'points' => $c['points']];
            break;
        }
    }

    return [
        'year'     => $year,
        'driver'   => [
            'number'      => $number,
            'acronym'     => (string)($d['name_acronym'] ?? $number),
            'name'        => trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: ('Pilote ' . $number),
            'last_name'   => (string)($d['last_name'] ?? ''),
            'team'        => (string)($d['team_name'] ?? ''),
            'team_colour' => team_colour_hex($d['team_colour'] ?? null),
        ],
        'standing' => $standing,
        'stats'    => $stats,
        'rounds'   => $rounds,
        'has_sprints' => (bool)array_filter($rounds, static fn($r) => $r['sprint'] !== null),
    ];
}
