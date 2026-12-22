<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Remplit le cache à l'avance (ligne de commande uniquement)
|--------------------------------------------------------------------------
|   php tools/prechauffer.php            # muet, sauf en cas d'échec (tâche planifiée)
|   php tools/prechauffer.php --detail   # une ligne par étape
|
| Facultatif : sans lui, une page jamais vue s'affiche d'abord avec un état d'attente
| (includes/attente.php). Avec une tâche planifiée toutes les heures, la saison affichée
| par défaut est prête avant la première visite : accueil, calendrier, championnat,
| pilotes, écuries, dernier et prochain Grand Prix.
| Appels espacés de 2,5 s : OpenF1 limite le nombre de requêtes par minute. Premier
| passage : quelques minutes ; ensuite, seules les données périmées sont redemandées.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// F1_PAUSE_MS : pause plus courte pour les tests (fausse API)
define('OPENF1_PAUSE_MS', (int)(getenv('F1_PAUSE_MS') ?: 2500));
require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/news.php';

// Deux passages en même temps doubleraient les requêtes
if (!cache_ensure_dir()) {
    fwrite(STDERR, "Dossier de cache inaccessible.\n");
    exit(1);
}
$verrou = fopen(CACHE_DIR . '/prechauffage.lock', 'c');
if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) exit(0);

$detail = in_array('--detail', $argv, true);
$echecs = 0;
$etape = static function (string $nom, callable $service) use ($detail, &$echecs): mixed {
    $debut = microtime(true);
    try {
        $r = $service();
        if ($detail) printf("OK     %s (%.1f s)\n", $nom, microtime(true) - $debut);
        return $r;
    } catch (Throwable $e) {
        $echecs++;
        fwrite(STDERR, "ÉCHEC  {$nom} : {$e->getMessage()}\n");
        return null;
    }
};

$annee = (int)date('Y');
$etape('Saisons', 'f1_get_years');
$saison = $etape("Calendrier {$annee}", static fn() => f1_get_season_overview($annee));

// Avant la première course, les pages montrent la saison précédente
if ($saison && $saison['rounds_done'] === 0) {
    $annee--;
    $saison = $etape("Calendrier {$annee}", static fn() => f1_get_season_overview($annee));
}

if ($saison) {
    $derniere = $etape('Dernière course', static fn() => f1_get_last_race($saison));
    if ($derniere) {
        $gp = (int)$derniere['meeting']['meeting_key'];
        $course = (int)$derniere['session_key'];
        $etape('Dernier Grand Prix', static function () use ($gp, $course): void {
            $week = f1_get_meeting($gp);
            f1_get_meeting_results($gp, $week['sessions'] ?? null, $course);
        });
        $etape('Faits marquants', static fn() => f1_get_race_highlights($course));
    }
    $prochain = $saison['next_index'] !== null ? (int)$saison['meetings'][$saison['next_index']]['meeting_key'] : 0;
    if ($prochain) {
        $etape('Prochain Grand Prix', static function () use ($prochain): void {
            $week = f1_get_meeting($prochain);
            f1_get_meeting_results($prochain, $week['sessions'] ?? null); // séances déjà courues
        });
    }
    $champ = $etape('Championnat', static fn() => f1_get_championship($annee));
    if (!empty($champ['meeting'])) {
        $etape('Évolution', static fn() => f1_get_championship_progression($annee, (int)$champ['meeting']['meeting_key']));
    }
    $liste = $etape('Pilotes et écuries', static fn() => f1_get_drivers_list($annee));
    foreach ($liste['teams'] ?? [] as $equipe) {
        $etape('Écurie ' . $equipe['team'], static fn() => f1_get_team_season($annee, $equipe['team']));
        team_news($equipe['team']); // échec sans gravité : la fiche s'affiche sans actualités
    }
}

exit($echecs > 0 ? 1 : 0);
