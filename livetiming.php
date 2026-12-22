<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Live timing
|--------------------------------------------------------------------------
| - Détermine une "session focus" (live > upcoming > dernière)
| - Affiche la session (GP + nom + horaires) et un compte à rebours en direct
| - Affiche l'état de piste (clair / drapeau jaune / safety car / drapeau rouge)
| - Affiche les tours (xx / yy si dispo) et la météo (piste, air, humidité, vent)
*/

require_once __DIR__ . '/lib/openf1.php';

date_default_timezone_set('Europe/Paris');

// Mode démo (?demo=1|live|upcoming|finished) : données simulées, pour tester sans GP réel
$demoPhase     = demo_phase_from_query();
$demoOverrides = $demoPhase ? demo_overrides_from_query() : [];
f1_set_demo_phase($demoPhase, $demoOverrides);

$pageTitle = ($demoPhase ? 'Démo – ' : '') . 'Live timing – F1 Tracker';
$pageNoIndex = $demoPhase !== null; // la démo n'a pas à apparaître sur Google

// ---------------------------------------------------------
// 1) Session focus de la saison en cours (+ meeting + statut)
// ---------------------------------------------------------
$errorMessage = null;
$focus = null;

// Navigation saison > Grand Prix > session (hors démo) : paramètres validés
$choixAnnee   = $demoPhase ? null : filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => 2100]]);
$choixGp      = $demoPhase ? null : filter_input(INPUT_GET, 'meeting_key', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$choixSession = $demoPhase ? null : filter_input(INPUT_GET, 'session_key', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$picker = null;

page_attente('Live timing'); // cache vide : la page s'affiche avant ses données
try {
    $sessionChoisie = f1_resolve_session_choice(
        is_int($choixAnnee) ? $choixAnnee : null,
        is_int($choixGp) ? $choixGp : null,
        is_int($choixSession) ? $choixSession : null
    );
    $focus = f1_get_livetiming_focus((int)date('Y'), $sessionChoisie);
    if ($focus && $focus['status'] === null) {
        $errorMessage = 'Impossible de charger les données temps réel. Veuillez réessayer plus tard.';
    }
} catch (Throwable $e) {
    error_log('[F1Tracker] livetiming.php : ' . $e->getMessage());
    $errorMessage = 'Impossible de charger les sessions. Veuillez réessayer plus tard.';
}

// Listes de la navigation en cascade (la session affichée est présélectionnée)
if (!$demoPhase && !empty($focus['session']['meeting_key'])) {
    try {
        $picker = f1_get_session_picker((int)$focus['session']['year'], (int)$focus['session']['meeting_key']);
    } catch (Throwable $e) {
        error_log('[F1Tracker] livetiming.php (navigation) : ' . $e->getMessage());
    }
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';
$focusSession = $focus['session'] ?? null;
$meeting      = $focus['meeting'] ?? null;
$status       = $focus['status']  ?? [];

// ---------------------------------------------------------
// 2) Préparation affichage bandeau
// ---------------------------------------------------------
$bannerTitle = meeting_name_fr($meeting['meeting_name'] ?? null) ?: null;

$sessionName = session_name_fr($focusSession['session_name'] ?? null) ?: null;
$sessionType = $focusSession['session_type'] ?? null;
$phase       = $focusSession['phase'] ?? 'finished';

$startParis = !empty($focusSession['date_start']) ? new DateTime($focusSession['date_start']) : null;
$endParis   = !empty($focusSession['date_end'])   ? new DateTime($focusSession['date_end'])   : null;

// Météo
$fmt = static fn(?int $v, string $unit): string => $v !== null ? $v . $unit : '—';
$trackTempText = $fmt($status['track_temp'] ?? null, ' °C');
$airTempText   = $fmt($status['air_temp']   ?? null, ' °C');
$humidityText  = $fmt($status['humidity']   ?? null, ' %');
$windText      = $fmt($status['wind_speed'] ?? null, ' km/h');

// Tours + statut piste
$trackStatusLabel = $status['track_status']       ?? 'Clair';
$trackStatusClass = $status['track_status_class'] ?? 'track-status--green';
if (!in_array($trackStatusClass, ['track-status--green', 'track-status--yellow', 'track-status--red'], true)) {
    $trackStatusClass = 'track-status--green';
}
$currentLap = $status['current_lap'] ?? null;
$totalLaps  = $status['total_laps']  ?? null;
$lapsText   = ($currentLap ? (string)$currentLap : '—') . ' / ' . ($totalLaps ? (string)$totalLaps : '—');

// Libellés de phase affichés avant que le JS prenne le relais
$phaseLabels = ['live' => 'En direct', 'upcoming' => 'À venir', 'finished' => 'Terminée'];
$typeLabels  = ['Practice' => 'Essais libres', 'Qualifying' => 'Qualifications', 'Race' => 'Course'];
?>

<?php if ($demoPhase): ?>
  <!-- Bandeau + réglage du mode démo (formulaire GET, aucun JS) -->
  <section class="demo-bar" aria-labelledby="demo-title">
    <div class="demo-bar-head">
      <p id="demo-title">
        <strong>Mode démo, données fictives.</strong>
        Une session simulée pour essayer le live timing sans Grand Prix en cours.
      </p>
      <a class="text-link" href="livetiming.php">Quitter la démo</a>
    </div>

    <details>
      <summary>
        <?= icon('chevron-right') ?>Régler la simulation
        <?php if ($demoOverrides): ?>
          <span class="meta">(<?= count($demoOverrides) ?> <?= count($demoOverrides) > 1 ? 'valeurs forcées' : 'valeur forcée' ?>)</span>
        <?php endif; ?>
      </summary>

      <form class="demo-form" method="get" action="livetiming.php">
        <label>
          Phase
          <select name="demo">
            <?php foreach (['upcoming' => 'À venir', 'live' => 'En cours', 'finished' => 'Terminée'] as $value => $label): ?>
              <option value="<?= $value ?>"<?= $demoPhase === $value ? ' selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>
          État de piste
          <select name="piste">
            <?php foreach (['' => 'Automatique', 'vert' => 'Clair', 'jaune' => 'Drapeau jaune', 'sc' => 'Safety Car', 'rouge' => 'Drapeau rouge'] as $value => $label): ?>
              <option value="<?= $value ?>"<?= ($demoOverrides['piste'] ?? '') === $value ? ' selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php foreach (['temp_piste' => 'Piste (°C)', 'temp_air' => 'Air (°C)', 'humidite' => 'Humidité (%)', 'vent' => 'Vent (km/h)', 'tour' => 'Tour'] as $name => $label): ?>
          <?php [$min, $max] = DEMO_NUMERIC_OVERRIDES[$name]; ?>
          <label>
            <?= $label ?>
            <input type="number" name="<?= $name ?>" min="<?= $min ?>" max="<?= $max ?>" step="1" inputmode="numeric"
                   placeholder="Auto" value="<?= isset($demoOverrides[$name]) ? (int)$demoOverrides[$name] : '' ?>">
          </label>
        <?php endforeach; ?>

        <div class="demo-form-actions">
          <button type="submit" class="btn btn--primary btn--small">Appliquer</button>
          <a class="btn btn--secondary btn--small" href="livetiming.php?demo=<?= $demoPhase ?>">Réinitialiser</a>
        </div>
      </form>
    </details>
  </section>
<?php endif; ?>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php endif; ?>

<?php if ($picker): ?>
  <!-- Navigation en cascade : saison > Grand Prix > session (script/session-picker.js
       recharge les listes suivantes ; sans JS, le bouton suffit) -->
  <form class="session-picker" id="choix-session" method="get" action="livetiming.php" data-session-picker>
    <label>
      Saison
      <select name="year" data-picker="year">
        <?php foreach ($picker['years'] as $y): ?>
          <option value="<?= (int)$y ?>"<?= (int)$y === (int)$focusSession['year'] ? ' selected' : '' ?>><?= (int)$y ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>
      Grand Prix
      <select name="meeting_key" data-picker="meeting">
        <?php foreach ($picker['meetings'] as $m): ?>
          <option value="<?= (int)$m['meeting_key'] ?>"<?= (int)$m['meeting_key'] === (int)$focusSession['meeting_key'] ? ' selected' : '' ?>><?= htmlspecialchars($m['meeting_label'], ENT_QUOTES) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>
      Session
      <select name="session_key" data-picker="session">
        <?php foreach ($picker['sessions'] as $ps): ?>
          <option value="<?= (int)$ps['session_key'] ?>"<?= (int)$ps['session_key'] === (int)$focusSession['session_key'] ? ' selected' : '' ?><?= $ps['is_cancelled'] ? ' disabled' : '' ?>>
            <?= htmlspecialchars($ps['session_label'] . ', ' . format_day_short_fr(new DateTime($ps['paris_start'])) . ($ps['is_cancelled'] ? ' (annulée)' : ''), ENT_QUOTES) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit" class="btn btn--secondary">Afficher</button>
    <!-- Erreur de chargement des listes (script/session-picker.js) : zone annoncée, vide sans erreur -->
    <p class="picker-erreur" role="status" data-picker-erreur></p>
  </form>
<?php endif; ?>

<!-- Session suivie -->
<header class="live-head">
  <p class="live-gp"><?= htmlspecialchars($bannerTitle ?: 'Aucune session détectée', ENT_QUOTES) ?></p>
  <h1 class="display">
    <?= htmlspecialchars($sessionName ?: 'Live timing', ENT_QUOTES) ?>
  </h1>
  <p class="live-dates">
    <?php if ($startParis && $endParis): ?>
      <?php if ($sessionType && isset($typeLabels[$sessionType]) && $typeLabels[$sessionType] !== $sessionName): ?>
        <?= htmlspecialchars($typeLabels[$sessionType], ENT_QUOTES) ?>,
      <?php endif; ?>
      <?= htmlspecialchars(format_date_fr($startParis), ENT_QUOTES) ?> à <?= htmlspecialchars($endParis->format('H:i'), ENT_QUOTES) ?>, heure de France
    <?php else: ?>
      Horaires indisponibles
    <?php endif; ?>
  </p>
</header>

<div class="live-grid">
  <!-- Compte à rebours (mis à jour chaque seconde par script/countdown.js) -->
  <section
    id="livetiming-countdown"
    class="panel countdown"
    aria-label="Compte à rebours de la session"
    data-phase="<?= htmlspecialchars($phase, ENT_QUOTES) ?>"
    data-start="<?= $startParis ? (string)$startParis->getTimestamp() : '0' ?>"
    data-end="<?= $endParis ? (string)$endParis->getTimestamp() : '0' ?>"
    data-session-key="<?= $focusSession ? (int)$focusSession['session_key'] : '0' ?>"
    data-demo="<?= $demoPhase ? htmlspecialchars(demo_query_string($demoPhase, $demoOverrides), ENT_QUOTES) : '' ?>"
  >
    <p class="countdown-phase" data-countdown-phase data-phase="<?= htmlspecialchars($phase, ENT_QUOTES) ?>">
      <span data-countdown-phase-text><?= htmlspecialchars($phaseLabels[$phase] ?? '', ENT_QUOTES) ?></span>
    </p>
    <div class="countdown-body">
      <p class="panel-label skeleton skeleton--line" data-countdown-label></p>
      <p class="countdown-value countdown-value--text skeleton" data-countdown-value role="timer" aria-live="off" aria-busy="true"><span class="visually-hidden">Chargement</span></p>
    </div>
  </section>

  <!-- État de piste : le panneau prend la couleur du drapeau -->
  <section id="lt-flag-panel" class="panel flag-panel <?= htmlspecialchars($trackStatusClass, ENT_QUOTES) ?>" aria-label="État de piste">
    <p class="panel-label">État de piste</p>
    <p class="flag-panel-value" id="lt-track-status" aria-live="polite"><?= htmlspecialchars($trackStatusLabel, ENT_QUOTES) ?></p>
  </section>
</div>

<!-- Tours et météo (mis à jour toutes les 30 s par script/livetiming.js) -->
<dl class="metrics">
  <div class="metric metric--laps">
    <dt>Tours</dt>
    <dd id="lt-laps"><?= htmlspecialchars($lapsText, ENT_QUOTES) ?></dd>
    <!-- Barre dans un 2e <dd> : un <dl> n'accepte que dt/dd (et le texte du 1er est réécrit par livetiming.js) -->
    <dd class="metric-bar"><progress id="lt-laps-bar" class="laps-bar" max="<?= (int)($totalLaps ?: 1) ?>" value="<?= (int)($currentLap ?: 0) ?>" aria-label="Avancement de la session"></progress></dd>
  </div>
  <div class="metric">
    <dt>Piste</dt>
    <dd id="lt-track-temp"><?= htmlspecialchars($trackTempText, ENT_QUOTES) ?></dd>
  </div>
  <div class="metric">
    <dt>Air</dt>
    <dd id="lt-air-temp"><?= htmlspecialchars($airTempText, ENT_QUOTES) ?></dd>
  </div>
  <div class="metric">
    <dt>Humidité</dt>
    <dd id="lt-humidity"><?= htmlspecialchars($humidityText, ENT_QUOTES) ?></dd>
  </div>
  <div class="metric">
    <dt>Vent</dt>
    <dd id="lt-wind"><?= htmlspecialchars($windText, ENT_QUOTES) ?></dd>
  </div>
</dl>

<?php if ($demoPhase && $focusSession): ?>
  <!-- Classement simulé (script/classement.js) : vue essentielle, détails au toucher d'une ligne -->
  <section class="standings-panel" aria-labelledby="titre-classement"
           data-classification
           data-session-key="<?= (int)$focusSession['session_key'] ?>"
           data-demo="<?= htmlspecialchars(demo_query_string($demoPhase, $demoOverrides), ENT_QUOTES) ?>"
           data-poll="<?= $phase === 'finished' ? '0' : '1' ?>">
    <div class="standings-head">
      <h2 id="titre-classement">Classement</h2>
      <p class="meta">Simulé, pilotes et écuries fictifs</p>
    </div>
    <div class="standings-cols" aria-hidden="true">
      <span>Pos.</span><span>Pilote</span><span>Écart</span><span>Pneu</span>
    </div>
    <ol class="standings" aria-busy="true">
      <?php for ($i = 0; $i < 10; $i++): ?>
        <li class="standing standing--skeleton" aria-hidden="true"><span class="skeleton skeleton--line"></span></li>
      <?php endfor; ?>
    </ol>
    <p class="standings-hint meta">Touchez une ligne pour voir les tours, les secteurs et les relais.</p>
    <p class="standings-error" role="status" hidden></p>
  </section>
<?php endif; ?>

<?php if ($phase !== 'finished' && $focusSession): ?>
  <!-- Actions fréquentes : en bas d'écran sur mobile (barre collante au-dessus des onglets).
       « Actualiser » est affiché par script/livetiming.js, inutile sans JS. -->
  <div class="live-actions">
    <button type="button" class="btn btn--primary" data-refresh hidden><?= icon('refresh') ?>Actualiser</button>
    <?php if ($picker): ?>
      <a class="btn btn--secondary" href="#choix-session"><?= icon('list') ?>Autre session</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- Rempli par script/livetiming.js si OpenF1 ne répond plus (données de secours) -->
<p class="live-stale" id="lt-stale" role="status" hidden></p>

<?php if (!$demoPhase && $phase !== 'live'): ?>
  <p class="live-note">
    Pas de session en cours. <a href="livetiming.php?demo=1" rel="nofollow">Essayer le live timing avec une session simulée</a>
  </p>
<?php endif; ?>

<script src="<?= asset('script/countdown.js') ?>"></script>
<?php if ($picker): ?>
<script src="<?= asset('script/session-picker.js') ?>"></script>
<?php endif; ?>
<?php if ($demoPhase && $focusSession): ?>
<script src="<?= asset('script/team-colours.js') ?>"></script>
<script src="<?= asset('script/classement.js') ?>"></script>
<?php endif; ?>
<?php if ($phase !== 'finished' && $focusSession): ?>
<script src="<?= asset('script/livetiming.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
