<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Accueil – F1 Tracker
|--------------------------------------------------------------------------
| - Présente le site et donne accès au calendrier et au live timing
| - Met en avant le prochain Grand Prix de la saison en cours (OpenF1)
| - Affiche l'avancement de la saison (une encoche par manche)
*/

require_once __DIR__ . '/lib/openf1.php';

$pageTitle = 'F1 Tracker – Calendrier et live timing de la Formule 1';

// Saison en cours : prochain GP + avancement. En cas d'échec, la page reste utilisable.
$season = null;
try {
    $currentYear = (int)date('Y');
    $season = f1_get_season_overview($currentYear);
    if (empty($season['meetings'])) {
        // Calendrier de l'année pas encore publié : on montre la saison précédente
        $season = f1_get_season_overview($currentYear - 1);
    }
    if (empty($season['meetings'])) {
        $season = null;
    }
} catch (Throwable $e) {
    error_log('[F1Tracker] index.php : ' . $e->getMessage());
}

// GP mis en avant : le prochain (ou en cours), sinon le dernier de la saison
$featured      = null;
$featuredLabel = '';
if ($season) {
    if ($season['next_index'] !== null) {
        $featured      = $season['meetings'][$season['next_index']];
        $featuredLabel = $featured['state'] === 'live' ? 'En cours' : 'Prochain Grand Prix';
    } else {
        $featured      = $season['meetings'][count($season['meetings']) - 1];
        $featuredLabel = 'Dernier Grand Prix';
    }
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';
$seasonYear = $season['year'] ?? (int)date('Y');
?>

<section class="home-hero" aria-labelledby="titre-accueil">
  <div class="home-hero-text">
    <h1 id="titre-accueil" class="display display--xl">La saison de F1, à l’heure française</h1>
    <p class="lead">
      Le calendrier des Grands Prix, les horaires de chaque session en heure locale et en heure de France,
      et un live timing pour suivre la piste et la météo pendant les sessions.
    </p>
    <div class="actions">
      <a href="calendar.php?year=<?= (int)$seasonYear ?>" class="btn btn--primary">Voir le calendrier <?= (int)$seasonYear ?></a>
      <a href="livetiming.php" class="btn btn--secondary">Ouvrir le live timing</a>
    </div>
  </div>

  <?php if ($featured): ?>
    <?php
      $weekendText = ($featured['weekend_start'] && $featured['weekend_end'])
          ? format_weekend_range(new DateTime($featured['weekend_start']), new DateTime($featured['weekend_end']))
          : 'Dates à venir';
      $mapPath  = circuit_image_path((string)$featured['circuit_slug']);
      $flagPath = country_flag_path($featured['country_code'] ?? null);
      $gpHref   = 'grandprix.php?meeting_key=' . (int)$featured['meeting_key'];
    ?>
    <article class="gp-plate" aria-labelledby="titre-gp">
      <?php if ($mapPath): ?>
        <div class="gp-plate-map">
          <img src="<?= htmlspecialchars($mapPath, ENT_QUOTES) ?>"
               alt="Plan du circuit <?= htmlspecialchars((string)$featured['circuit'], ENT_QUOTES) ?>"
               width="1080" height="608">
        </div>
      <?php endif; ?>

      <div class="gp-plate-head">
        <div>
          <h2 id="titre-gp" class="gp-plate-title">
            <?= htmlspecialchars((string)($featured['meeting_name'] ?? 'Grand Prix'), ENT_QUOTES) ?>
          </h2>
          <p class="meta">
            <?= htmlspecialchars(trim($featured['circuit'] . ', ' . $featured['country_name'], ', '), ENT_QUOTES) ?>
          </p>
        </div>
        <?php if ($flagPath): ?>
          <img class="flag" src="<?= htmlspecialchars($flagPath, ENT_QUOTES) ?>" alt="" width="28" height="28">
        <?php endif; ?>
      </div>

      <div class="gp-plate-foot">
        <div>
          <p class="gp-plate-state"><?= htmlspecialchars($featuredLabel, ENT_QUOTES) ?></p>
          <p><?= htmlspecialchars($weekendText, ENT_QUOTES) ?></p>
        </div>
        <a href="<?= htmlspecialchars($gpHref, ENT_QUOTES) ?>" class="btn btn--secondary btn--small">Voir les horaires</a>
      </div>
    </article>
  <?php else: ?>
    <div class="gp-plate gp-plate--empty">
      <p class="gp-plate-title">Prochain Grand Prix indisponible</p>
      <p class="meta">Les données OpenF1 n’ont pas pu être chargées. Le calendrier reste accessible par saison.</p>
      <a href="calendar_year.php" class="btn btn--secondary btn--small">Choisir une saison</a>
    </div>
  <?php endif; ?>
</section>

<?php if ($season && $season['rounds_total'] > 0): ?>
  <section class="home-season" aria-labelledby="titre-saison">
    <h2 id="titre-saison">Saison <?= (int)$season['year'] ?></h2>
    <ol class="season-strip" aria-hidden="true">
      <?php foreach ($season['meetings'] as $m): ?>
        <?php if ($m['round'] === null) continue; ?>
        <li class="is-<?= htmlspecialchars($m['state'], ENT_QUOTES) ?>"
            title="<?= (int)$m['round'] ?>. <?= htmlspecialchars((string)($m['meeting_name'] ?? ''), ENT_QUOTES) ?>"></li>
      <?php endforeach; ?>
    </ol>
    <p class="season-strip-caption">
      <span><?= (int)$season['rounds_done'] ?> manches courues sur <?= (int)$season['rounds_total'] ?></span>
      <a href="calendar.php?year=<?= (int)$season['year'] ?>" class="text-link">Toutes les manches</a>
    </p>
  </section>
<?php endif; ?>

<ul class="entry-list">
  <li>
    <a href="calendar_year.php">
      <strong>Calendrier</strong>
      <p>Tous les Grands Prix, saison par saison, avec les horaires de chaque session du week-end.</p>
      <?= icon('chevron-right') ?>
    </a>
  </li>
  <li>
    <a href="livetiming.php">
      <strong>Live timing</strong>
      <p>Compte à rebours de la session, état de piste, tours et météo, mis à jour pendant la session.</p>
      <?= icon('chevron-right') ?>
    </a>
  </li>
  <li>
    <a href="credits.php">
      <strong>Crédits et mentions</strong>
      <p>Source des données, propriété intellectuelle et licence du site.</p>
      <?= icon('chevron-right') ?>
    </a>
  </li>
</ul>

<section class="home-about" aria-labelledby="titre-apropos">
  <h2 id="titre-apropos">À propos</h2>
  <p>
    Projet personnel, sans affiliation avec Formula 1, la FIA, les équipes ou les pilotes.
    Les informations viennent de l’API non officielle OpenF1 et dépendent de la disponibilité de ses données.
    Les heures de France sont données dans le fuseau Europe/Paris.
  </p>
</section>

<?php
require __DIR__ . '/includes/footer.php';
