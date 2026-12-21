<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Header commun du site
|--------------------------------------------------------------------------
| - Centralise le <head>, le header visuel et la navigation
| - Permet de définir un titre par page via la variable $pageTitle
| - Évite toute duplication HTML dans les pages PHP
*/

require_once __DIR__ . '/../lib/text.php';

$title = $pageTitle ?? 'F1 Tracker';

// Description (résultats des moteurs de recherche), surchargeable par $pageDescription
$description = $pageDescription
    ?? 'Calendrier de la saison de F1, horaires de chaque session en heure locale et en heure de France, et live timing (compte à rebours, état de piste, météo).';

// Détecte la section active pour la nav (peut être surchargée par $navSection)
$_currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$_navSection  = $navSection ?? $_currentPage;
if (in_array($_currentPage, ['calendar.php', 'grandprix.php'], true)) {
    $_navSection = 'calendar_year.php';
}
function nav_active(string $page, string $section): string {
    return $page === $section ? ' aria-current="page"' : '';
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">

  <!-- Adaptation mobile -->
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#121417" media="(prefers-color-scheme: dark)">

  <!-- Thème clair / sombre : appliqué avant l'affichage pour éviter le flash (fichier externe, CSP 'self') -->
  <script src="<?= asset('script/theme.js') ?>"></script>

  <!-- Titre dynamique -->
  <title><?= htmlspecialchars($title, ENT_QUOTES) ?></title>
  <meta name="description" content="<?= htmlspecialchars($description, ENT_QUOTES) ?>">
<?php if (!empty($pageNoIndex)): ?>
  <meta name="robots" content="noindex">
<?php endif; ?>

  <!-- Favicons : .ico (anciens navigateurs), SVG (navigateurs récents),
       icône Apple (écran d'accueil iOS) et manifest (Android / PWA) -->
  <link rel="icon" href="img/favicon/favicon.ico" sizes="32x32">
  <link rel="icon" href="img/favicon/favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="img/favicon/apple-touch-icon.png">
  <link rel="manifest" href="img/favicon/site.webmanifest">

  <!-- Police auto-hébergée, préchargée pour éviter le saut de mise en page -->
  <link rel="preload" href="fonts/archivo-variable.woff2" as="font" type="font/woff2" crossorigin>

  <!-- Feuille de style globale -->
  <link rel="stylesheet" href="<?= asset('style.css') ?>">
</head>
<body>

<a class="visually-hidden" href="#contenu">Aller au contenu</a>

<!-- En-tête principal du site -->
<header class="site-header">
  <div class="site-header-inner">
    <a class="brand" href="index.php">F1 Tracker</a>

    <!-- Navigation principale -->
    <nav class="site-nav" aria-label="Navigation principale">
      <!-- Sur mobile, cette navigation devient une barre d'onglets en bas d'écran (à portée de pouce) -->
      <a href="index.php"<?= nav_active('index.php', $_navSection) ?>><?= icon('home') ?><span>Accueil</span></a>
      <a href="calendar_year.php"<?= nav_active('calendar_year.php', $_navSection) ?>><?= icon('calendar') ?><span>Calendrier</span></a>
      <a href="drivers.php"<?= nav_active('drivers.php', $_navSection) ?>><?= icon('helmet') ?><span>Pilotes<span class="nav-suite"> et écuries</span></span></a>
      <a href="championship.php"<?= nav_active('championship.php', $_navSection) ?>><?= icon('trophy') ?><span>Championnat</span></a>
      <a href="livetiming.php"<?= nav_active('livetiming.php', $_navSection) ?>><?= icon('timer') ?><span>Live timing</span></a>
      <!-- Crédits : masqué de la barre d'onglets mobile (5 onglets au plus), lien dans le pied de page -->
      <a class="nav-secondaire" href="credits.php"<?= nav_active('credits.php', $_navSection) ?>><?= icon('info') ?><span>Crédits</span></a>
    </nav>

    <div class="header-tools">
      <!-- Retour vers le site personnel -->
      <a href="https://chpraph.fr" class="home-link">chpraph.fr</a>

      <!-- Bascule clair / sombre (script/theme.js) — masquée sans JS, le thème suit alors le système -->
      <button type="button" class="theme-toggle" data-theme-toggle hidden aria-pressed="false" aria-label="Thème sombre" title="Thème sombre">
        <?= icon('moon') ?><?= icon('sun') ?>
      </button>
    </div>
  </div>
</header>

<!-- Début du contenu spécifique à chaque page -->
<main id="contenu">
<?php
// OpenF1 n'a pas répondu : la page affiche la dernière copie en cache (lib/cache.php)
$_degradedSince = function_exists('cache_degraded_since') ? cache_degraded_since() : null;
if ($_degradedSince !== null):
    $_degradedDate = (new DateTime('@' . $_degradedSince))->setTimezone(new DateTimeZone('Europe/Paris'));
?>
  <p class="notice notice--stale" role="status">
    OpenF1 ne répond pas pour le moment. Affichage des données du <?= $_degradedDate->format('d/m à H:i') ?>.
  </p>
<?php endif; ?>
