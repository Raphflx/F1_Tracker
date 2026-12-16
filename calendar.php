<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Calendrier d'une saison
|--------------------------------------------------------------------------
| - Récupère les meetings (GP) de la saison, numérotés et datés par le service
| - Affiche l'avancement de la saison puis la liste des manches
| - Chaque ligne mène vers grandprix.php
*/

require_once __DIR__ . '/lib/openf1.php';

// Année : paramètre GET, année courante par défaut ou si invalide
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
if (!$year || $year < 1950 || $year > 2100) {
    $year = (int)date('Y');
}

$pageTitle = 'Calendrier ' . $year . ' – F1 Tracker';

$errorMessage = null;
$season = ['meetings' => [], 'rounds_total' => 0, 'rounds_done' => 0, 'next_index' => null];

try {
    $season = f1_get_season_overview($year);
} catch (Throwable $e) {
    error_log('[F1Tracker] calendar.php : ' . $e->getMessage());
    $errorMessage = 'Le calendrier n’a pas pu être chargé depuis OpenF1. Réessayez dans quelques minutes.';
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';
$meetings = $season['meetings'];

// Libellé de l'avancement, selon que la saison est à venir, en cours ou terminée
$progressText = '';
if ($season['rounds_total'] > 0) {
    if ($season['rounds_done'] === 0) {
        $progressText = $season['rounds_total'] . ' manches au programme';
    } elseif ($season['rounds_done'] >= $season['rounds_total']) {
        $progressText = 'Saison terminée, ' . $season['rounds_total'] . ' manches courues';
    } else {
        $progressText = $season['rounds_done'] . ' manches courues sur ' . $season['rounds_total'];
    }
}

$stateLabels = ['past' => 'Terminé', 'live' => 'En cours', 'next' => 'Prochain', 'upcoming' => '', 'cancelled' => 'Annulé'];
?>

<a class="back-link" href="calendar_year.php"><?= icon('chevron-left') ?>Toutes les saisons</a>

<header class="page-head">
  <h1 class="display display--l">Calendrier <?= (int)$year ?></h1>
  <p class="lead">Les horaires sont affichés en heure locale du circuit. Ouvrez un Grand Prix pour voir chaque session en heure de France.</p>
  <p><a class="text-link" href="championship.php?year=<?= (int)$year ?>">Classements du championnat <?= (int)$year ?></a></p>

  <?php if ($season['rounds_total'] > 0): ?>
    <?php
      // Abonnement : l'agenda récupère les mises à jour (horaires déplacés, annulations)
      $fluxSaison  = site_url('api/agenda.php?year=' . (int)$year);
      $fluxCourses = site_url('api/agenda.php?year=' . (int)$year . '&type=courses');
      $webcal = static fn(string $url): string => preg_replace('#^https?://#', 'webcal://', $url);
    ?>
    <details class="agenda">
      <summary><?= icon('calendar') ?>Ajouter la saison à mon agenda</summary>
      <div class="agenda-body">
        <p class="meta">Abonnez-vous : les horaires s’affichent dans le fuseau de votre appareil et se mettent à jour si une session est déplacée ou annulée.</p>
        <div class="actions">
          <a class="btn btn--primary btn--small" href="<?= htmlspecialchars($webcal($fluxSaison), ENT_QUOTES) ?>">Toutes les sessions</a>
          <a class="btn btn--secondary btn--small" href="<?= htmlspecialchars($webcal($fluxCourses), ENT_QUOTES) ?>">Courses et sprints seulement</a>
        </div>
        <div class="agenda-url">
          <label for="agenda-adresse">Google Agenda ou autre : ajoutez un agenda « à partir de l’URL » avec cette adresse</label>
          <div class="agenda-url-champ">
            <input type="text" id="agenda-adresse" readonly spellcheck="false" autocomplete="off" translate="no"
                   value="<?= htmlspecialchars($fluxSaison, ENT_QUOTES) ?>">
            <!-- Affiché par script/copier.js (inutile sans JS : l'adresse se sélectionne à la main) -->
            <button type="button" class="btn btn--secondary btn--small" data-copier="agenda-adresse" hidden>Copier l’adresse</button>
          </div>
          <p class="visually-hidden" role="status" data-copier-etat></p>
        </div>
      </div>
    </details>
  <?php endif; ?>
</header>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php endif; ?>

<?php if ($season['rounds_total'] > 0): ?>
  <div class="season-summary">
    <ol class="season-strip" aria-hidden="true">
      <?php foreach ($meetings as $m): ?>
        <?php if ($m['round'] === null) continue; ?>
        <li class="is-<?= htmlspecialchars($m['state'], ENT_QUOTES) ?>"
            title="<?= (int)$m['round'] ?>. <?= htmlspecialchars((string)($m['meeting_name'] ?? ''), ENT_QUOTES) ?>"></li>
      <?php endforeach; ?>
    </ol>
    <p class="season-strip-caption"><span><?= htmlspecialchars($progressText, ENT_QUOTES) ?></span></p>
  </div>
<?php endif; ?>

<?php if (empty($meetings)): ?>
  <?php if (!$errorMessage): ?>
    <div class="empty-state">
      <p>Aucun Grand Prix publié pour <?= (int)$year ?> sur OpenF1. <a href="calendar_year.php">Choisir une autre saison</a></p>
    </div>
  <?php endif; ?>
<?php else: ?>
  <ol class="calendar-list" aria-label="Grands Prix <?= (int)$year ?>">
    <?php foreach ($meetings as $meeting): ?>
      <?php
        $circuit = $meeting['circuit'] !== '' ? $meeting['circuit'] : 'Circuit inconnu';
        $country = $meeting['country_name'] !== '' ? $meeting['country_name'] : 'Pays inconnu';
        $name    = (string)($meeting['meeting_name'] ?? '') ?: $country;

        // Plage du week-end (heure locale circuit)
        $weekendText = ($meeting['weekend_start'] && $meeting['weekend_end'])
            ? format_weekend_range(new DateTime($meeting['weekend_start']), new DateTime($meeting['weekend_end']))
            : 'Dates à venir';

        // Lien propre (slug) + meeting_key
        $slug = slugify($country . '-' . $circuit);
        $href = 'grandprix.php?meeting_key=' . urlencode((string)$meeting['meeting_key']) . '&slug=' . urlencode($slug);

        $flagPath = country_flag_path($meeting['country_code'] ?? null);
        $state    = $meeting['state'];
      ?>
      <li>
        <a class="calendar-row is-<?= htmlspecialchars($state, ENT_QUOTES) ?>" href="<?= htmlspecialchars($href, ENT_QUOTES) ?>"
           <?= $state === 'next' || $state === 'live' ? 'aria-current="date"' : '' ?>>
          <?php if ($state === 'cancelled'): ?>
            <span class="calendar-round calendar-round--testing" aria-hidden="true">—</span>
          <?php elseif ($meeting['round'] === null): ?>
            <span class="calendar-round calendar-round--testing">Essais</span>
          <?php else: ?>
            <span class="calendar-round"><span class="visually-hidden">Manche </span><?= (int)$meeting['round'] ?></span>
          <?php endif; ?>

          <?php if ($flagPath): ?>
            <img class="flag" src="<?= htmlspecialchars($flagPath, ENT_QUOTES) ?>" alt="<?= htmlspecialchars($country, ENT_QUOTES) ?>" width="28" height="28" loading="lazy">
          <?php else: ?>
            <span class="flag flag--empty"><span class="visually-hidden"><?= htmlspecialchars($country, ENT_QUOTES) ?></span></span>
          <?php endif; ?>

          <span class="calendar-name">
            <strong><?= htmlspecialchars($name, ENT_QUOTES) ?></strong>
          </span>
          <span class="calendar-dates"><?= htmlspecialchars($weekendText, ENT_QUOTES) ?></span>
          <span class="calendar-state"><?= htmlspecialchars($stateLabels[$state] ?? '', ENT_QUOTES) ?></span>
        </a>
      </li>
    <?php endforeach; ?>
  </ol>
<?php endif; ?>

<?php if ($season['rounds_total'] > 0): ?>
  <script src="<?= asset('script/copier.js') ?>"></script>
<?php endif; ?>
<?php
require __DIR__ . '/includes/footer.php';
