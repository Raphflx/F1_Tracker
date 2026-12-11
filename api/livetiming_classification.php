<?php
declare(strict_types=1);

/*
| Classement d'une session (?session_key=), vue essentielle + détails.
| Pour l'instant disponible uniquement en mode démo (?demo=…) : le live timing
| réel est mis de côté, ce classement utilise des données fictives.
*/

require_once __DIR__ . '/../lib/openf1.php';
require_once __DIR__ . '/../lib/api.php';

$demoPhase = demo_phase_from_query();
if ($demoPhase === null) {
    api_response(null, 'Le classement n’est disponible qu’en mode démo pour le moment.', 404);
    exit;
}
f1_set_demo_phase($demoPhase, demo_overrides_from_query());

$sessionKey = api_get_positive_int('session_key');
if ($sessionKey === null) {
    api_response(null, 'session_key manquant ou invalide.', 400);
    exit;
}

try {
    api_response(f1_get_classification($sessionKey));
} catch (Throwable $e) {
    error_log('[F1Tracker] api/livetiming_classification.php : ' . $e->getMessage());
    api_response(null, 'Erreur interne du serveur.', 500);
}
