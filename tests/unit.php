<?php
declare(strict_types=1);

/*
| Tests unitaires (PHP en ligne de commande, sans dépendance) :
|   php tests/unit.php
| Chaque test compare un résultat obtenu au résultat attendu (cf. tests/README.md).
| Aucun appel réseau : le cache utilise un dossier temporaire et des fausses sources.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dossierCache = sys_get_temp_dir() . '/f1-tests-unit-' . getmypid();
putenv('F1_CACHE_DIR=' . $dossierCache . '/openf1');

require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/news.php';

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

// ---------------------------------------------------------------------------
// Dates, texte, ressources
// ---------------------------------------------------------------------------
verifier('U1', 'Week-end sur un mois', '11–13 déc. 2026',
    format_weekend_range(new DateTime('2026-12-11'), new DateTime('2026-12-13')));
verifier('U2', 'Week-end à cheval sur deux mois', '28 mars – 1 avr. 2026',
    format_weekend_range(new DateTime('2026-03-28'), new DateTime('2026-04-01')));
verifier('U3', 'Week-end à cheval sur deux années', '30 déc. 2026 – 2 janv. 2027',
    format_weekend_range(new DateTime('2026-12-30'), new DateTime('2027-01-02')));
verifier('U4', 'Décalages GMT OpenF1', [-300, 240, 0, 0],
    [parse_gmt_offset_to_minutes('-05:00:00'), parse_gmt_offset_to_minutes('04:00:00'),
     parse_gmt_offset_to_minutes(''), parse_gmt_offset_to_minutes('n/a')]);
verifier('U5', 'Slug sans accents', 'sao-paulo', slugify('São Paulo'));
verifier('U6', 'Plans de circuit (variantes de nom de fichier)',
    ['img/circuits/yas-marina-circuit.svg', 'img/circuits/monza.svg', null],
    [circuit_image_path('yas-marina-circuit'), circuit_image_path('monza'), circuit_image_path('inconnu')]);
// Tracé de circuit : un cercle de rayon 2000 (≈ 1257 m) parcouru en 100 s, 4 positions par
// seconde ; secteurs de 30 s et 35 s → limites à 30 % et 65 % du tour
$tourFictif = ['date_start' => '2026-01-01T12:00:00+00:00', 'duration_sector_1' => 30.0, 'duration_sector_2' => 35.0];
$cercle = [];
for ($i = 0; $i < 400; $i++) {
    $a = 2 * M_PI * $i / 400;
    $cercle[] = ['date' => (new DateTime('2026-01-01T12:00:00+00:00'))->modify('+' . ($i * 250) . ' milliseconds')->format('Y-m-d\TH:i:s.vP'),
        'x' => round(2000 * cos($a)), 'y' => round(2000 * sin($a))];
}
$trace = circuit_trace_compute($cercle, $tourFictif);
$troue = $cercle;
array_splice($troue, 100, 60); // 15 s sans position : 470 m d'un coup
verifier('U6b', 'Tracé : ~209 points réguliers, secteurs à 30 % et 65 %, null si trou ou trop peu de points',
    [true, true, true, null, null],
    [$trace !== null && abs(count($trace['points']) - 209) <= 3,
     $trace !== null && abs($trace['sectors'][0] / count($trace['points']) - 0.30) < 0.02,
     $trace !== null && abs($trace['sectors'][1] / count($trace['points']) - 0.65) < 0.02,
     circuit_trace_compute($troue, $tourFictif), circuit_trace_compute(array_slice($cercle, 0, 80), $tourFictif)]);
$svg = $trace ? circuit_svg($trace) : '';
verifier('U6c', 'Plan SVG : cadre 1080 × 608, piste, 3 secteurs colorés, 3 étiquettes, damier, aucun contenu actif',
    [1, 1, 3, 3, 12, 0],
    [substr_count($svg, 'viewBox="0 0 1080 608"'), substr_count($svg, '<polygon'),
     preg_match_all('/<polyline[^>]+stroke="(#e10600|#2ba7e0|#f5c400)"/', $svg),
     substr_count($svg, 'rx="6"'), substr_count($svg, 'width="6" height="6"'),
     preg_match_all('/<script|<text|<foreignObject|href=|\son[a-z]+=/i', $svg)]);
// Pilotes par écurie : écuries dans l'ordre des constructeurs (sans classement : à la fin),
// pilotes dans l'ordre du championnat, sans écurie → « Écurie inconnue »
$groupes = function_exists('drivers_by_team') ? drivers_by_team([
    ['key' => 1, 'team' => 'X', 'position' => 3, 'team_colour' => '#111111'],
    ['key' => 2, 'team' => 'Y', 'position' => 1, 'team_colour' => '#222222'],
    ['key' => 3, 'team' => 'X', 'position' => 2, 'team_colour' => '#111111'],
    ['key' => 4, 'team' => '', 'position' => null],
], [['key' => 'Y', 'position' => 1, 'points' => 50.0, 'team_colour' => '#222222'],
    ['key' => 'X', 'position' => 2, 'points' => 30.0, 'team_colour' => '#111111']]) : [];
verifier('U7c', 'Pilotes par écurie : ordre des constructeurs puis du championnat, écurie inconnue à la fin',
    [['Y', 1, [2]], ['X', 2, [3, 1]], ['Écurie inconnue', null, [4]]],
    array_map(static fn($g) => [$g['team'], $g['position'], array_column($g['drivers'], 'key')], $groupes));
verifier('U7', 'Drapeaux depuis le code pays OpenF1',
    ['img/drapeaux/it.webp', 'img/drapeaux/ae.webp', null, null],
    [country_flag_path('ITA'), country_flag_path('UAE'), country_flag_path('XXX'), country_flag_path('../../etc')]);
verifier('U7b', 'CSS et JS versionnés par leur date de modification (cache navigateur d\'un an)',
    ['style.css?v=' . filemtime(__DIR__ . '/../style.css'), 'script/theme.js?v=' . filemtime(__DIR__ . '/../script/theme.js'),
     'script/inexistant.js'],
    [function_exists('asset') ? asset('style.css') : null, function_exists('asset') ? asset('script/theme.js') : null,
     function_exists('asset') ? asset('script/inexistant.js') : null]);
// Évolution du championnat : A (course), B (sprint puis course, n° 3 arrive), C (n° 2 absent)
$evo = function_exists('championship_progression_compute') ? championship_progression_compute([
    ['meeting_key' => 1, 'session_key' => 1, 'driver_number' => 1, 'points_current' => 25, 'position_current' => 1],
    ['meeting_key' => 1, 'session_key' => 1, 'driver_number' => 2, 'points_current' => 18, 'position_current' => 2],
    ['meeting_key' => 2, 'session_key' => 2, 'driver_number' => 1, 'points_current' => 33, 'position_current' => 1],
    ['meeting_key' => 2, 'session_key' => 2, 'driver_number' => 2, 'points_current' => 24, 'position_current' => 2],
    ['meeting_key' => 2, 'session_key' => 3, 'driver_number' => 1, 'points_current' => 51, 'position_current' => 1],
    ['meeting_key' => 2, 'session_key' => 3, 'driver_number' => 2, 'points_current' => 42, 'position_current' => 2],
    ['meeting_key' => 2, 'session_key' => 3, 'driver_number' => 3, 'points_current' => 10, 'position_current' => 3],
    ['meeting_key' => 3, 'session_key' => 4, 'driver_number' => 1, 'points_current' => 60, 'position_current' => 1],
    ['meeting_key' => 3, 'session_key' => 4, 'driver_number' => 3, 'points_current' => 22, 'position_current' => 3],
], [1, 2, 3]) : [];
verifier('U8c', 'Évolution : dernière séance du week-end (sprint compté), absent → points repris, arrivée en cours → null avant',
    [1 => [25.0, 51.0, 60.0], 2 => [18.0, 42.0, 42.0], 3 => [null, 10.0, 22.0]],
    array_map(static fn($s) => $s['points'], $evo));
verifier('U8d', 'Étiquettes sans chevauchement : écartées de 14, gardées dans le cadre',
    [['a' => 100.0, 'b' => 114.0, 'c' => 300.0], ['x' => 296.0, 'y' => 310.0]],
    function_exists('labels_layout') ? [labels_layout(['a' => 100.0, 'b' => 105.0, 'c' => 300.0], 14, 10, 310),
        labels_layout(['x' => 305.0, 'y' => 309.0], 14, 10, 310)] : null);
$evoSvg = function_exists('championship_chart_svg') ? championship_chart_svg(
    [['round' => 1, 'meeting_name' => 'GP A'], ['round' => 2, 'meeting_name' => 'GP B'], ['round' => 3, 'meeting_name' => 'GP C']],
    [['key' => 1, 'acronym' => 'AAA', 'name' => 'Pilote <A>', 'serie' => [25, 51, 60]],
     ['key' => 2, 'acronym' => 'BBB', 'name' => 'Pilote B', 'serie' => [18, 42, 42]],
     ['key' => 3, 'acronym' => 'CCC', 'name' => 'Pilote C', 'serie' => [null, 10, 22]]], [1 => 1]) : '';
verifier('U8e', 'Graphique SVG : 3 lignes, 1 mise en avant (couleur 1), 1 étiquette visible, nom échappé, aucun script',
    [3, 1, 1, 2, 1, 0],
    [substr_count($evoSvg, '<path class="evo-line'), substr_count($evoSvg, 'is-selected" '), substr_count($evoSvg, 'data-slot="1"'),
     substr_count($evoSvg, ' hidden>'), substr_count($evoSvg, 'Pilote &lt;A&gt;'), preg_match_all('/<script|\son[a-z]+=/i', $evoSvg)]);
// Mode « Tout » : 25 pilotes, tous étiquetés, sans couleur de série, étiquettes écartées
$tousPilotes = [];
for ($k = 1; $k <= 25; $k++) {   // 10 pilotes bien espacés (20 pts d'écart), 15 groupés à 0-2 pts
    $tousPilotes[] = ['key' => $k, 'acronym' => 'P' . $k, 'name' => 'Pilote ' . $k,
        'serie' => [0, $k <= 10 ? 400 - 20 * $k : $k % 3]];
}
$svgTout = function_exists('championship_chart_svg') ? championship_chart_svg(
    [['round' => 1, 'meeting_name' => 'A'], ['round' => 2, 'meeting_name' => 'B']], $tousPilotes, [], true) : '';
preg_match_all('/<text class="evo-label" x="[\d.]+" y="([\d.]+)" data-numero="\d+">/', $svgTout, $ysTout);
$ysT = array_map('floatval', $ysTout[1]);
sort($ysT);
$ecartMin = INF;
for ($k = 1; $k < count($ysT); $k++) $ecartMin = min($ecartMin, $ysT[$k] - $ysT[$k - 1]);
verifier('U8f', 'Mode « Tout » : is-tout ; acronymes au bout des lignes s\'il y a la place (10 espacés + 1 du groupe), écart ≥ 12, aucun trait de rappel ni couleur',
    [1, 11, true, 0, 0], [substr_count($svgTout, 'class="evo-chart is-tout"'), count($ysT), $ecartMin >= 12,
     preg_match_all('/<line class="evo-leader"/', $svgTout) - preg_match_all('/<line class="evo-leader"[^>]* hidden\/>/', $svgTout),
     substr_count($svgTout, 'data-slot=')]);
// Fiche écurie : bilan cumulé de ses pilotes, meilleur résultat et points par Grand Prix
$ficheA = ['driver' => ['acronym' => 'AAA'], 'stats' => ['wins' => 1, 'podiums' => 2, 'poles' => 1, 'dnfs' => 0, 'best' => 1],
    'rounds' => [
        ['round' => 1, 'meeting_key' => 10, 'meeting_name' => 'GP 1', 'absent' => false, 'points' => 25.0, 'race' => ['status' => 'classified', 'position' => 1]],
        ['round' => 2, 'meeting_key' => 20, 'meeting_name' => 'GP 2', 'absent' => false, 'points' => 0.0, 'race' => ['status' => 'dnf', 'position' => null]],
        ['round' => 3, 'meeting_key' => 30, 'meeting_name' => 'GP 3', 'absent' => true, 'points' => 0.0, 'race' => null]]];
$ficheB = ['driver' => ['acronym' => 'BBB'], 'stats' => ['wins' => 0, 'podiums' => 1, 'poles' => 0, 'dnfs' => 1, 'best' => 3],
    'rounds' => [
        ['round' => 1, 'meeting_key' => 10, 'meeting_name' => 'GP 1', 'absent' => false, 'points' => 15.0, 'race' => ['status' => 'classified', 'position' => 3]],
        ['round' => 2, 'meeting_key' => 20, 'meeting_name' => 'GP 2', 'absent' => false, 'points' => 8.5, 'race' => ['status' => 'classified', 'position' => 5]],
        ['round' => 3, 'meeting_key' => 30, 'meeting_name' => 'GP 3', 'absent' => true, 'points' => 0.0, 'race' => null]]];
$ecurie = function_exists('team_season_compute') ? team_season_compute([$ficheA, $ficheB]) : ['stats' => [], 'rounds' => []];
verifier('U8g', 'Fiche écurie : bilan cumulé, meilleur résultat par GP (abandon ignoré), points sprint compris, GP sans pilote = absent',
    [['wins' => 1, 'podiums' => 3, 'poles' => 1, 'dnfs' => 1, 'best' => 1, 'rounds' => 2],
     [[1, 'AAA', 40.0, false], [5, 'BBB', 8.5, false], [null, null, 0.0, true]]],
    [$ecurie['stats'], array_map(static fn($r) => [$r['best']['position'] ?? null, $r['best']['acronym'] ?? null, $r['points'], $r['absent']], $ecurie['rounds'])]);

verifier('U8o', 'Nom de pilote : échappé, prénom à part, barre évidée du coéquipier, sans lien si absent',
    [true, true, true, false],
    [str_contains(driver_name_html(['name' => 'A <B>', 'first_name' => 'A', 'last_name' => '<B>', 'second_car' => true], 'x?a=1&b=2'), '<span class="res-prenom">A </span>&lt;B&gt;'),
     str_contains(driver_name_html(['name' => 'B', 'second_car' => true]), 'team-bar--2'),
     str_contains(driver_name_html(['name' => 'B'], 'x?a=1&b=2'), 'href="x?a=1&amp;b=2"'),
     str_contains(driver_name_html(['name' => 'B']), '<a ')]);
$classe = team_season_compute([['driver' => ['acronym' => 'AAA', 'last_name' => 'Alpha'], 'stats' => [], 'rounds' => [
    ['round' => 1, 'meeting_key' => 10, 'meeting_name' => 'GP 1', 'absent' => false, 'points' => 0.0, 'race' => ['status' => 'dnf', 'position' => 18]]]]]);
verifier('U8p', 'Fiche écurie : un abandon classé garde sa position, avec le nom du pilote',
    [18, 'Alpha'], [$classe['rounds'][0]['best']['position'] ?? null, $classe['rounds'][0]['best']['name'] ?? null]);

// Actualités : recherche par écurie, lecture du flux (tri, suffixe « - Média », liens sûrs)
verifier('U8h', 'Actualités : recherche « nom court » + F1',
    ['"Red Bull" F1', '"Haas" F1', '"Racing Bulls" F1', '"Ferrari" F1'],
    function_exists('team_news_query') ? array_map('team_news_query', ['Red Bull Racing', 'Haas F1 Team', 'Racing Bulls', 'Ferrari']) : null);
$rss = '<?xml version="1.0"?><rss><channel>'
    . '<item><title>Ancien article - Média A</title><link>https://exemple.fr/a</link><pubDate>Mon, 14 Dec 2026 10:00:00 GMT</pubDate><source url="https://a">Média A</source></item>'
    . '<item><title>Récent &amp; &lt;script&gt;alert(1)&lt;/script&gt; - Média B</title><link>https://exemple.fr/b</link><pubDate>Sat, 19 Dec 2026 10:00:00 GMT</pubDate><source url="https://b">Média B</source></item>'
    . '<item><title>Lien piégé - Média C</title><link>javascript:alert(1)</link><pubDate>Sun, 20 Dec 2026 10:00:00 GMT</pubDate><source url="https://c">Média C</source></item>'
    . '<item><title>Récent &amp; &lt;script&gt;alert(1)&lt;/script&gt; - Média B</title><link>https://exemple.fr/b2</link><pubDate>Sat, 19 Dec 2026 09:00:00 GMT</pubDate><source url="https://b">Média B</source></item>'
    . '</channel></rss>';
verifier('U8i', 'Actualités : tri par date, suffixe retiré, lien javascript: écarté, doublon retiré, flux illisible → []',
    [[['Récent & <script>alert(1)</script>', 'Média B', 'https://exemple.fr/b', '2026-12-19T10:00:00+00:00'],
      ['Ancien article', 'Média A', 'https://exemple.fr/a', '2026-12-14T10:00:00+00:00']], []],
    function_exists('news_parse_rss') ? [array_map('array_values', news_parse_rss($rss)), news_parse_rss('<html>pas un flux')] : null);
$ref = strtotime('2026-12-21T12:00:00+00:00');
verifier('U8j', 'Date relative : à l’instant, heures, hier, jours, date (année si différente)',
    ['à l’instant', 'il y a 5 h', 'hier', 'il y a 4 jours', '2 déc.', '20 nov. 2025'],
    function_exists('format_relative_fr') ? array_map(static fn($d) => format_relative_fr($d, $ref),
        ['2026-12-21T11:30:00+00:00', '2026-12-21T07:00:00+00:00', '2026-12-20T09:00:00+00:00',
         '2026-12-17T09:00:00+00:00', '2026-12-02T09:00:00+00:00', '2025-11-20T09:00:00+00:00']) : null);
verifier('U8', 'Couleur d\'écurie assainie',
    ['#3671c6', '#e8590c', null, null, null],
    [team_colour_hex('3671C6'), team_colour_hex('#E8590C'), team_colour_hex('red'),
     team_colour_hex('123456;}body{x'), team_colour_hex(null)]);

verifier('U8b', 'Formatage des résultats (tour, durée de course, écarts, points)',
    ['1:26.381', '59.200', '—', '1:27:36.635', '58:12.000', "+1.672\u{00A0}s", '+1 tour', '+2 tours', '—', '25', '0,5', ''],
    [format_lap_time(86.381), format_lap_time(59.2), format_lap_time(null), format_race_duration(5256.635),
     format_race_duration(3492.0), format_gap(1.672), format_gap('+1 LAP'), format_gap('+2 LAPS'), format_gap(null),
     format_points(25.0), format_points(0.5), format_points(null)]);

$st = static fn($n, $k, $a, $b, $g, $age) => ['driver_number' => $n, 'stint_number' => $k, 'lap_start' => $a, 'lap_end' => $b, 'compound' => $g, 'tyre_age_at_start' => $age];
$fusion = stints_merge([
    $st(1, 2, 11, 20, 'SOFT', 13), $st(1, 1, 1, 10, 'SOFT', 3), $st(1, 3, 21, 30, 'SOFT', 0), // 2 premiers : même train
    $st(2, 1, 1, 5, 'TEST_UNKNOWN', 0), $st(2, 2, 6, 30, null, 5),                          // inconnus : jamais fusionnés
    $st(3, 1, 1, 10, 'HARD', 0), $st(3, 2, 10, 30, 'MEDIUM', 0), $st(3, 3, 0, 0, 'WET', 0),  // chevauchement, relais vide
]);
verifier('U8k', 'Relais : même train découpé → un seul, gomme inconnue gardée, chevauchement corrigé',
    [[['soft', 1, 20, 3], ['soft', 21, 30, 0]], [[null, 1, 5, 0], [null, 6, 30, 5]], [['hard', 1, 10, 0], ['medium', 11, 30, 0]]],
    array_map(static fn($l) => array_map('array_values', $l), [$fusion[1], $fusion[2], $fusion[3]]));
verifier('U8l', 'Ruban : équivalent texte, 2 segments en %, lettre absente sous 6 %, croix d’abandon',
    ['Mediums tour 1, tendres tours 2 à 40', 2, true, ['S'], true, false],
    (static function () {
        $r = [['compound' => 'medium', 'lap_start' => 1, 'lap_end' => 1, 'age' => 0], ['compound' => 'soft', 'lap_start' => 2, 'lap_end' => 40, 'age' => 0]];
        $svg = stint_ribbon_svg($r, 50, 40);
        preg_match_all('/<text[^>]*>([^<]+)</', $svg, $m);
        return [stints_text($r), substr_count($svg, 'ruban-seg '), str_contains($svg, 'x="2%" width="78%"'), $m[1],
            str_contains($svg, 'ruban-croix" x="80%"'), str_contains(stint_ribbon_svg($r, 50), 'ruban-croix')];
    })());
$ligne = static fn($statut, $pos, $tours) => format_result_status(['status' => $statut, 'position' => $pos, 'laps' => $tours]);
verifier('U8m', 'Statuts : abandon et ses tours, abandon classé, disqualifié, non partant, non classé sans cause inventée',
    [null, "Abandon, 29\u{00A0}tours", "Abandon, 1\u{00A0}tour", 'Abandon, classé', 'Disqualifié', 'Non partant', 'Non classé'],
    [$ligne('classified', 1, 62), $ligne('dnf', null, 29), $ligne('dnf', null, 1), $ligne('dnf', 18, 59), $ligne('dsq', null, null),
     $ligne('dns', null, 0), $ligne('unclassified', null, 3)]);
verifier('U8n', 'Noms en français, texte d’OpenF1 si inconnu',
    ['Essais libres 1', 'EL1', 'Course', 'Course', 'Émirats arabes unis', 'Atlantis', 'Grand Prix de Singapour', 'Essais de pré-saison', 'Lunar Grand Prix', ''],
    [session_name_fr('Practice 1'), session_name_fr('Practice 1', true), session_name_fr('Race'), session_name_fr('Race', true),
     country_name_fr('United Arab Emirates'), country_name_fr('Atlantis'), meeting_name_fr('Singapore Grand Prix'),
     meeting_name_fr('Pre-Season Testing'), meeting_name_fr('Lunar Grand Prix'), session_name_fr(null)]);

// ---------------------------------------------------------------------------
// Logique OpenF1
// ---------------------------------------------------------------------------
verifier('U9', 'État de piste depuis la direction de course',
    [['Safety Car', 'track-status--yellow'], ['Drapeau rouge', 'track-status--red'], ['Clair', 'track-status--green']],
    [track_status_from_race_control([['date' => '2026-01-01T10:00:00', 'category' => 'SafetyCar', 'message' => 'SAFETY CAR DEPLOYED']]),
     track_status_from_race_control([['date' => '2026-01-01T10:00:00', 'flag' => 'RED', 'message' => 'RED FLAG']]),
     track_status_from_race_control([])]);

$h = static fn(int $d): string => gmdate('Y-m-d\TH:i:s+00:00', time() + $d);
$paris = new DateTime('now', new DateTimeZone('Europe/Paris'));
$passee  = ['session_key' => 1, 'date_start' => $h(-7200), 'date_end' => $h(-3600)];
$enCours = ['session_key' => 2, 'date_start' => $h(-600),  'date_end' => $h(600)];
$future  = ['session_key' => 3, 'date_start' => $h(3600),  'date_end' => $h(7200)];
verifier('U10', 'Session suivie : en cours > prochaine > dernière', [2, 3, 1],
    [pick_focus_session([$passee, $enCours, $future], $paris)['session_key'],
     pick_focus_session([$passee, $future], $paris)['session_key'],
     pick_focus_session([$passee], $paris)['session_key']]);
verifier('U10b', 'Session suivie : une session annulée n\'est jamais choisie', 1,
    pick_focus_session([$passee, $enCours + ['is_cancelled' => true], $future + ['is_cancelled' => true]], $paris)['session_key']);

// Championnat : week-end avec sprint (deux sessions), écarts, évolution des places
$lignes = [
    ['session_key' => 10, 'driver_number' => 1, 'position_start' => 2, 'position_current' => 1, 'points_start' => 90.0, 'points_current' => 98.0],
    ['session_key' => 10, 'driver_number' => 4, 'position_start' => 1, 'position_current' => 2, 'points_start' => 95.0, 'points_current' => 96.0],
    ['session_key' => 11, 'driver_number' => 1, 'position_start' => 1, 'position_current' => 1, 'points_start' => 98.0, 'points_current' => 123.0],
    ['session_key' => 11, 'driver_number' => 4, 'position_start' => 2, 'position_current' => 2, 'points_start' => 96.0, 'points_current' => 114.0],
];
$cl = championship_standings($lignes, 'driver_number');
verifier('U9b', 'Championnat : sprint + course cumulés, places gagnées, écart au leader',
    [[1, 123.0, 33.0, 1, 0.0], [4, 114.0, 19.0, -1, 9.0]],
    array_map(static fn($c) => [$c['key'], $c['points'], $c['points_gained'], $c['positions_gained'], $c['gap_to_leader']], $cl));
verifier('U9c', 'Championnat : affichage des points marqués et des places',
    ['+33', '', 'up', 'down', 'same'],
    [format_points_gained(33.0), format_points_gained(0.0),
     preg_match('/ch-move--up.*▲1.*Gagne 1 place</', format_positions_gained_html(1)) ? 'up' : 'non',
     preg_match('/ch-move--down.*▼2.*Perd 2 places</', format_positions_gained_html(-2)) ? 'down' : 'non',
     str_contains(format_positions_gained_html(0), 'Même place') ? 'same' : 'non']);

// Faits marquants d'une course
$tours = [
    ['driver_number' => 1, 'lap_number' => 1, 'lap_duration' => 95.0, 'st_speed' => 300],
    ['driver_number' => 1, 'lap_number' => 2, 'lap_duration' => 81.2, 'st_speed' => 318],
    ['driver_number' => 4, 'lap_number' => 2, 'lap_duration' => 80.9, 'st_speed' => null],
    ['driver_number' => 4, 'lap_number' => 3, 'lap_duration' => null, 'st_speed' => 331],
];
$arrets = [
    ['driver_number' => 1, 'lap_number' => 10, 'stop_duration' => 2.4, 'pit_duration' => 21.0],
    ['driver_number' => 4, 'lap_number' => 12, 'stop_duration' => 1.1, 'pit_duration' => 20.0], // valeur aberrante ignorée
    ['driver_number' => 7, 'lap_number' => 14, 'stop_duration' => 2.2, 'pit_duration' => 22.5],
];
$depassements = [['overtaking_driver_number' => 4], ['overtaking_driver_number' => 1], ['overtaking_driver_number' => 4]];
$faits = race_highlights_compute($tours, $arrets, $depassements);
verifier('U9h', 'Faits marquants : meilleur tour, vitesse de pointe, arrêt (aberrant ignoré), dépassements',
    [[4, 80.9, 2], [4, 331], [7, 2.2, 14, 'stop'], [3, 4, 2]],
    [[$faits['fastest_lap']['driver_number'], $faits['fastest_lap']['time'], $faits['fastest_lap']['lap']],
     [$faits['top_speed']['driver_number'], $faits['top_speed']['speed']],
     [$faits['fastest_stop']['driver_number'], $faits['fastest_stop']['duration'], $faits['fastest_stop']['lap'], $faits['fastest_stop']['kind']],
     [$faits['overtakes']['count'], $faits['overtakes']['driver_number'], $faits['overtakes']['driver_count']]]);
$sansArret = race_highlights_compute([], [
    ['driver_number' => 1, 'lap_number' => 1, 'stop_duration' => null, 'pit_duration' => 17.0], // drapeau rouge au 1er tour : ignoré
    ['driver_number' => 9, 'lap_number' => 20, 'stop_duration' => null, 'pit_duration' => 22.9],
], []);
verifier('U9i', 'Faits marquants avant 2025 : temps dans la voie (1er tour ignoré), données absentes → null',
    [[9, 22.9, 'lane'], null, null, null],
    [[$sansArret['fastest_stop']['driver_number'], $sansArret['fastest_stop']['duration'], $sansArret['fastest_stop']['kind']],
     $sansArret['fastest_lap'], $sansArret['top_speed'], $sansArret['overtakes']]);

// iCalendar
verifier('U9d', 'iCalendar : échappement (virgule, point-virgule, antislash, retour à la ligne)',
    'Yas Marina\\, Abu Dhabi\\; a\\\\b\\nligne 2', ics_escape("Yas Marina, Abu Dhabi; a\\b\nligne 2"));
$longue = 'DESCRIPTION:' . str_repeat('é', 80);
$repliee = ics_fold($longue);
$segments = explode("\r\n", $repliee);
verifier('U9e', 'iCalendar : lignes repliées à 75 octets max, sans couper un caractère UTF-8, texte intact',
    [true, true, $longue],
    [max(array_map('strlen', $segments)) <= 75,
     array_filter($segments, static fn($l) => !mb_check_encoding($l, 'UTF-8')) === [],
     implode('', array_map(static fn($l, $i) => $i === 0 ? $l : substr($l, 1), $segments, array_keys($segments)))]);
$ics = ics_build_calendar('F1 test', [
    ['uid' => 'session-1@f1-tracker', 'start' => '2026-12-06T13:00:00+00:00', 'end' => '2026-12-06T15:00:00+00:00',
     'summary' => 'Race – Abu Dhabi Grand Prix', 'location' => 'Yas Marina', 'description' => '', 'url' => '', 'cancelled' => false],
    ['uid' => 'session-2@f1-tracker', 'start' => '2026-04-12T18:00:00+03:00', 'end' => '2026-04-12T20:00:00+03:00',
     'summary' => 'Race – Bahrain Grand Prix', 'location' => '', 'description' => '', 'url' => '', 'cancelled' => true],
]);
verifier('U9f', 'iCalendar : structure, heures en UTC, session annulée marquée, fins de ligne CRLF',
    [2, true, true, true, true, 0],
    [substr_count($ics, "BEGIN:VEVENT\r\n"), str_contains($ics, "DTSTART:20261206T130000Z\r\n"),
     str_contains($ics, "DTSTART:20260412T150000Z\r\n"), str_contains($ics, "SUMMARY:Annulée : Race – Bahrain Grand Prix\r\n") && substr_count($ics, "STATUS:CANCELLED\r\n") === 1,
     str_starts_with($ics, "BEGIN:VCALENDAR\r\n") && str_ends_with($ics, "END:VCALENDAR\r\n"),
     preg_match_all("/(?<!\r)\n/", $ics)]);
$_SERVER['HTTP_HOST'] = "evil.test\r\nSet-Cookie: x";
$_SERVER['SCRIPT_NAME'] = '/f1/api/agenda.php';
verifier('U9g', 'URL du site : hôte invalide remplacé, dossier api/ retiré', 'http://localhost/f1/grandprix.php?meeting_key=1',
    site_url('grandprix.php?meeting_key=1'));
unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);

// ---------------------------------------------------------------------------
// Cache : durées de vie
// ---------------------------------------------------------------------------
$il_y_a_2j = ['date_start' => $h(-3 * 86400), 'date_end' => $h(-2 * 86400), 'date' => $h(-2 * 86400)];
$a_venir   = ['date_start' => $h(86400), 'date_end' => $h(90000)];
$recent    = ['date' => $h(-30)];
verifier('U11', 'Durées de vie du cache par type de donnée',
    [CACHE_TTL_FINISHED, CACHE_TTL_SCHEDULE, CACHE_TTL_SEASONS, CACHE_TTL_LIVE, CACHE_TTL_FINISHED, CACHE_TTL_LIVE, CACHE_TTL_EMPTY, CACHE_TTL_LIVE],
    [cache_ttl_for('sessions?meeting_key=1', [$il_y_a_2j]),
     cache_ttl_for('sessions?year=2026', [$il_y_a_2j, $a_venir]),
     cache_ttl_for('meetings', [$il_y_a_2j]),
     cache_ttl_for('weather?session_key=1', [$recent]),
     cache_ttl_for('weather?session_key=1', [$il_y_a_2j]),
     cache_ttl_for('weather?session_key=1', []),
     cache_ttl_for('sessions?meeting_key=9', []),
     cache_ttl_for('drivers?session_key=1', [['driver_number' => 1]])]);

// ---------------------------------------------------------------------------
// Cache : stale-while-revalidate
// ---------------------------------------------------------------------------
$appels = 0;
$source = 'A';
$fetch = static function (int $timeout) use (&$appels, &$source): array {
    $appels++;
    if ($source === 'panne') throw new RuntimeException('OpenF1 indisponible');
    return [['date_start' => gmdate('c', time() + 86400), 'valeur' => $source]];
};
$cle = 'sessions?year=2099';

$r1 = cache_remember($cle, $fetch);
$r2 = cache_remember($cle, $fetch);
verifier('U12', 'Premier appel : réseau ; second : cache frais', ['A', 'A', 1], [$r1[0]['valeur'], $r2[0]['valeur'], $appels]);

// On vieillit l'entrée : elle est servie telle quelle, sans attendre le réseau
$vieillir = static function (string $cle): void {
    $e = cache_read($cle);
    $e['fetched_at'] -= 10 * 86400;
    cache_store($cle, $e);
};
$vieillir($cle);
$source = 'B';
$r3 = cache_remember($cle, $fetch);
verifier('U13', 'Entrée périmée : servie tout de suite, sans appel réseau', ['A', 1], [$r3[0]['valeur'], $appels]);

cache_refresh_now($cle, $fetch);
verifier('U14', 'Rafraîchissement en arrière-plan : nouvelle donnée en cache', ['B', 2], [cache_read($cle)['data'][0]['valeur'], $appels]);

$vieillir($cle);
$source = 'panne';
cache_refresh_now($cle, $fetch);
$entree = cache_read($cle);
verifier('U15', 'Rafraîchissement en échec : données gardées, échec noté', ['B', true],
    [$entree['data'][0]['valeur'], ($entree['failed_at'] ?? 0) >= $entree['fetched_at']]);

$GLOBALS['f1_cache_degraded_since'] = null;
$r4 = cache_remember($cle, $fetch);
verifier('U16', 'Après un échec : copie servie et date de secours fournie', ['B', $entree['fetched_at']],
    [$r4[0]['valeur'], cache_degraded_since()]);

$brut = file_get_contents(cache_path($cle));
verifier('U17', 'Fichier de cache précédé de la garde PHP', true, str_starts_with($brut, "<?php exit; ?>\n"));
$sortie = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(cache_path($cle)));
verifier('U18', 'Fichier de cache exécuté directement : aucune donnée renvoyée', '', (string)$sortie);

file_put_contents(cache_path('corrompu'), "pas du json");
verifier('U19', 'Fichier de cache corrompu : ignoré', null, cache_read('corrompu'));

$source = 'panne';
$exception = null;
try { cache_remember('sessions?year=2098', $fetch); } catch (RuntimeException $e) { $exception = $e->getMessage(); }
verifier('U20', 'Panne sans copie : exception (la page affiche son message)', 'OpenF1 indisponible', $exception);

// ---------------------------------------------------------------------------
// Mode démo (simulateur)
// ---------------------------------------------------------------------------
f1_set_demo_phase('finished');
$statut = f1_get_session_status(DEMO_SESSION_KEY);
$classement = f1_get_classification(DEMO_SESSION_KEY);
verifier('U21', 'Démo terminée : 57 / 57 tours', [57, 57], [$statut['current_lap'], $statut['total_laps']]);
verifier('U22', 'Démo terminée : tous les pilotes ont bouclé 57 tours', [57],
    array_values(array_unique(array_column($classement, 'laps_completed'))));

f1_set_demo_phase('live', ['tour' => 30]);
$classement = f1_get_classification(DEMO_SESSION_KEY);
$ecarts = array_column($classement, 'gap_to_leader');
$tri = $ecarts; sort($tri);
verifier('U23', 'Démo en cours : 20 pilotes, positions 1 à 20, écarts croissants depuis 0',
    [20, range(1, 20), 0.0, true],
    [count($classement), array_column($classement, 'position'), (float)$ecarts[0], $tri === $ecarts]);
verifier('U24', 'Démo en cours : composés et couleurs valides', [true, true],
    [array_diff(array_column($classement, 'compound'), ['SOFT', 'MEDIUM', 'HARD']) === [],
     count(array_filter(array_column($classement, 'team_colour'), static fn($c) => preg_match('/^#[0-9a-f]{6}$/', (string)$c))) === 20]);
verifier('U25', 'Démo : tour forcé respecté', 30, f1_get_session_status(DEMO_SESSION_KEY)['current_lap']);

f1_set_demo_phase('upcoming');
$classement = f1_get_classification(DEMO_SESSION_KEY);
verifier('U26', 'Démo à venir : grille de 20 pilotes, aucun tour', [20, [0]],
    [count($classement), array_values(array_unique(array_column($classement, 'laps_completed')))]);
f1_set_demo_phase(null);

// ---------------------------------------------------------------------------
// Nettoyage après le rafraîchissement programmé par U13 (fonctions d'arrêt exécutées dans l'ordre)
register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dossierCache)));
printf("\n%d tests, %d échec(s)\n", $total, $echecs);
exit($echecs > 0 ? 1 : 0);
