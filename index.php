<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Accueil – F1 Tracker
|--------------------------------------------------------------------------
| - Podium et pneus de la dernière course terminée (OpenF1)
| - Prochain Grand Prix de la saison, s'il en reste un
| - Avancement de la saison (une encoche par manche, avec sa légende)
*/

require_once __DIR__ . '/lib/openf1.php';

$pageTitle = 'F1 Tracker – Résultats et calendrier de la Formule 1';

// Saison en cours. En cas d'échec, la page reste utilisable.
$season = $derniere = null;
$raceError = false;
page_attente('Formule 1, saison ' . date('Y')); // cache vide : la page s'affiche avant ses données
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

// Dernière course terminée ; avant la première manche, celle de la saison précédente
if ($season) {
    try {
        $derniere = f1_get_last_race($season['rounds_done'] > 0 ? $season : f1_get_season_overview((int)$season['year'] - 1));
    } catch (Throwable $e) {
        error_log('[F1Tracker] index.php dernière course : ' . $e->getMessage());
        $raceError = true;
    }
}
$prochain = $season && $season['next_index'] !== null ? $season['meetings'][$season['next_index']] : null;

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$h = static fn(?string $texte): string => htmlspecialchars((string)$texte, ENT_QUOTES);
$annee   = (int)($season['year'] ?? date('Y'));
$termine = $season && $season['rounds_total'] > 0 && $season['rounds_done'] >= $season['rounds_total'];
$avancement = '';
if ($season && $season['rounds_total'] > 0) {
    $faites = (int)$season['rounds_done'];
    $avancement = $termine ? 'Saison terminée, ' . $season['rounds_total'] . ' manches courues'
        : $faites . ' ' . ($faites > 1 ? 'manches courues' : 'manche courue') . ' sur ' . $season['rounds_total'];
}
?>

<header class="gp-head">
  <h1 class="display">Formule 1, saison <?= $annee ?></h1>
  <p class="gp-lieu">Résultats, pneus et horaires de chaque Grand Prix.</p>
</header>

<?php if (!$season): ?>
  <?= retry_notice_html('La saison n’a pas pu être chargée depuis OpenF1.', 'index.php') ?>
  <p><a class="text-link" href="calendar_year.php">Choisir une saison</a></p>
<?php endif; ?>

<?php if ($raceError): ?>
  <?= retry_notice_html('La dernière course n’a pas pu être chargée depuis OpenF1.', 'index.php') ?>
<?php elseif ($derniere): ?>
  <?php
    $gp     = $derniere['meeting'];
    $nomGp  = $gp['meeting_label'] ?: 'Grand Prix';
    $debut  = (new DateTime($derniere['date_start']))->setTimezone(new DateTimeZone('Europe/Paris'));
    $anneeGp = (int)$debut->format('Y');
    $urlGp  = 'grandprix.php?meeting_key=' . (int)$gp['meeting_key'] . '&session=' . (int)$derniere['session_key'];
    $ruban  = $derniere['stints'] && $derniere['total'] > 0;
  ?>
  <!-- Podium de la dernière course, avec le ruban de pneus -->
  <section class="session-view" aria-labelledby="titre-course">
    <div class="session-head">
      <h2 id="titre-course">Dernière course, <?= $h($nomGp) ?></h2>
      <p class="meta"><?= $h(format_day_long_fr($debut) . ' ' . $anneeGp . ', ' . $derniere['total'] . ' tours') ?></p>
    </div>
    <table class="res-table res-table--race<?= $ruban ? ' res-table--ruban' : '' ?>">
      <caption class="visually-hidden">Podium, <?= $h($nomGp) ?></caption>
      <thead>
        <tr>
          <th scope="col" class="c-pos"><abbr title="Position">Pos.</abbr></th>
          <th scope="col">Pilote</th>
          <th scope="col" class="c-equipe">Écurie</th>
          <th scope="col" class="c-num<?= $ruban ? '' : ' c-pts' ?>">Écart</th>
          <?php if ($ruban): ?>
            <th scope="col" class="c-ruban"><span class="visually-hidden">Pneus, du tour 1 au tour <?= (int)$derniere['total'] ?></span><?= ribbon_axis_svg($derniere['total']) ?></th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($derniere['rows'] as $r): $relais = $derniere['stints'][$r['driver_number']] ?? []; ?>
          <tr<?= $r['position'] === 1 ? ' class="is-first"' : '' ?><?= $r['team_colour'] ? ' data-team-colour="' . $h($r['team_colour']) . '"' : '' ?>>
            <td class="c-pos"><?= $r['position'] ?? '' ?></td>
            <th scope="row"><?= driver_name_html($r, $anneeGp >= 2023 ? 'driver.php?year=' . $anneeGp . '&number=' . (int)$r['driver_number'] : null) ?></th>
            <td class="c-equipe"><?= $r['team'] !== '' ? $h($r['team']) : absent_html() ?></td>
            <td class="c-num c-temps"><?= $h(format_result_status($r) ?? ($r['position'] === 1 ? format_race_duration($r['duration']) : format_gap($r['gap_to_leader']))) ?></td>
            <?php if ($ruban): ?>
              <td class="c-ruban">
                <?php if ($relais): ?>
                  <?= stint_ribbon_svg($relais, $derniere['total'], $r['status'] === 'dnf' ? $r['laps'] : null) ?>
                  <span class="visually-hidden"><?= $h(stints_text($relais)) ?></span>
                <?php else: ?>
                  <span class="meta">Pneus non fournis par OpenF1</span>
                <?php endif; ?>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="res-pied">
      <?php if ($ruban): ?>
        <?= tyre_legend_html($derniere['stints']) ?>
      <?php else: ?>
        <p><?= $derniere['strategy_error'] ? 'Les pneus n’ont pas pu être chargés depuis OpenF1.' : 'Pneus non fournis par OpenF1 pour cette course.' ?></p>
      <?php endif; ?>
      <a class="btn btn--primary" href="<?= $h($urlGp) ?>">Voir la course</a>
    </div>
  </section>
