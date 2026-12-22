<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Actualités des écuries (fiche écurie, team.php)
|--------------------------------------------------------------------------
| - Source : flux RSS de Google Actualités en français, une recherche par écurie
|   (source indépendante d'OpenF1, d'où ce fichier séparé de lib/openf1.php)
| - Seuls le titre, le média, la date et le lien sont repris : aucun texte ni
|   image d'article (droits des médias)
| - Cache fichier d'une heure (lib/cache.php) ; si le flux ne répond pas, la
|   dernière copie est servie et un nouvel essai a lieu 10 min plus tard
| - Variable d'environnement facultative : F1_NEWS_BASE_URL (fausse source des tests)
*/

require_once __DIR__ . '/cache.php';

define('NEWS_BASE_URL', getenv('F1_NEWS_BASE_URL') ?: 'https://news.google.com');
const NEWS_TTL       = 3600; // une heure
const NEWS_TTL_ECHEC = 600;  // flux indisponible : nouvel essai dans 10 min
const NEWS_MAX       = 8;

/**
 * Recherche d'actualités pour une écurie (fonction pure) : nom court entre guillemets + « F1 ».
 * « Red Bull Racing » → "Red Bull" F1, « Haas F1 Team » → "Haas" F1, « Ferrari » → "Ferrari" F1.
 */
function team_news_query(string $ecurie): string
{
    $court = trim((string)preg_replace('/\s+(F1 Team|Formula One Team|Racing|F1)$/i', '', trim($ecurie)));
    return '"' . str_replace('"', '', $court ?: $ecurie) . '" F1';
}

/**
 * Articles d'un flux RSS (fonction pure) : du plus récent au plus ancien, $max au plus.
 * Titre sans le suffixe « - Média » ajouté par Google Actualités ; liens http(s) seulement
 * (un « javascript: » ou autre schéma est écarté) ; doublons de titre retirés.
 * Lecture sans accès réseau (LIBXML_NONET). Flux illisible : liste vide.
 * Renvoie [['title', 'source', 'url', 'date' (ISO 8601)]].
 */
function news_parse_rss(string $xml, int $max = NEWS_MAX): array
{
    $precedent = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($precedent);
    if ($doc === false || !isset($doc->channel->item)) {
        return [];
    }

    $articles = [];
    foreach ($doc->channel->item as $item) {
        $titre  = trim(html_entity_decode((string)$item->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $lien   = trim((string)$item->link);
        $source = trim((string)$item->source);
        $date   = strtotime((string)$item->pubDate);
        if ($titre === '' || !preg_match('#^https?://#i', $lien) || $date === false) {
            continue;
        }
        if ($source !== '' && str_ends_with($titre, ' - ' . $source)) {
            $titre = trim(substr($titre, 0, -strlen(' - ' . $source)));
        }
        $cle = mb_strtolower($titre);
        if (isset($articles[$cle])) continue;
        $articles[$cle] = ['title' => $titre, 'source' => $source, 'url' => $lien, 'date' => gmdate(DATE_ATOM, $date)];
    }
    $articles = array_values($articles);
    usort($articles, static fn($a, $b) => strcmp($b['date'], $a['date']));
    return array_slice($articles, 0, $max);
}

/**
 * Téléchargement du flux (sans cache). Même gestion du proxy sortant qu'openf1_fetch().
 * @throws RuntimeException si la réponse n'est pas un 200
 */
function news_fetch(string $url, int $timeoutSeconds): string
{
    $http = [
        'method'        => 'GET',
        'timeout'       => $timeoutSeconds,
        'header'        => "Accept: application/rss+xml, application/xml\r\nUser-Agent: F1Tracker\r\n",
        'ignore_errors' => true,
    ];
    $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY');
    if ($proxy && str_starts_with($url, 'https://') && preg_match('#^https?://([^/:@]+):(\d+)/?$#', $proxy, $m)) {
        $http['proxy'] = 'tcp://' . $m[1] . ':' . $m[2];
    }
    $raw = @file_get_contents($url, false, stream_context_create(['http' => $http]));
    $entetes = function_exists('http_get_last_response_headers')
        ? (http_get_last_response_headers() ?? [])
        : ($http_response_header ?? []);
    $statuts = array_values(array_filter($entetes, static fn($h) => str_starts_with((string)$h, 'HTTP/')));
    $statut  = (string)($statuts[count($statuts) - 1] ?? '');
    if ($raw === false || !preg_match('#^HTTP/\S+\s+200\b#', $statut)) {
        throw new RuntimeException("Flux d'actualités indisponible : {$url} ({$statut})");
    }
    return $raw;
}

/**
 * Dernières actualités d'une écurie (30 derniers jours), via le cache.
 * null si le flux ne répond pas et qu'aucune copie n'existe encore.
 */
function team_news(string $ecurie): ?array
{
    $url = rtrim(NEWS_BASE_URL, '/') . '/rss/search?' . http_build_query([
        'q' => team_news_query($ecurie) . ' when:30d', 'hl' => 'fr', 'gl' => 'FR', 'ceid' => 'FR:fr',
    ]);
    $cle = 'actualites:' . $url;
    $copie = cache_read($cle);
    $charger = static fn(int $delai): array => news_parse_rss(news_fetch($url, $delai));
    if ($copie !== null) {
        // Périmée : servie tout de suite, rafraîchie après la page ; après un échec, pas de
        // nouvel essai avant 10 min
        $perimee = time() - (int)$copie['fetched_at'] >= (int)$copie['ttl'];
        if ($perimee && time() - (int)($copie['failed_at'] ?? 0) >= NEWS_TTL_ECHEC) {
            cache_schedule_refresh($cle, $charger, NEWS_TTL);
        }
        return $copie['data'];
    }

    cache_signaler_absence();
    try {
        $articles = $charger(CACHE_TIMEOUT_SYNC);
        cache_write($cle, $articles, null, NEWS_TTL);
        return $articles;
    } catch (Throwable $e) {
        error_log('[F1Tracker] actualités : ' . $e->getMessage());
        return null;
    }
}
