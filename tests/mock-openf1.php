<?php
declare(strict_types=1);

/*
| Fausse API OpenF1 pour les tests (routeur du serveur intégré de PHP) :
|   php -S 127.0.0.1:8081 tests/mock-openf1.php
|
| Données fictives, datées par rapport à maintenant : saison en cours terminée
| sauf la dernière manche (dans 1 jour) et saison précédente complète.
| Saison en cours : le Japanese Grand Prix est annulé (comme OpenF1 : is_cancelled
| sur le meeting et sur chacune de ses sessions).
|
| Pilotage (dossier $MOCK_CTRL, /tmp/f1-mock par défaut) :
|   delay_ms : latence ajoutée à chaque réponse (ms)
|   down     : si le fichier existe, toutes les réponses sont des erreurs 503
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

$filtrer = static fn(array $liste): array => array_values(array_filter($liste, static function ($r) use ($q) {
    foreach (['year', 'meeting_key', 'session_key'] as $k) {
        if (isset($q[$k]) && (string)$r[$k] !== (string)$q[$k]) return false;
    }
    return true;
}));

echo json_encode(match ($path) {
    '/v1/meetings' => $filtrer($meetings),
    '/v1/sessions' => $filtrer($sessions),
    '/v1/weather'  => [['date' => gmdate('Y-m-d\TH:i:s+00:00', time() - 60), 'track_temp' => 31.4, 'air_temp' => 26.1, 'humidity' => 58, 'wind_speed' => 3.1]],
    default        => [],
});
return true;
