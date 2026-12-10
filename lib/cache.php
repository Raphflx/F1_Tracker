<?php
declare(strict_types=1);

/**
 * Cache fichier des réponses OpenF1, avec stale-while-revalidate.
 *
 * - Une entrée par URL : cache/openf1/<sha1>.json = { fetched_at, ttl, data, failed_at }
 * - Entrée fraîche (âge < ttl)     → servie telle quelle, aucun appel réseau.
 * - Entrée périmée                  → servie immédiatement ; rafraîchie APRÈS l'envoi
 *                                     de la réponse (fastcgi_finish_request / litespeed).
 * - Pas d'entrée                    → appel synchrone (délai court).
 * - OpenF1 lente ou indisponible    → la dernière copie est servie et la page affiche
 *                                     « données du JJ/MM HH:MM » (cf. cache_degraded_since()).
 *
 * Le dossier cache/ est ignoré par git et inaccessible depuis le web (.htaccess).
 */

const CACHE_DIR = __DIR__ . '/../cache/openf1';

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
 * $fetch(int $timeout): array fait l'appel réseau réel (lève une exception en cas d'échec).
 *
 * @throws RuntimeException si OpenF1 échoue et qu'aucune copie n'existe
 */
function cache_remember(string $key, callable $fetch): array
{
    $entry = cache_read($key);
    $now   = time();

    if ($entry !== null) {
        $age = $now - (int)$entry['fetched_at'];

        if ($age < (int)$entry['ttl']) {
            return $entry['data']; // frais
        }

        // Périmé : on sert la copie et on rafraîchit après la réponse
        cache_schedule_refresh($key, $fetch);
        if (!empty($entry['failed_at']) && (int)$entry['failed_at'] >= (int)$entry['fetched_at']) {
            cache_mark_degraded((int)$entry['fetched_at']); // le dernier rafraîchissement a échoué
        }
        return $entry['data'];
    }

    // Première fois : appel synchrone
    $data = $fetch(CACHE_TIMEOUT_SYNC);
    cache_write($key, $data);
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

function cache_path(string $key): string
{
    return CACHE_DIR . '/' . sha1($key) . '.json';
}

function cache_read(string $key): ?array
{
    $raw = @file_get_contents(cache_path($key));
    if ($raw === false) {
        return null;
    }
    $entry = json_decode($raw, true);
    return is_array($entry) && isset($entry['fetched_at'], $entry['ttl']) && is_array($entry['data'] ?? null)
        ? $entry
        : null;
}

function cache_write(string $key, array $data, ?int $failedAt = null): void
{
    if (!cache_ensure_dir()) {
        return; // cache indisponible : le site fonctionne sans
    }

    $entry = [
        'key'        => $key,
        'fetched_at' => time(),
        'ttl'        => cache_ttl_for($key, $data),
        'failed_at'  => $failedAt,
        'data'       => $data,
    ];

    // Écriture atomique : fichier temporaire puis renommage
    $path = cache_path($key);
    $tmp  = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, json_encode($entry, JSON_UNESCAPED_UNICODE)) !== false) {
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
    $path = cache_path($key);
    $tmp  = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, json_encode($entry, JSON_UNESCAPED_UNICODE)) !== false) {
        @rename($tmp, $path);
    }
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
function cache_schedule_refresh(string $key, callable $fetch): void
{
    static $queue = null;

    if ($queue === null) {
        $queue = [];
        register_shutdown_function(static function () use (&$queue): void {
            // Envoie la réponse au navigateur avant de rafraîchir
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            // Autre SAPI (ex. mod_php) : le rafraîchissement se fait quand même,
            // mais le navigateur attend la fin du script.
            ignore_user_abort(true);

            foreach ($queue as [$k, $f]) {
                cache_refresh_now($k, $f);
            }
        });
    }

    $queue[$key] = [$key, $fetch];
}

function cache_refresh_now(string $key, callable $fetch): void
{
    if (!cache_ensure_dir()) {
        return;
    }

    $lock = @fopen(cache_path($key) . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return; // un autre processus s'en occupe déjà
    }

    try {
        cache_write($key, $fetch(CACHE_TIMEOUT_BACKGROUND));
    } catch (Throwable $e) {
        error_log('[F1Tracker] cache : rafraîchissement impossible (' . $key . ') : ' . $e->getMessage());
        cache_mark_failed($key);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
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
