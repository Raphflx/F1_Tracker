<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Détail d’un Grand Prix (grandprix.php)
|--------------------------------------------------------------------------
| - Lit meeting_key depuis l’URL
| - Charge les infos du meeting + les sessions via OpenF1
| - Affiche : résultats des sessions terminées (essais, qualifications,
|   sprint, course), infos circuit + plan + programme du week-end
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

// Résultats des sessions terminées (n'empêchent pas l'affichage du reste de la page)
$results = [];
$resultsError = false;
if ($meeting) {
    try {
        $results = f1_get_meeting_results($meetingKey, $sessions);
    } catch (Throwable $e) {
        error_log('[F1Tracker] grandprix.php (résultats) : ' . $e->getMessage());
        $resultsError = true;
    }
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

// Au moins une session à venir : l'ajout à l'agenda a un sens
$aVenir = false;
foreach ($days as $day) {
    foreach ($day['sessions'] as $sDay) {
        if (in_array($sDay['state'], ['next', 'live', 'upcoming'], true)) $aVenir = true;
    }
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

<?php if ($results): ?>
    <?php
      // Session ouverte par défaut : la dernière terminée (la course quand le week-end est fini)
      $ouverte = $results[count($results) - 1]['session_key'];
      $gagnant = ['race' => 'Vainqueur', 'qualifying' => 'Pole', 'practice' => 'Meilleur temps'];
      $statuts = ['dnf' => 'Abandon', 'dns' => 'Non partant', 'dsq' => 'Disqualifié'];
    ?>
    <!-- Résultats : une session par bloc dépliable, la plus récente ouverte -->
    <section class="results" aria-labelledby="titre-resultats">
      <div class="results-head">
        <h2 id="titre-resultats" class="results-title">Résultats</h2>
        <?php if ($seasonYear && array_filter($results, static fn($r) => $r['kind'] === 'race')): ?>
          <a class="text-link" href="championship.php?year=<?= (int)$seasonYear ?>&amp;apres=<?= (int)$meetingKey ?>">Championnat après ce Grand Prix</a>
        <?php endif; ?>
      </div>

      <?php foreach ($results as $res): ?>
        <?php $kind = $res['kind']; ?>
        <details class="result-session"<?= $res['session_key'] === $ouverte ? ' open' : '' ?>>
          <summary>
            <span class="rs-name"><?= htmlspecialchars($res['session_name'], ENT_QUOTES) ?></span>
            <?php if ($res['winner']): ?>
              <span class="rs-winner"><?= $gagnant[$kind] ?> : <?= htmlspecialchars($res['winner'], ENT_QUOTES) ?></span>
            <?php endif; ?>
            <?= icon('chevron-right') ?>
          </summary>

          <?php if ($kind === 'race' && $res['session_name'] === 'Race'): ?>
            <!-- Faits marquants : chargés en asynchrone par script/highlights.js (données lourdes côté OpenF1) -->
            <section class="highlights" aria-labelledby="titre-faits-<?= (int)$res['session_key'] ?>"
                     data-highlights data-session-key="<?= (int)$res['session_key'] ?>">
              <h3 id="titre-faits-<?= (int)$res['session_key'] ?>" class="visually-hidden">Faits marquants de la course</h3>
              <dl class="highlights-grid" aria-busy="true">
                <?php foreach (['fastest_lap' => 'Meilleur tour', 'top_speed' => 'Vitesse de pointe', 'fastest_stop' => 'Arrêt le plus rapide', 'overtakes' => 'Dépassements'] as $cle => $libelle): ?>
                  <div class="highlight" data-fait="<?= $cle ?>">
                    <dt><?= $libelle ?></dt>
                    <dd class="hl-value"><span class="skeleton skeleton--line"></span></dd>
                    <dd class="hl-detail"><span class="skeleton skeleton--line"></span></dd>
                  </div>
                <?php endforeach; ?>
              </dl>
              <!-- Échec du chargement (script/highlights.js) : message annoncé + « Réessayer » -->
              <div class="highlights-error">
                <p class="meta" role="status" data-highlights-message></p>
                <button type="button" class="btn btn--secondary btn--small" data-highlights-reessayer hidden>Réessayer</button>
              </div>
              <noscript><p class="meta">Les faits marquants s’affichent avec JavaScript activé.</p></noscript>
            </section>
          <?php endif; ?>

          <div class="results-scroll">
            <table class="results-table results-table--<?= $kind ?>">
              <caption class="visually-hidden">Résultats, <?= htmlspecialchars($res['session_name'], ENT_QUOTES) ?></caption>
              <thead>
                <tr>
                  <th scope="col" class="rt-pos">Pos.</th>
                  <th scope="col">Pilote</th>
                  <th scope="col" class="rt-team">Écurie</th>
                  <?php if ($kind === 'race'): ?>
                    <th scope="col" class="rt-num rt-laps">Tours</th>
                    <th scope="col" class="rt-num">Temps / écart</th>
                    <th scope="col" class="rt-num">Pts</th>
                  <?php elseif ($kind === 'qualifying'): ?>
                    <th scope="col" class="rt-num rt-q">Q1</th>
                    <th scope="col" class="rt-num rt-q">Q2</th>
                    <th scope="col" class="rt-num rt-q">Q3</th>
                    <th scope="col" class="rt-num rt-best">Meilleur</th>
                  <?php else: ?>
                    <th scope="col" class="rt-num">Meilleur tour</th>
                    <th scope="col" class="rt-num rt-gap">Écart</th>
                    <th scope="col" class="rt-num rt-laps">Tours</th>
                  <?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($res['rows'] as $r): ?>
                  <?php
                    $classe = $r['status'] !== 'classified' ? ' class="is-out"' : ($r['position'] === 1 ? ' class="is-first"' : '');
                    if ($r['status'] !== 'classified') {
                        $tempsTexte = $statuts[$r['status']];
                    } elseif ($r['position'] === 1) {
                        $tempsTexte = $kind === 'race' ? format_race_duration($r['duration']) : format_lap_time($r['duration']);
                    } else {
                        $tempsTexte = format_gap($r['gap_to_leader']);
                    }
                  ?>
                  <tr<?= $classe ?><?= $r['team_colour'] ? ' data-team-colour="' . htmlspecialchars($r['team_colour'], ENT_QUOTES) . '"' : '' ?>>
                    <td class="rt-pos"><?= $r['position'] !== null ? (int)$r['position'] : '—' ?></td>
                    <th scope="row" class="rt-driver">
                      <?php if ($seasonYear && $seasonYear >= 2023): ?>
                        <a class="rt-driver-in driver-link" href="driver.php?year=<?= (int)$seasonYear ?>&amp;number=<?= (int)$r['driver_number'] ?>">
                      <?php else: ?>
                        <span class="rt-driver-in">
                      <?php endif; ?>
                        <span class="st-team-bar" aria-hidden="true"></span>
                        <strong><?= htmlspecialchars($r['acronym'], ENT_QUOTES) ?></strong>
                        <span class="rt-name"><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></span>
                      <?= $seasonYear && $seasonYear >= 2023 ? '</a>' : '</span>' ?>
                    </th>
                    <td class="rt-team"><?= htmlspecialchars($r['team'] ?: '—', ENT_QUOTES) ?></td>
                    <?php if ($kind === 'race'): ?>
                      <td class="rt-num rt-laps"><?= $r['laps'] ?? '—' ?></td>
                      <td class="rt-num"><?= htmlspecialchars($tempsTexte, ENT_QUOTES) ?></td>
                      <td class="rt-num rt-points"><?= htmlspecialchars(format_points($r['points'] ?: null), ENT_QUOTES) ?></td>
                    <?php elseif ($kind === 'qualifying'): ?>
                      <?php foreach ($r['q'] as $qi): ?>
                        <td class="rt-num rt-q"><?= htmlspecialchars($qi !== null ? format_lap_time($qi) : '', ENT_QUOTES) ?></td>
                      <?php endforeach; ?>
                      <td class="rt-num rt-best"><?= htmlspecialchars($r['status'] !== 'classified' ? $statuts[$r['status']] : format_lap_time($r['duration']), ENT_QUOTES) ?></td>
                    <?php else: ?>
                      <td class="rt-num"><?= htmlspecialchars($r['status'] !== 'classified' ? $statuts[$r['status']] : format_lap_time($r['duration']), ENT_QUOTES) ?></td>
                      <td class="rt-num rt-gap"><?= htmlspecialchars($r['position'] === 1 || $r['status'] !== 'classified' ? '' : format_gap($r['gap_to_leader']), ENT_QUOTES) ?></td>
                      <td class="rt-num rt-laps"><?= $r['laps'] ?? '—' ?></td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      <?php endforeach; ?>
    </section>
  <?php elseif ($resultsError): ?>
    <p class="notice" role="status">Les résultats n’ont pas pu être chargés depuis OpenF1. Réessayez dans quelques minutes.</p>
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
            width="1080" height="608" fetchpriority="high"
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

      <?php if ($aVenir): ?>
        <!-- Toutes les sessions du week-end dans l'agenda de l'utilisateur (fichier .ics) -->
        <p class="schedule-agenda">
          <a class="btn btn--secondary btn--small" href="api/agenda.php?meeting_key=<?= (int)$meetingKey ?>" download>
            <?= icon('calendar') ?>Ajouter à mon agenda
          </a>
        </p>
      <?php endif; ?>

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

<?php if ($results): ?>
<script src="<?= asset('script/team-colours.js') ?>"></script>
<script src="<?= asset('script/highlights.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
