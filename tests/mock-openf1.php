<?php
declare(strict_types=1);

/*
| Fausse API OpenF1 pour les tests (routeur du serveur intégré de PHP) :
|   php -S 127.0.0.1:8081 tests/mock-openf1.php
|
| Données fictives, datées par rapport à maintenant : saison en cours terminée
| sauf la dernière manche (dans 1 jour) et saison précédente complète.
| Sessions terminées : résultats et pilotes fictifs (session_result, drivers ;
| course : 3 pilotes à un tour, 1 abandon ; à partir du 6e GP, le pilote 2 gagne et
| prend la tête au dernier GP couru) et championnats cumulés (championship_drivers / _teams).
| Saison en cours : le Japanese Grand Prix est annulé (comme OpenF1 : is_cancelled
| sur le meeting et sur chacune de ses sessions).
|
| Filtres comme OpenF1 (égalité, bornes >= / <=) ; aucune ligne → 404 « No results found ».
|
| Pilotage (dossier $MOCK_CTRL, /tmp/f1-mock par défaut) :
|   delay_ms : latence ajoutée à chaque réponse (ms)
|   down     : si le fichier existe, toutes les réponses sont des erreurs 503
|   news_down: si le fichier existe, le flux d'actualités répond 503
|
| Actualités (/rss/search?q=, comme Google Actualités) : 10 articles fictifs reprenant la
| recherche, dont un titre piégé (<script>) et un lien javascript: (à écarter), datés
| d'aujourd'hui à il y a 10 jours, dans le désordre.
*/

// Uniquement avec le serveur intégré de PHP : jamais servi par le site (nginx ou Apache)
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$ctrl = getenv('MOCK_CTRL') ?: sys_get_temp_dir() . '/f1-mock';
$delay = (int)@file_get_contents($ctrl . '/delay_ms');
if ($delay > 0) {
    usleep($delay * 1000);
}
header('Content-Type: application/json');
if (is_file($ctrl . '/down')) {
    http_response_code(503);
    echo '{"detail":"indisponible"}';
    return true;
}

$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);

if ($path === '/rss/search') {
    if (is_file($ctrl . '/news_down')) {
        http_response_code(503);
        return true;
    }
    header('Content-Type: application/rss+xml; charset=utf-8');
    $recherche = htmlspecialchars((string)($q['q'] ?? ''), ENT_XML1);
    $items = '';
    foreach ([3, 0, 7, 1, 10, 5, 2, 9, 4, 6] as $i => $jours) {
        $titre = $i === 1 ? '&lt;script&gt;alert(1)&lt;/script&gt; Titre piégé' : "Article $i sur $recherche";
        $lien  = $i === 2 ? 'javascript:alert(1)' : "https://media.exemple/article-$i";
        $items .= '<item><title>' . $titre . ' - Média ' . $i . '</title><link>' . $lien . '</link>'
            . '<pubDate>' . gmdate(DATE_RSS, time() - $jours * 86400 - 3600) . '</pubDate>'
            . '<source url="https://media.exemple">Média ' . $i . '</source></item>';
    }
    echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>' . $recherche . '</title>' . $items . '</channel></rss>';
    return true;
}

// [nom, pays, code, lieu, circuit, décalage GMT]
$calendrier = [
    ['Pre-Season Testing', 'Bahrain', 'BRN', 'Sakhir', 'Sakhir', '03:00:00'],
    ['Australian Grand Prix', 'Australia', 'AUS', 'Melbourne', 'Melbourne', '11:00:00'],
    ['Japanese Grand Prix', 'Japan', 'JPN', 'Suzuka', 'Suzuka', '09:00:00'],
    ['Miami Grand Prix', 'United States', 'USA', 'Miami', 'Miami', '-04:00:00'],
    ['Monaco Grand Prix', 'Monaco', 'MON', 'Monaco', 'Monte Carlo', '02:00:00'],
    ['British Grand Prix', 'United Kingdom', 'GBR', 'Silverstone', 'Silverstone', '01:00:00'],
    ['Italian Grand Prix', 'Italy', 'ITA', 'Monza', 'Monza', '02:00:00'],
    ['São Paulo Grand Prix', 'Brazil', 'BRA', 'São Paulo', 'Interlagos', '-03:00:00'],
    ['Las Vegas Grand Prix', 'United States', 'USA', 'Las Vegas', 'Las Vegas', '-08:00:00'],
    ['Abu Dhabi Grand Prix', 'United Arab Emirates', 'UAE', 'Yas Marina', 'Yas Marina Circuit', '04:00:00'],
];

