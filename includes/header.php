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
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">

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
  <link rel="stylesheet" href="style.css">
</head>
<body>

<a class="visually-hidden" href="#contenu">Aller au contenu</a>

<!-- En-tête principal du site -->
<header class="site-header">
  <div class="site-header-inner">
    <a class="brand" href="index.php">F1 Tracker</a>

    <!-- Navigation principale -->
    <nav class="site-nav" aria-label="Navigation principale">
      <a href="index.php"<?= nav_active('index.php', $_navSection) ?>>Accueil</a>
      <a href="calendar_year.php"<?= nav_active('calendar_year.php', $_navSection) ?>>Calendrier</a>
      <a href="livetiming.php"<?= nav_active('livetiming.php', $_navSection) ?>>Live timing</a>
      <a href="credits.php"<?= nav_active('credits.php', $_navSection) ?>>Crédits</a>
    </nav>

    <!-- Retour vers le site personnel -->
    <a href="https://chpraph.fr" class="home-link">chpraph.fr</a>
  </div>
</header>

<!-- Début du contenu spécifique à chaque page -->
<main id="contenu">
