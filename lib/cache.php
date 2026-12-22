<?php
declare(strict_types=1);

/**
 * Cache fichier des réponses OpenF1, avec stale-while-revalidate.
 *
 * - Une entrée par URL : cache/openf1/<sha1>.php = garde « <?php exit; ?> » + JSON
 *   { fetched_at, ttl, data, failed_at }. Même si le serveur web ignore les .htaccess
 *   (nginx), une requête directe exécute la garde et ne renvoie rien.
 * - Entrée fraîche (âge < ttl)     → servie telle quelle, aucun appel réseau.
 * - Entrée périmée                  → servie immédiatement ; rafraîchie APRÈS l'envoi
 *                                     de la réponse (fastcgi_finish_request / litespeed).
 * - Pas d'entrée                    → page d'attente envoyée tout de suite (pages), appel
 *                                     synchrone au délai court sinon (api/, requête complète).
 * - OpenF1 lente ou indisponible    → la dernière copie est servie et la page affiche
 *                                     « données du JJ/MM HH:MM » (cf. cache_degraded_since()).
 *
 * Le dossier cache/ est ignoré par git et inaccessible depuis le web (.htaccess).
 */

// Surchargeable par F1_CACHE_DIR (tests : dossier temporaire)
define('CACHE_DIR', getenv('F1_CACHE_DIR') ?: __DIR__ . '/../cache/openf1');

// Durées de vie (secondes) par type de donnée — cf. cache_ttl_for()
const CACHE_TTL_FINISHED = 30 * 86400; // tout est terminé depuis plus de 6 h : ne bouge plus
const CACHE_TTL_SCHEDULE = 3600;       // calendrier / sessions avec des dates à venir
const CACHE_TTL_SEASONS  = 12 * 3600;  // liste de toutes les saisons
const CACHE_TTL_LIVE     = 15;         // météo / direction de course d'une session en cours
const CACHE_TTL_EMPTY    = 300;        // réponse vide (données pas encore publiées)

// Délais d'attente réseau : court quand l'utilisateur attend, plus long en arrière-plan
const CACHE_TIMEOUT_SYNC       = 3;
const CACHE_TIMEOUT_BACKGROUND = 8;

/**
 * Renvoie les données d'une URL via le cache.
 * $ttl : durée de vie imposée par l'appelant (sinon déduite de la donnée, cf. cache_ttl_for()).
 * $fetch(int $timeout): array fait l'appel réseau réel (lève une exception en cas d'échec).
 *
 * @throws RuntimeException si OpenF1 échoue et qu'aucune copie n'existe
 */
function cache_remember(string $key, callable $fetch, ?int $ttl = null): array
{
    $entry = cache_read($key);
    $now   = time();

    if ($entry !== null) {
        $age = $now - (int)$entry['fetched_at'];

        if ($age < (int)$entry['ttl']) {
            return $entry['data']; // frais
        }

        // Périmé : on sert la copie et on rafraîchit après la réponse
        cache_schedule_refresh($key, $fetch, $ttl);
        if (!empty($entry['failed_at']) && (int)$entry['failed_at'] >= (int)$entry['fetched_at']) {
            cache_mark_degraded((int)$entry['fetched_at']); // le dernier rafraîchissement a échoué
        }
        return $entry['data'];
    }

    // Première fois : page d'attente si la page le permet, sinon appel synchrone
    cache_signaler_absence();
    $data = $fetch(CACHE_TIMEOUT_SYNC);
    cache_write($key, $data, null, $ttl);
    return $data;
}

/**
 * Durée de vie d'une réponse selon son type et son contenu.
 * - Sessions / meetings tous terminés depuis plus de 6 h → 30 jours
 * - Données de session (météo, direction de course, positions, tours…) dont la dernière
 *   date a plus de 6 h → 30 jours
 * - Sinon : 15 s pour les données en direct, 1 h pour le calendrier, 12 h pour la liste des saisons
 */
