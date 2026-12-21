<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Plans de circuit générés depuis OpenF1 (ligne de commande uniquement)
|--------------------------------------------------------------------------
|   php tools/tracer-circuits.php            # tous les circuits courus depuis 2023
|   php tools/tracer-circuits.php madring    # un ou plusieurs circuits (slug)
|
| Pour chaque circuit, le Grand Prix le plus récent déjà couru (les essais de
| pré-saison seulement à défaut) : meilleur tour de qualification, positions GPS
| (f1_get_circuit_trace()), puis plan SVG (circuit_svg()) dans img/circuits/<slug>.svg.
| Les fichiers sont commités : le site ne génère rien à l'affichage.
| ROTATIONS oriente un plan comme on a l'habitude de le voir (degrés, sens horaire).
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../lib/openf1.php';

// Angles calculés une fois pour superposer chaque tracé aux plans d'origine (orientation
// habituelle) ; Madring : angle qui remplit le mieux le cadre 16:9 (pas de plan d'origine).
const ROTATIONS = [
    'austin' => 4, 'baku' => 54, 'catalunya' => 56, 'hungaroring' => 54, 'imola' => 358,
    'interlagos' => 92, 'jeddah' => 248, 'las-vegas' => 272, 'lusail' => 300, 'madring' => 108,
    'melbourne' => 314, 'mexico-city' => 350, 'miami' => 2, 'monte-carlo' => 46, 'montreal' => 294,
    'monza' => 264, 'sakhir' => 272, 'shanghai' => 124, 'silverstone' => 88, 'singapore' => 354,
    'spa-francorchamps' => 264, 'spielberg' => 332, 'suzuka' => 4, 'yas-marina-circuit' => 100,
    'zandvoort' => 182,
];

$demandes = array_slice($argv, 1);
$circuits = []; // slug => meeting

foreach (f1_get_years() as $annee) {
    if ($annee < 2023) continue; // positions OpenF1 disponibles depuis 2023
    foreach (f1_get_meetings($annee) as $m) {
        $fini = $m['weekend_end'] && strtotime($m['weekend_end']) < time() - 86400;
        if ($m['is_cancelled'] || !$fini) continue;
        $slug = (string)$m['circuit_slug'];
        $essais = stripos((string)$m['meeting_name'], 'testing') !== false;
        $deja = $circuits[$slug] ?? null;
        // Le Grand Prix le plus récent l'emporte ; des essais seulement s'il n'y a rien d'autre
        $plusRecent = $deja === null || $annee > $deja['annee'] || ($annee === $deja['annee']
            && strtotime((string)$m['weekend_start']) > strtotime((string)$deja['weekend_start']));
        if ($deja === null || ($deja['essais'] && !$essais) || ($essais === $deja['essais'] && $plusRecent)) {
            $circuits[$slug] = $m + ['essais' => $essais, 'annee' => $annee];
        }
    }
}
ksort($circuits);

$ecrits = 0;
foreach ($circuits as $slug => $m) {
    if ($demandes && !in_array($slug, $demandes, true)) continue;
    $trace = f1_get_circuit_trace((int)$m['meeting_key']);
    if ($trace === null) {
        fwrite(STDERR, sprintf("%-22s aucun tour exploitable (%s %d)\n", $slug, $m['meeting_name'], $m['annee']));
        continue;
    }
    $fichier = __DIR__ . "/../img/circuits/{$slug}.svg";
    file_put_contents($fichier, circuit_svg($trace, (float)(ROTATIONS[$slug] ?? 0)));
    printf("%-22s %s %d, %s, voiture %d, tour %d : %d points, %.1f Ko\n", $slug, $m['meeting_name'], $m['annee'],
        $trace['session_name'], $trace['driver_number'], $trace['lap_number'], count($trace['points']), filesize($fichier) / 1024);
    $ecrits++;
}
echo "$ecrits plan(s) écrit(s).\n";
