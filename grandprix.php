<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Détail d’un Grand Prix (grandprix.php)
|--------------------------------------------------------------------------
| - Lit meeting_key depuis l’URL
| - Charge les infos du meeting + les sessions via OpenF1
| - Affiche : infos circuit + plan + programme du week-end
|   groupé par jour (heure locale du circuit et heure de France)
*/

require_once __DIR__ . '/lib/openf1.php';

// ----------------------
// 1) Paramètre d’entrée
// ----------------------
$meetingKey = filter_input(INPUT_GET, 'meeting_key', FILTER_VALIDATE_INT);

if (!$meetingKey) {
    http_response_code(400);
    $pageTitle = 'Grand Prix introuvable – F1 Tracker';
    require __DIR__ . '/includes/header.php';
    echo '<a class="back-link" href="calendar_year.php">' . icon('chevron-left') . 'Calendrier</a>';
    echo '<div class="empty-state"><p>Ce lien ne désigne aucun Grand Prix. Choisissez-en un depuis le calendrier.</p></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ----------------------
// 2) Chargement OpenF1
// ----------------------
$errorMessage = null;
$meeting = null;
$sessions = [];

try {
    // Meeting + sessions triées (heures locale et France calculées par le service)
    $detail = f1_get_meeting($meetingKey);
    if ($detail) {
        $meeting  = $detail['meeting'];
        $sessions = $detail['sessions'];
    }
} catch (Throwable $e) {
    error_log('[F1Tracker] grandprix.php : ' . $e->getMessage());
    $errorMessage = 'Le Grand Prix n’a pas pu être chargé depuis OpenF1. Réessayez dans quelques minutes.';
}

// ----------------------
// 3) Préparation affichage
// ----------------------
$pageTitle = ($meeting['meeting_name'] ?? 'Grand Prix') . ' – F1 Tracker';
require __DIR__ . '/includes/header.php';

$circuit  = (string)($meeting['circuit'] ?? '') ?: 'Circuit inconnu';

$circuitImage = $meeting ? circuit_image_path((string)($meeting['circuit_slug'] ?? slugify($circuit))) : null;

// Plage week-end (heure locale circuit) + saison pour le lien retour
$weekendText = '';
$seasonYear  = null;
if (!empty($meeting['weekend_start']) && !empty($meeting['weekend_end'])) {
    $weekendStart = new DateTime($meeting['weekend_start']);
    $weekendText  = format_weekend_range($weekendStart, new DateTime($meeting['weekend_end']));
    $seasonYear   = (int)$weekendStart->format('Y');
}

// Sessions groupées par jour local du circuit, avec leur état (passée / prochaine)
$now        = time();
$nextMarked = false;
$days       = [];
foreach ($sessions as $session) {
    $localStart = new DateTime($session['local_start']);
    $frStart    = new DateTime($session['paris_start']);
    $endTs      = !empty($session['date_end']) ? strtotime((string)$session['date_end']) : null;
    $startTs    = $frStart->getTimestamp();

    if (!empty($session['is_cancelled'])) {
        $state = 'cancelled'; // jamais « prochaine session »
    } elseif ($endTs !== null && $endTs < $now) {
        $state = 'past';
    } elseif (!$nextMarked) {
        $state      = $startTs <= $now ? 'live' : 'next';
        $nextMarked = true;
    } else {
        $state = 'upcoming';
    }

    $dayKey = $localStart->format('Y-m-d');
    $days[$dayKey]['label'] ??= format_day_long_fr($localStart);
    $days[$dayKey]['sessions'][] = [
        'name'      => (string)($session['session_name'] ?? 'Session'),
        'type'      => (string)($session['session_type'] ?? ''),
        'local'     => $localStart->format('H:i'),
        'fr'        => $frStart->format('H:i'),
        // Jour en France affiché seulement s'il diffère du jour local (ex. Las Vegas, Australie)
        'fr_day'    => $frStart->format('Y-m-d') !== $dayKey ? format_day_short_fr($frStart) : null,
        'state'     => $state,
        'is_race'   => ($session['session_type'] ?? '') === 'Race',
    ];
}

$typeLabels  = ['Practice' => 'Essais libres', 'Qualifying' => 'Qualifications', 'Race' => 'Course'];
$stateLabels = ['live' => 'En cours', 'next' => 'Prochaine session', 'cancelled' => 'Annulée'];

$backHref  = $seasonYear ? 'calendar.php?year=' . $seasonYear : 'calendar_year.php';
$backLabel = $seasonYear ? 'Calendrier ' . $seasonYear : 'Calendrier';
?>

<a class="back-link" href="<?= htmlspecialchars($backHref, ENT_QUOTES) ?>"><?= icon('chevron-left') ?><?= htmlspecialchars($backLabel, ENT_QUOTES) ?></a>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php endif; ?>

<?php if (!$meeting): ?>
  <?php if (!$errorMessage): ?>
    <div class="empty-state">
      <p>Aucun Grand Prix ne correspond à ce lien sur OpenF1. Choisissez-en un depuis le calendrier.</p>
    </div>
  <?php endif; ?>

<?php else: ?>

  <header class="page-head">
    <h1 class="display display--l"><?= htmlspecialchars((string)($meeting['meeting_name'] ?? 'Grand Prix'), ENT_QUOTES) ?></h1>
    <dl class="gp-facts">
      <div><dt>Circuit</dt><dd><?= htmlspecialchars($circuit, ENT_QUOTES) ?></dd></div>
      <?php if ($weekendText): ?>
        <div><dt>Week-end</dt><dd><?= htmlspecialchars($weekendText, ENT_QUOTES) ?></dd></div>
      <?php endif; ?>
    </dl>
  </header>

  <?php if (!empty($meeting['is_cancelled'])): ?>
    <p class="notice" role="status">Ce Grand Prix est annulé. Le programme est conservé pour mémoire.</p>
  <?php endif; ?>

  <div class="gp-layout">

    <!-- Plan du circuit (agrandissable, cf. script/script.js) -->
    <?php if ($circuitImage): ?>
      <figure class="circuit-plate">
        <button type="button" class="circuit-zoom" aria-label="Agrandir le plan du circuit">
          <span class="circuit-zoom-icon" aria-hidden="true"><?= icon('expand') ?></span>
          <img
            src="<?= htmlspecialchars($circuitImage, ENT_QUOTES) ?>"
            alt="Plan du circuit <?= htmlspecialchars($circuit, ENT_QUOTES) ?>"
            class="circuit-img"
            width="1080" height="608"
          >
        </button>
        <figcaption>Plan du circuit <?= htmlspecialchars($circuit, ENT_QUOTES) ?></figcaption>
      </figure>
    <?php else: ?>
      <div class="circuit-plate circuit-plate--empty">
        <p>Plan du circuit non disponible</p>
      </div>
    <?php endif; ?>

    <!-- Programme du week-end -->
    <section class="schedule" aria-labelledby="titre-programme">
      <div class="schedule-head">
        <h2 id="titre-programme">Programme</h2>
        <span><span class="hide-mobile">Heure </span>locale</span>
        <span><span class="hide-mobile">Heure de </span>France</span>
      </div>

      <?php if (empty($days)): ?>
        <p class="schedule-empty">Les sessions de ce Grand Prix ne sont pas encore publiées.</p>
      <?php else: ?>
        <?php foreach ($days as $day): ?>
          <div class="schedule-day">
            <h3><?= htmlspecialchars($day['label'], ENT_QUOTES) ?></h3>
            <ul class="schedule-list">
              <?php foreach ($day['sessions'] as $s): ?>
                <?php
                  $classes = 'schedule-row is-' . $s['state'] . ($s['is_race'] ? ' is-race' : '');
                  $sub = $stateLabels[$s['state']] ?? ($typeLabels[$s['type']] ?? $s['type']);
                ?>
                <li class="<?= htmlspecialchars($classes, ENT_QUOTES) ?>">
                  <span class="schedule-name">
                    <strong><?= htmlspecialchars($s['name'], ENT_QUOTES) ?></strong>
                    <?php if ($sub !== ''): ?>
                      <span><?= htmlspecialchars($sub, ENT_QUOTES) ?></span>
                    <?php endif; ?>
                  </span>
                  <span class="schedule-time">
                    <span class="visually-hidden">Heure locale </span><?= htmlspecialchars($s['local'], ENT_QUOTES) ?>
                  </span>
                  <span class="schedule-time schedule-time--fr">
                    <span class="visually-hidden">Heure de France </span><?= htmlspecialchars($s['fr'], ENT_QUOTES) ?>
                    <?php if ($s['fr_day']): ?>
                      <small><?= htmlspecialchars($s['fr_day'], ENT_QUOTES) ?></small>
                    <?php endif; ?>
                  </span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>

<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