function cache_ttl_for(string $pathAndQuery, array $data): int
{
    $endpoint = strtok($pathAndQuery, '?');
    $isLive   = in_array($endpoint, ['weather', 'race_control', 'position', 'intervals', 'laps', 'stints', 'pit', 'drivers'], true);

    if ($data === []) {
        return $isLive ? CACHE_TTL_LIVE : CACHE_TTL_EMPTY;
    }

    $limite = time() - 6 * 3600;

    if ($isLive) {
        $derniere = max(array_map(static fn($r) => strtotime((string)($r['date'] ?? $r['date_start'] ?? '')) ?: 0, $data));
        // Pas de date (drivers, stints) : prudence, durée courte
        return $derniere > 0 && $derniere < $limite ? CACHE_TTL_FINISHED : CACHE_TTL_LIVE;
    }

    if ($endpoint === 'meetings' && $pathAndQuery === 'meetings') {
        return CACHE_TTL_SEASONS;
    }

    // sessions (date_end) ou meetings (date_start + ~3 jours)
    $finMax = 0;
    foreach ($data as $r) {
        $fin = strtotime((string)($r['date_end'] ?? '')) ?: ((strtotime((string)($r['date_start'] ?? '')) ?: 0) + 3 * 86400);
        $finMax = max($finMax, $fin);
    }
    return $finMax < $limite ? CACHE_TTL_FINISHED : CACHE_TTL_SCHEDULE;
}

// ---------------------------------------------------------
// Fichiers
// ---------------------------------------------------------

// Première ligne de chaque fichier : bloque toute lecture via le web
const CACHE_GUARD = "<?php exit; ?>\n";

function cache_path(string $key): string
{
    return CACHE_DIR . '/' . sha1($key) . '.php';
}

function cache_read(string $key): ?array
{
    $raw = @file_get_contents(cache_path($key));
    if ($raw === false || !str_starts_with($raw, CACHE_GUARD)) {
        return null;
    }
    $entry = json_decode(substr($raw, strlen(CACHE_GUARD)), true);
    return is_array($entry) && isset($entry['fetched_at'], $entry['ttl']) && is_array($entry['data'] ?? null)
        ? $entry
        : null;
}

function cache_write(string $key, array $data, ?int $failedAt = null, ?int $ttl = null): void
{
    if (!cache_ensure_dir()) {
        return; // cache indisponible : le site fonctionne sans
    }

    $entry = [
        'key'        => $key,
        'fetched_at' => time(),
        'ttl'        => $ttl ?? cache_ttl_for($key, $data),
        'failed_at'  => $failedAt,
        'data'       => $data,
    ];

    cache_store($key, $entry);
}

/**
 * Écriture atomique (fichier temporaire puis renommage), précédée de la garde PHP.
 */
function cache_store(string $key, array $entry): void
{
    $path = cache_path($key);
    $tmp  = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json !== false && @file_put_contents($tmp, CACHE_GUARD . $json) !== false) {
        @rename($tmp, $path);
    } else {
        @unlink($tmp);
    }
}

/**
 * Note l'échec d'un rafraîchissement sans toucher aux données conservées.
 */
function cache_mark_failed(string $key): void
{
    $entry = cache_read($key);
    if ($entry === null) {
        return;
    }
    $entry['failed_at'] = time();
    cache_store($key, $entry);
}

/**
 * Crée cache/openf1/ au besoin, avec un .htaccess qui en interdit l'accès web
 * (en plus de la règle du .htaccess racine).
 */
function cache_ensure_dir(): bool
{
    if (is_dir(CACHE_DIR)) {
        return is_writable(CACHE_DIR);
    }
    if (!@mkdir(CACHE_DIR, 0750, true) && !is_dir(CACHE_DIR)) {
        error_log('[F1Tracker] cache : impossible de créer ' . CACHE_DIR);
        return false;
    }
    @file_put_contents(dirname(CACHE_DIR) . '/.htaccess', "Require all denied\n");
    return true;
}

// ---------------------------------------------------------
// Rafraîchissement en arrière-plan (stale-while-revalidate)
// ---------------------------------------------------------

/**
 * Programme le rafraîchissement d'une entrée à la fin de la requête.
 * Un verrou (flock non bloquant) évite que plusieurs visiteurs rafraîchissent
 * la même URL en même temps.
 */