$anneeCourante = (int)gmdate('Y');
$meetings = [];
$sessions = [];
foreach ([$anneeCourante - 1, $anneeCourante] as $annee) {
    $decalageAnnee = ($anneeCourante - $annee) * 365 * 86400;
    $n = count($calendrier);
    foreach ($calendrier as $i => [$nom, $pays, $code, $lieu, $circuit, $gmt]) {
        $mk = $annee * 100 + $i;
        $annule = $annee === $anneeCourante && $i === 2;
        // Dernière manche dans 1 jour, les autres toutes les 2 semaines avant
        $debut = (intdiv(time(), 3600) * 3600) + 86400 - ($n - 1 - $i) * 14 * 86400 - $decalageAnnee;
        $meetings[] = [
            'meeting_key' => $mk, 'year' => $annee, 'meeting_name' => $nom, 'country_name' => $pays,
            'country_code' => $code, 'location' => $lieu, 'circuit_short_name' => $circuit,
            'date_start' => gmdate('Y-m-d\TH:i:s+00:00', $debut), 'gmt_offset' => $gmt,
            'is_cancelled' => $annule,
        ];
        $programme = $i === 0
            ? [['Day 1', 'Practice', 0, 0, 480], ['Day 2', 'Practice', 1, 0, 480], ['Day 3', 'Practice', 2, 0, 480]]
            : [['Practice 1', 'Practice', 0, 0, 60], ['Practice 2', 'Practice', 0, 240, 60], ['Practice 3', 'Practice', 1, 0, 60],
               ['Qualifying', 'Qualifying', 1, 240, 60], ['Race', 'Race', 2, 240, 120]];
        foreach ($programme as $k => [$sn, $type, $jour, $minutes, $duree]) {
            $s = $debut + $jour * 86400 + $minutes * 60;
            $sessions[] = [
                'session_key' => $mk * 10 + $k, 'meeting_key' => $mk, 'year' => $annee,
                'session_name' => $sn, 'session_type' => $type,
                'date_start' => gmdate('Y-m-d\TH:i:s+00:00', $s), 'date_end' => gmdate('Y-m-d\TH:i:s+00:00', $s + $duree * 60),
                'gmt_offset' => $gmt, 'circuit_short_name' => $circuit, 'country_code' => $code,
                'is_cancelled' => $annule,
            ];
        }
    }
}


