<?php
declare(strict_types=1);

/*
| Faits marquants d'une course terminée (?session_key=) : meilleur tour, vitesse de
| pointe, arrêt le plus rapide, dépassements. Chargé en asynchrone par
| script/highlights.js (les tours représentent plusieurs centaines de Ko côté OpenF1).
*/

require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/api.php';

$sessionKey = api_get_positive_int('session_key');
if ($sessionKey === null) {
    api_response(null, 'session_key manquant ou invalide.', 400);
    exit;
}

try {
    $faits = f1_get_race_highlights($sessionKey);
    if ($faits === null) {
        api_response(null, 'Aucun fait marquant : cette session n’est pas une course terminée.', 404);
        exit;
    }
    api_response($faits);
} catch (Throwable $e) {
    error_log('[F1Tracker] api/race_highlights.php : ' . $e->getMessage());
    api_response(null, 'Les faits marquants n’ont pas pu être chargés depuis OpenF1.', 503);
}