function cache_schedule_refresh(string $key, callable $fetch, ?int $ttl = null): void
{
    static $queue = null;

    if ($queue === null) {
        $queue = [];

        // Sans fastcgi_finish_request / litespeed_finish_request (ex. mod_php) : la page
        // est gardée en mémoire pour envoyer Content-Length + Connection: close à la fin,
        // ce qui permet au navigateur de terminer avant le rafraîchissement.
        $tamponne = !cache_can_finish_request() && !headers_sent() && PHP_SAPI !== 'cli';
        if ($tamponne) {
            ob_start();
        }

        register_shutdown_function(static function () use (&$queue, $tamponne): void {
            ignore_user_abort(true);

            // Envoie la réponse au navigateur avant de rafraîchir
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } elseif ($tamponne && !headers_sent()) {
                $corps = '';
                while (ob_get_level() > 0) {
                    $corps = ob_get_clean() . $corps;
                }
                header('Content-Length: ' . strlen($corps));
                header('Connection: close');
                header('Content-Encoding: none'); // évite une recompression qui ignorerait la longueur
                echo $corps;
                flush();
            }

            foreach ($queue as [$k, $f, $t]) {
                cache_refresh_now($k, $f, $t);
            }
        });
    }

    $queue[$key] = [$key, $fetch, $ttl];
}

function cache_can_finish_request(): bool
{
    return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
}

function cache_refresh_now(string $key, callable $fetch, ?int $ttl = null): void
{
    if (!cache_ensure_dir()) {
        return;
    }

    $lock = @fopen(cache_path($key) . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return; // un autre processus s'en occupe déjà
    }

    try {
        cache_write($key, $fetch(CACHE_TIMEOUT_BACKGROUND), null, $ttl);
    } catch (Throwable $e) {
        error_log('[F1Tracker] cache : rafraîchissement impossible (' . $key . ') : ' . $e->getMessage());
        cache_mark_failed($key);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// ---------------------------------------------------------
// Page d'attente (cache vide)
// ---------------------------------------------------------

/**
 * Autorise la page en cours à s'afficher avant ses données : au premier appel réseau sans
 * copie en cache, includes/attente.php est envoyé à la place (cf. cache_signaler_absence()).
 * À appeler juste avant le chargement des données. Sans effet si la requête demande la page
 * complète (en-tête X-F1-Complet de script/attente.js, ?complet=1 sans JavaScript), ou si le
 * cache n'est pas inscriptible (rien ne serait conservé).
 */
function page_attente(string $titre, ?string $navSection = null): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || isset($_SERVER['HTTP_X_F1_COMPLET']) || isset($_GET['complet'])) {
        return;
    }
    if (cache_ensure_dir()) {
        $GLOBALS['f1_page_attente'] = ['titre' => $titre, 'nav' => $navSection];
    }
}

/**
 * Un appel réseau va faire attendre le visiteur : envoie la page d'attente et s'arrête là,
 * si la page l'a autorisée. Sinon (api/, ligne de commande, page complète) : aucun effet.
 */
function cache_signaler_absence(): void
{
    $attente = $GLOBALS['f1_page_attente'] ?? null;
    if ($attente === null || headers_sent()) {
        return;
    }
    unset($GLOBALS['f1_page_attente']);
    header('Cache-Control: no-store');
    header('Vary: X-F1-Complet');
    $titreAttente = $attente['titre'];
    $pageTitle = $titreAttente . ' – F1 Tracker';
    if ($attente['nav'] !== null) $navSection = $attente['nav'];
    require __DIR__ . '/../includes/attente.php';
    exit;
}

// ---------------------------------------------------------
// Données de secours affichées
// ---------------------------------------------------------

/**
 * Retient la date de la plus ancienne copie servie faute de réponse d'OpenF1.
 */
function cache_mark_degraded(int $fetchedAt): void
{
    $current = $GLOBALS['f1_cache_degraded_since'] ?? null;
    $GLOBALS['f1_cache_degraded_since'] = $current === null ? $fetchedAt : min($current, $fetchedAt);
}

/**
 * Horodatage (Unix) des données de secours affichées, ou null si tout est à jour.
 */
function cache_degraded_since(): ?int
{
    return $GLOBALS['f1_cache_degraded_since'] ?? null;
}