// Pilotes et résultats fictifs (aucun nom réel) pour les sessions terminées
$pilotesFictifs = [];
foreach (range(1, 20) as $i) {
    $pilotesFictifs[] = ['driver_number' => $i + 10, 'first_name' => 'Pilote', 'last_name' => 'Numéro ' . $i,
        'name_acronym' => sprintf('P%02d', $i), 'team_name' => 'Écurie ' . intdiv($i + 1, 2),
        'team_colour' => ['E8590C', '1C7ED6', '0CA678', 'AE3EC9', 'C99A2E', '5C5F66', 'E03131', '22B8CF', '74B816', '4263EB'][intdiv($i - 1, 2)]];
}
$resultats = [];
foreach ($sessions as $s) {
    if (strtotime($s['date_end']) > time() || $s['is_cancelled']) continue;
    // Courses à partir du 6e GP : le pilote 2 gagne, le pilote 1 finit 3e. Le pilote 2
    // prend la tête du championnat au dernier GP couru (index 8) : ▲1 / ▼1.
    $ordre = $pilotesFictifs;
    if ($s['session_type'] === 'Race' && ($s['meeting_key'] % 100) >= 6) {
        [$ordre[0], $ordre[1], $ordre[2]] = [$pilotesFictifs[1], $pilotesFictifs[2], $pilotesFictifs[0]];
    }
    foreach ($ordre as $k => $p) {
        $r = ['meeting_key' => $s['meeting_key'], 'session_key' => $s['session_key'], 'driver_number' => $p['driver_number'],
              'position' => $k + 1, 'dnf' => false, 'dns' => false, 'dsq' => false];
        if ($s['session_type'] === 'Race') {
            $r += ['number_of_laps' => $k >= 16 ? 56 : 57, 'points' => (float)([25, 18, 15, 12, 10, 8, 6, 4, 2, 1][$k] ?? 0),
                   'duration' => $k === 0 ? 5400.123 : 5400.123 + $k * 2.5, 'gap_to_leader' => $k === 0 ? 0 : ($k >= 16 ? '+1 LAP' : round($k * 2.5, 3))];
            if ($k === 19) { $r = array_merge($r, ['position' => null, 'dnf' => true, 'number_of_laps' => 12, 'duration' => null, 'gap_to_leader' => null, 'points' => 0.0]); }
        } elseif ($s['session_type'] === 'Qualifying' && $k === 19) {
            // Ni position, ni cause : la page doit écrire « Non classé »
            $r = array_merge($r, ['position' => null, 'number_of_laps' => 2, 'duration' => null, 'gap_to_leader' => null]);
        } elseif ($s['session_type'] === 'Qualifying') {
            $r += ['number_of_laps' => 12, 'duration' => [80 + $k * 0.1, $k < 15 ? 79.5 + $k * 0.1 : null, $k < 10 ? 79 + $k * 0.1 : null],
                   'gap_to_leader' => [$k * 0.1, $k < 15 ? $k * 0.1 : null, $k < 10 ? $k * 0.1 : null]];
        } else {
            $r += ['number_of_laps' => 25, 'duration' => 81 + $k * 0.2, 'gap_to_leader' => $k === 0 ? 0 : round($k * 0.2, 3)];
        }
        $resultats[] = $r;
    }
}
// Championnats : points cumulés des courses terminées de la saison, jusqu'au GP demandé
$championnat = static function (int $mk, string $type) use ($resultats, $sessions, $pilotesFictifs): array {
    $annee = intdiv($mk, 100);
    $courses = [];
    foreach ($sessions as $s) {
        if ($s['session_type'] === 'Race' && $s['year'] === $annee && $s['meeting_key'] <= $mk) $courses[$s['session_key']] = $s['meeting_key'];
    }
    $avant = $apres = [];
    foreach ($pilotesFictifs as $p) { $avant[$p['driver_number']] = $apres[$p['driver_number']] = 0.0; }
    $courueIci = false;
    foreach ($resultats as $r) {
        if (!isset($courses[$r['session_key']])) continue;
        $apres[$r['driver_number']] += $r['points'];
        if ($courses[$r['session_key']] < $mk) $avant[$r['driver_number']] += $r['points'];
        else $courueIci = true;
    }
    if (!$courueIci) return [];
    $equipe = array_column($pilotesFictifs, 'team_name', 'driver_number');
    if ($type === 'teams') {
        $somme = static function (array $pts) use ($equipe): array { $t = []; foreach ($pts as $n => $v) { $t[$equipe[$n]] = ($t[$equipe[$n]] ?? 0) + $v; } return $t; };
        [$avant, $apres] = [$somme($avant), $somme($apres)];
    }
    $rang = static function (array $pts): array { arsort($pts); return array_flip(array_map('strval', array_keys($pts))); };
    [$rAvant, $rApres] = [$rang($avant), $rang($apres)];
    $cle = $type === 'teams' ? 'team_name' : 'driver_number';
    $out = [];
    foreach ($apres as $k => $v) {
        $out[] = ['meeting_key' => $mk, 'session_key' => $mk * 10 + 4, $cle => $type === 'teams' ? (string)$k : (int)$k,
                  'position_start' => $rAvant[(string)$k] + 1, 'position_current' => $rApres[(string)$k] + 1,
                  'points_start' => $avant[$k], 'points_current' => $v];
    }
    return $out;
};