<?php elseif ($season && $season['rounds_done'] > 0): ?>
  <?= retry_notice_html('OpenF1 n’a pas encore publié les résultats de la dernière course.', 'index.php', 'status') ?>
<?php endif; ?>

<?php if ($prochain): ?>
  <?php
    $nomProchain = $prochain['meeting_label'] ?: 'Grand Prix';
    $dates = ($prochain['weekend_start'] && $prochain['weekend_end'])
        ? format_weekend_range(new DateTime($prochain['weekend_start']), new DateTime($prochain['weekend_end']))
        : 'Dates à venir';
    $plan    = circuit_image_path((string)$prochain['circuit_slug']);
    $drapeau = country_flag_path($prochain['country_code'] ?? null);
  ?>
  <section class="home-next" aria-labelledby="titre-prochain">
    <div class="home-next-text">
      <h2 id="titre-prochain"><?= $prochain['state'] === 'live' ? 'Ce week-end' : 'Prochain Grand Prix' ?>, <?= $h($nomProchain) ?></h2>
      <p class="gp-lieu">
        <?php if ($drapeau): ?>
          <img class="flag" src="<?= $h($drapeau) ?>" alt="<?= $h(country_name_fr($prochain['country_name'])) ?>" width="28" height="21">
        <?php endif; ?>
        <span><?= $h(implode(', ', array_filter([country_name_fr($prochain['circuit']), $dates]))) ?></span>
      </p>
      <a class="btn btn--secondary" href="grandprix.php?meeting_key=<?= (int)$prochain['meeting_key'] ?>">Voir les horaires</a>
    </div>
    <?php if ($plan): ?>
      <img class="home-next-plan" src="<?= $h($plan) ?>" alt="Plan du circuit <?= $h($prochain['circuit']) ?>" width="1080" height="608" loading="lazy">
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($avancement !== ''): ?>
  <section class="home-season" aria-labelledby="titre-saison">
    <div class="session-head">
      <h2 id="titre-saison">Saison <?= $annee ?></h2>
      <p class="meta"><?= $h($avancement) ?></p>
    </div>
    <?= season_strip_html($season['meetings']) ?>
    <p class="home-liens">
      <a class="text-link" href="calendar.php?year=<?= $annee ?>">Voir le calendrier <?= $annee ?></a>
      <?php if ($season['rounds_done'] > 0): ?>
        <a class="text-link" href="championship.php?year=<?= $annee ?>">Voir le championnat <?= $annee ?></a>
      <?php endif; ?>
    </p>
  </section>
<?php endif; ?>

<section class="home-about" aria-labelledby="titre-apropos">
  <h2 id="titre-apropos">À propos</h2>
  <p>
    Projet personnel, sans affiliation avec Formula 1, la FIA, les équipes ou les pilotes.
    Les informations viennent de l’API non officielle OpenF1 et dépendent de la disponibilité de ses données.
    Les heures de France sont données dans le fuseau Europe/Paris.
  </p>
</section>

<?php if ($derniere): ?>
  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>
<?php
require __DIR__ . '/includes/footer.php';
