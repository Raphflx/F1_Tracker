<?php
declare(strict_types=1);

/*
| Export des sessions vers un agenda (iCalendar, .ics) — seule réponse non JSON de api/.
|   ?meeting_key=1302            → toutes les sessions d'un Grand Prix (fichier à télécharger)
|   ?year=2026                   → abonnement à toute la saison
|   ?year=2026&type=courses      → abonnement aux courses et sprints seulement
| Les heures sont en UTC : l'agenda les affiche dans le fuseau de l'utilisateur.
*/

require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/api.php';

$meetingKey = api_get_positive_int('meeting_key');
$year       = api_get_year();
$coursesSeules = filter_input(INPUT_GET, 'type') === 'courses';

// Erreur : texte simple (un agenda n'affiche pas de JSON)
$erreur = static function (int $statut, string $message): void {
    http_response_code($statut);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $message;
};

if ($meetingKey === null && $year === null) {
    $erreur(400, 'Paramètre meeting_key ou year manquant ou invalide.');
    exit;
}

try {
    [$nom, $evenements, $fichier] = f1_get_agenda($meetingKey === null ? $year : null, $meetingKey, $coursesSeules);
} catch (Throwable $e) {
    error_log('[F1Tracker] api/agenda.php : ' . $e->getMessage());
    $erreur(503, 'Le calendrier n’a pas pu être chargé depuis OpenF1. Réessayez dans quelques minutes.');
    exit;
}

if ($nom === null) {
    $erreur(404, 'Grand Prix introuvable.');
    exit;
}

// Lien vers la page du Grand Prix dans chaque événement
foreach ($evenements as &$e) {
    $e['url'] = site_url('grandprix.php?meeting_key=' . $e['meeting_key']);
}
unset($e);

header('Content-Type: text/calendar; charset=utf-8');
// Un Grand Prix : fichier à ouvrir ; une saison : flux d'abonnement (affiché tel quel)
header('Content-Disposition: ' . ($meetingKey !== null ? 'attachment' : 'inline') . '; filename="' . $fichier . '"');
header('Cache-Control: public, max-age=3600');
echo ics_build_calendar((string)$nom, $evenements);