// Faits marquants des courses terminées : 3 tours par pilote, arrêts et dépassements.
// Attendus : meilleur tour P03 (79.5 s, tour 2), vitesse P05 (335 km/h), arrêt le plus
// rapide P07 (2.1 s, tour 2 ; 1.2 s de P08 ignoré), 12 dépassements dont 5 par P04.
$courseTerminee = static function (int $sk) use ($sessions): bool {
    foreach ($sessions as $s) {
        if ($s['session_key'] === $sk) return $s['session_type'] === 'Race' && !$s['is_cancelled'] && strtotime($s['date_end']) < time();
    }
    return false;
};
$faitsCourse = static function (string $type, int $sk) use ($pilotesFictifs): array {
    $out = [];
    foreach ($pilotesFictifs as $k => $p) {
        $n = $p['driver_number'];
        if ($type === 'laps') {
            foreach ([1, 2, 3] as $tour) {
                $out[] = ['session_key' => $sk, 'driver_number' => $n, 'lap_number' => $tour,
                          'lap_duration' => $k === 2 && $tour === 2 ? 79.5 : 81 + $k * 0.1 + $tour * 0.01,
                          'st_speed' => $k === 4 && $tour === 3 ? 335 : 310 + $k];
            }
        } elseif ($type === 'pit' && $k < 10) {
            $out[] = ['session_key' => $sk, 'driver_number' => $n, 'lap_number' => 2,
                      'stop_duration' => [6 => 2.1, 7 => 1.2][$k] ?? 3.0, 'pit_duration' => 22.0, 'lane_duration' => 22.0];
        }
    }
    if ($type === 'overtakes') {
        foreach ([14, 14, 14, 14, 14, 11, 12, 13, 15, 16, 17, 18] as $i => $n) {
            $out[] = ['session_key' => $sk, 'overtaking_driver_number' => $n, 'overtaken_driver_number' => 20, 'position' => $i + 1];
        }
    }
    return $out;
};

// Relais d'une course terminée : P01 a un même train découpé en deux relais, P05 une gomme
// inconnue, P06 aucun relais ; P20 abandonne au tour 12.
$relais = static function (int $sk) use ($pilotesFictifs): array {
    $out = [];
    foreach ($pilotesFictifs as $k => $p) {
        $plan = match (true) {
            $k === 0  => [[1, 10, 'SOFT', 2], [11, 20, 'SOFT', 12], [21, 57, 'HARD', 0]],
            $k === 4  => [[1, 30, 'UNKNOWN', 0], [31, 57, 'HARD', 0]],
            $k === 5  => [],
            $k === 19 => [[1, 12, 'MEDIUM', 0]],
            default   => [[1, 18 + $k, 'MEDIUM', 0], [19 + $k, $k >= 16 ? 56 : 57, 'HARD', 0]],
        };
        foreach ($plan as $i => [$a, $b, $gomme, $age]) {
            $out[] = ['session_key' => $sk, 'stint_number' => $i + 1, 'driver_number' => $p['driver_number'], 'lap_start' => $a,
                      'lap_end' => $b, 'compound' => $gomme, 'tyre_age_at_start' => $age];
        }
    }
    return $out;
};
// Grille : P01, P02, P03… sous la séance de qualifications, comme OpenF1
$grilles = [];
foreach ($sessions as $s) {
    if ($s['session_type'] !== 'Qualifying' || $s['is_cancelled'] || strtotime($s['date_end']) > time()) continue;
    foreach ($pilotesFictifs as $k => $p) {
        $grilles[] = ['meeting_key' => $s['meeting_key'], 'session_key' => $s['session_key'], 'driver_number' => $p['driver_number'], 'position' => $k + 1];
    }
}

