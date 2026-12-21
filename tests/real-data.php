<?php
declare(strict_types=1);

/*
| Vérification avec les VRAIES données OpenF1 (réseau requis, lancement à la demande) :
|   php tests/real-data.php
| Contrôle que les données réelles s'affichent correctement : saisons, calendrier,
| drapeaux et plans de circuit, programmes des week-ends. Le live timing n'est pas testé.
| Cache dans un dossier temporaire (aucune écriture dans le projet).
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dossierCache = sys_get_temp_dir() . '/f1-tests-reel-' . getmypid();
putenv('F1_CACHE_DIR=' . $dossierCache . '/openf1');
putenv('F1_OPENF1_BASE_URL'); // toujours l'API réelle
require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/news.php';
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dossierCache)));

$total = 0;
$echecs = 0;
function verifier(string $id, string $libelle, mixed $attendu, mixed $obtenu): void
{
    global $total, $echecs;
    $total++;
    $ok = $attendu === $obtenu;
    if (!$ok) $echecs++;
    printf("%s %-4s %s%s\n", $ok ? 'OK  ' : 'ÉCHEC', $id, $libelle,
        $ok ? '' : "\n       attendu : " . var_export($attendu, true) . "\n       obtenu  : " . var_export($obtenu, true));
}

$annee = (int)date('Y');
$t0 = microtime(true);

$annees = f1_get_years();
verifier('R1', "Saisons : de 2023 à $annee au moins", [true, true], [in_array(2023, $annees, true), in_array($annee, $annees, true)]);

$saison = f1_get_season_overview($annee);
$etats  = array_count_values(array_column($saison['meetings'], 'state'));
verifier('R2', "Saison $annee : au moins 20 manches, toutes datées, au plus un « prochain »", [true, true, true],
    [$saison['rounds_total'] >= 20,
     count(array_filter($saison['meetings'], static fn($m) => $m['weekend_start'] && $m['weekend_end'])) === count($saison['meetings']),
     ($etats['next'] ?? 0) + ($etats['live'] ?? 0) <= 1]);

$sansDrapeau = $sansPlan = [];
foreach ([$annee - 1, $annee] as $a) {
    foreach (f1_get_meetings($a) as $m) {
        if (!country_flag_path($m['country_code'] ?? null)) $sansDrapeau[] = "{$m['country_code']} ({$m['country_name']})";
        if (!circuit_image_path((string)$m['circuit_slug'])) $sansPlan[$m['meeting_key']] = "{$m['circuit']} (php tools/tracer-circuits.php {$m['circuit_slug']})";
    }
}
verifier('R3', 'Chaque pays des deux dernières saisons a son drapeau', [], array_values(array_unique($sansDrapeau)));

// Plan manquant (circuit nouveau, pas encore couru) : la page du GP doit afficher le
// remplacement prévu. Une fois couru, php tools/tracer-circuits.php <slug> le génère.
$remplacementOk = true;
if ($sansPlan) {
    // Le site, servi par le serveur intégré de PHP sur l'API réelle (même cache temporaire)
    $port = 18290;
    $serveur = proc_open(['php', '-S', "127.0.0.1:$port"], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
        $tubes, __DIR__ . '/..', getenv() + ['F1_CACHE_DIR' => $dossierCache . '/openf1']);
    usleep(800000);
    foreach (array_keys($sansPlan) as $mk) {
        $html = (string)@file_get_contents("http://127.0.0.1:$port/grandprix.php?meeting_key=" . (int)$mk);
        if (!str_contains($html, 'Plan du circuit non disponible')) $remplacementOk = false;
    }
    proc_terminate($serveur);
}
verifier('R4', 'Circuit sans plan : la page affiche « Plan du circuit non disponible »', true, $remplacementOk);
if ($sansPlan) {
    echo "       (info) plans à fournir : " . implode(', ', array_unique($sansPlan)) . "\n";
}

$mauvaisOrdre = $sansSession = [];
$annulees = 0;
foreach ($saison['meetings'] as $m) {
    $detail = f1_get_meeting((int)$m['meeting_key']);
    $debuts = array_column($detail['sessions'] ?? [], 'date_start');
    $tri = $debuts; sort($tri);
    if ($tri !== $debuts) $mauvaisOrdre[] = $m['meeting_name'];
    if ($m['state'] === 'past' && !$debuts) $sansSession[] = $m['meeting_name'];
}
foreach (openf1_get("sessions?year={$annee}") as $s) {
    if (!empty($s['is_cancelled'])) $annulees++;
}
verifier('R5', 'Programmes : sessions triées, aucun GP passé sans session', [[], []], [$mauvaisOrdre, $sansSession]);

// GP annulés (is_cancelled d'OpenF1) : état « cancelled », sans numéro, jamais « prochain »,
// et toutes leurs sessions marquées annulées
$annulesMalTraites = [];
$sessionsAnnuleesVues = 0;
foreach ($saison['meetings'] as $i => $m) {
    if (!$m['is_cancelled']) continue;
    if ($m['state'] !== 'cancelled' || $m['round'] !== null || $saison['next_index'] === $i) $annulesMalTraites[] = $m['meeting_name'];
    $sessionsAnnuleesVues += count(array_filter(f1_get_meeting((int)$m['meeting_key'])['sessions'], static fn($s) => $s['is_cancelled']));
}
verifier('R6', 'GP annulés : état « Annulé », non numérotés, sessions marquées', [[], $annulees],
    [$annulesMalTraites, $sessionsAnnuleesVues]);
printf("       (info) %d session(s) annulée(s) en %d\n", $annulees, $annee);

// Résultats : chaque GP passé et non annulé de la saison a sa course, gagnée avec 25 points
$sansResultat = [];
foreach ($saison['meetings'] as $m) {
    if ($m['state'] !== 'past' || $m['is_cancelled'] || $m['round'] === null) continue;
    $res = f1_get_meeting_results((int)$m['meeting_key']);
    $course = array_values(array_filter($res, static fn($r) => $r['kind'] === 'race' && $r['session_name'] === 'Race'));
    if (!$course || $course[0]['rows'][0]['position'] !== 1 || $course[0]['rows'][0]['points'] !== 25.0 || !$course[0]['winner']) {
        $sansResultat[] = $m['meeting_name'];
    }
}
verifier('R7', "Résultats : chaque GP couru en $annee a sa course (vainqueur, 25 points)", [], $sansResultat);

// Saison ancienne avec sprint (São Paulo 2023) : 5 sessions, Q1/Q2/Q3, pilotes à un tour
$sp2023 = array_values(array_filter(f1_get_meetings(2023), static fn($m) => str_contains((string)$m['meeting_name'], 'São Paulo')));
$res = $sp2023 ? f1_get_meeting_results((int)$sp2023[0]['meeting_key']) : [];
$kinds = array_column($res, 'kind');
$tours = $res ? array_filter(array_column(end($res)['rows'], 'gap_to_leader'), static fn($g) => is_string($g)) : [];
verifier('R8', 'São Paulo 2023 : 5 sessions (essais, 2 qualifs, sprint, course), pilotes à un tour',
    [5, ['practice', 'qualifying', 'qualifying', 'race', 'race'], true],
    [count($res), $kinds, count($tours) > 0]);

// Championnat : classement cohérent (points décroissants, écart 0 pour le leader),
// aucun pilote sans nom, et week-end avec sprint cumulé (São Paulo 2023 : VER +33)
$ch = f1_get_championship($annee);
$points = array_column($ch['drivers'], 'points');
$tri = $points; rsort($tri);
$sansNom = array_values(array_filter(array_column($ch['drivers'], 'name'), static fn($n) => str_starts_with($n, 'Pilote ')));
verifier('R9', "Championnat $annee : points décroissants, leader à 0, tous les pilotes nommés, constructeurs présents",
    [true, 0.0, [], true], [$tri === $points, $ch['drivers'][0]['gap_to_leader'] ?? null, $sansNom, count($ch['teams']) >= 10]);
$ch23 = $sp2023 ? f1_get_championship(2023, (int)$sp2023[0]['meeting_key']) : ['drivers' => []];
$ver = array_values(array_filter($ch23['drivers'], static fn($d) => $d['acronym'] === 'VER'))[0] ?? null;
verifier('R10', 'Championnat 2023 après São Paulo : Verstappen 1er, +33 points (sprint + course)',
    [1, 33.0], [$ver['position'] ?? null, $ver['points_gained'] ?? null]);

// Agenda : la saison réelle exportée en iCalendar valide (une entrée par session,
// annulations marquées, lignes ≤ 75 octets)
[$nomIcs, $evenements] = f1_get_agenda($annee, null);
$icsReel = ics_build_calendar((string)$nomIcs, $evenements);
$nbSessions = count(array_filter(openf1_get("sessions?year={$annee}"), static fn($s) => !empty($s['date_start']) && !empty($s['date_end'])));
verifier('R11', "Agenda $annee : une entrée par session, annulations marquées, lignes ≤ 75 octets",
    [$nbSessions, $annulees, true],
    [substr_count($icsReel, "BEGIN:VEVENT\r\n"), substr_count($icsReel, "STATUS:CANCELLED\r\n"),
     max(array_map('strlen', explode("\r\n", $icsReel))) <= 75]);

// Faits marquants : course d'Abu Dhabi 2026 (temps à l'arrêt disponible) et São Paulo 2023
// (temps dans la voie des stands, 1er tour ignoré) — valeurs dans des bornes réalistes
$borne = static fn(?array $f): bool => $f !== null
    && $f['fastest_lap']['time'] > 60 && $f['fastest_lap']['time'] < 130
    && $f['top_speed']['speed'] > 250 && $f['top_speed']['speed'] < 380
    && $f['overtakes']['count'] > 0 && !str_starts_with($f['fastest_lap']['name'], 'Pilote ');
$courseDerniere = null;
foreach (array_reverse($saison['meetings']) as $m) {
    if ($m['state'] !== 'past' || $m['round'] === null) continue;
    foreach (f1_get_meeting((int)$m['meeting_key'])['sessions'] as $s) {
        if ($s['session_name'] === 'Race') { $courseDerniere = (int)$s['session_key']; break 2; }
    }
}
$f26 = $courseDerniere ? f1_get_race_highlights($courseDerniere) : null;
$sessions23 = $sp2023 ? f1_get_meeting((int)$sp2023[0]['meeting_key'])['sessions'] : [];
$course23 = array_values(array_filter($sessions23, static fn($s) => $s['session_name'] === 'Race'))[0]['session_key'] ?? null;
$f23 = $course23 ? f1_get_race_highlights((int)$course23) : null;
verifier('R12', "Faits marquants : dernière course $annee (arrêt à l'arrêt 1,5–6 s) et São Paulo 2023 (voie des stands, après le 1er tour)",
    [true, 'stop', true, true, 'lane', true],
    [$borne($f26), $f26['fastest_stop']['kind'] ?? null, ($f26['fastest_stop']['duration'] ?? 0) >= 1.5 && ($f26['fastest_stop']['duration'] ?? 9) <= 6,
     $borne($f23), $f23['fastest_stop']['kind'] ?? null, ($f23['fastest_stop']['lap'] ?? 0) > 1]);

// Fiche pilote : Verstappen 2023 (19 victoires, 21 podiums, champion), pilote absent de
// GP en 2026 (Ocon : lignes « absent »), numéro sans résultat → null (404 OpenF1 = liste vide)
$ver23 = f1_get_driver_season(2023, 1);
$oco26 = f1_get_driver_season($annee, 31);
verifier('R13', 'Fiche pilote : Verstappen 2023 (champion, 19 victoires, 21 podiums, 22 courses), absences comptées, pilote inconnu → null',
    [[1, 19, 21, 22], true, null],
    [[$ver23['standing']['position'] ?? null, $ver23['stats']['wins'] ?? null, $ver23['stats']['podiums'] ?? null, $ver23['stats']['races'] ?? null],
     $oco26 !== null && count(array_filter($oco26['rounds'], static fn($r) => $r['absent'])) + $oco26['stats']['races'] === count($oco26['rounds']),
     f1_get_driver_season($annee, 2)]);

// Plan de circuit généré depuis OpenF1 : Madring (Spanish Grand Prix 2026, meeting 1294)
$madring = f1_get_circuit_trace(1294);
verifier('R14', 'Tracé de Madring : qualification, ≥ 500 points, secteurs dans l\'ordre, longueur ≈ 5,4 km',
    ['Qualifying', true, true, true],
    [$madring['session_name'] ?? null, count($madring['points'] ?? []) >= 500,
     isset($madring['sectors']) && 0 < $madring['sectors'][0] && $madring['sectors'][0] < $madring['sectors'][1]
        && $madring['sectors'][1] < count($madring['points']),
     isset($madring['points']) && abs(count($madring['points']) * CIRCUIT_PAS / 10 - 5400) < 600]);

// Pilotes de la saison passée complète (annee - 1) : tous rattachés à une écurie classée
$pilotesSaison = f1_get_drivers_list($annee - 1);
$nbPilotes = array_sum(array_map(static fn($e) => count($e['drivers']), $pilotesSaison['teams']));
verifier('R15', 'Pilotes de la saison passée : ≥ 20 pilotes, ≥ 10 écuries classées, écuries dans l\'ordre 1, 2, 3…',
    [true, true, true],
    [$nbPilotes >= 20, count(array_filter($pilotesSaison['teams'], static fn($e) => $e['position'] !== null)) >= 10,
     array_slice(array_column($pilotesSaison['teams'], 'position'), 0, 3) === [1, 2, 3]]);

// Évolution du championnat : points finaux de chaque série = classement, une valeur par manche
$evo = f1_get_championship_progression($annee - 1);
$ecarts = array_filter($evo['drivers'], static fn($p) => (float)end($p['serie']) !== (float)$p['points']
    || count($p['serie']) !== count($evo['rounds']));
verifier('R16', 'Évolution réelle (saison passée) : ≥ 20 manches, ≥ 20 pilotes, dernier point de chaque série = classement',
    [true, true, []], [count($evo['rounds']) >= 20, count($evo['drivers']) >= 20, array_column($ecarts, 'acronym')]);

// Fiche écurie réelle : championne de la saison passée ; points des GP = total constructeurs
$premiere = f1_get_drivers_list($annee - 1)['teams'][0] ?? null;
$ficheEcurie = $premiere ? f1_get_team_season($annee - 1, $premiere['team']) : null;
$sommeGp = $ficheEcurie ? array_sum(array_column($ficheEcurie['rounds'], 'points')) : -1;
$articles = $premiere ? team_news($premiere['team']) : null;
verifier('R17', 'Fiche écurie réelle (championne de la saison passée) : ≥ 2 pilotes, ≥ 20 GP, Σ points des GP = total constructeurs ; actualités Google : ≥ 1 article daté, lien https',
    [true, true, true, true],
    [$ficheEcurie !== null && count($ficheEcurie['drivers']) >= 2, $ficheEcurie !== null && count($ficheEcurie['rounds']) >= 20,
     $ficheEcurie !== null && abs($sommeGp - (float)$ficheEcurie['points']) < 0.01,
     is_array($articles) && $articles && str_starts_with($articles[0]['url'], 'https://') && strtotime($articles[0]['date']) > 0]);

printf("\nDurée (cache vide, API réelle) : %.1f s\n", microtime(true) - $t0);
printf("%d tests, %d échec(s)\n", $total, $echecs);
exit($echecs > 0 ? 1 : 0);