$pilotesDuMeeting = static fn($mk) => array_map(static fn($p) => $p + ['meeting_key' => (int)$mk, 'session_key' => (int)$mk * 10], $pilotesFictifs);

// Pilotes de toute la saison (une entrée par course terminée), pour drivers?driver_number=
$pilotesSaison = [];
foreach ($sessions as $s) {
    if ($s['session_type'] !== 'Race') continue;
    foreach ($pilotesFictifs as $p) {
        $pilotesSaison[] = $p + ['meeting_key' => $s['meeting_key'], 'session_key' => $s['session_key']];
    }
}

// Classements de toute une plage de Grands Prix (meeting_key>= / <=, comme OpenF1) :
// on les produit tous, le filtre générique ci-dessous garde la plage demandée
$championnats = static function (string $type) use ($q, $meetings, $championnat): array {
    if (isset($q['meeting_key'])) return $championnat((int)$q['meeting_key'], $type);
    $tout = [];
    foreach ($meetings as $m) {
        array_push($tout, ...$championnat((int)$m['meeting_key'], $type));
    }
    return $tout;
};

$reponse = match ($path) {
    '/v1/meetings' => $meetings,
    '/v1/sessions' => $sessions,
    '/v1/session_result' => $resultats,
    '/v1/championship_drivers' => $championnats('drivers'),
    '/v1/championship_teams'   => $championnats('teams'),
    '/v1/laps', '/v1/pit', '/v1/overtakes' => isset($q['session_key']) && $courseTerminee((int)$q['session_key'])
        ? $faitsCourse(substr($path, 4), (int)$q['session_key']) : [],
    '/v1/stints' => isset($q['session_key']) && $courseTerminee((int)$q['session_key']) ? $relais((int)$q['session_key']) : [],
    '/v1/starting_grid' => $grilles,
    '/v1/drivers'  => isset($q['meeting_key']) && !isset($q['driver_number']) ? $pilotesDuMeeting($q['meeting_key']) : $pilotesSaison,
    '/v1/weather'  => [['date' => gmdate('Y-m-d\TH:i:s+00:00', time() - 60), 'track_temp' => 31.4, 'air_temp' => 26.1, 'humidity' => 58, 'wind_speed' => 3.1]],
    default        => [],
};

// Filtres comme OpenF1 : égalité sur tout champ présent (year, meeting_key, driver_number…)
// et bornes « champ>=valeur » / « champ<=valeur » (parse_str donne « champ> » / « champ< »)
$reponse = array_values(array_filter($reponse, static function ($r) use ($q) {
    foreach ($q as $cle => $valeur) {
        $valeur = (string)$valeur;
        if (str_ends_with($cle, '>')) {
            $champ = substr($cle, 0, -1);
            if (isset($r[$champ]) && $r[$champ] < ltrim($valeur, '=')) return false;
        } elseif (str_ends_with($cle, '<')) {
            $champ = substr($cle, 0, -1);
            if (isset($r[$champ]) && $r[$champ] > ltrim($valeur, '=')) return false;
        } elseif (array_key_exists($cle, $r) && (string)$r[$cle] !== $valeur) {
            return false;
        }
    }
    return true;
}));

// Comme OpenF1 : aucune ligne → 404 {"detail":"No results found."}
if ($reponse === []) {
    http_response_code(404);
    echo '{"detail":"No results found."}';
    return true;
}
echo json_encode($reponse);
return true;
