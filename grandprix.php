<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Détail d’un Grand Prix (grandprix.php)
|--------------------------------------------------------------------------
| - Lit meeting_key depuis l’URL
| - Charge les infos du meeting + les sessions via OpenF1
| - Une session à la fois (?session=, onglets) : résultats, ruban de pneus et
|   grille d'une course, puis plan du circuit et programme du week-end
|   (heure locale du circuit et heure de France)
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
$meeting  = null;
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
    $errorMessage = 'Le Grand Prix n’a pas pu être chargé depuis OpenF1.';
}

// État de chaque session (terminée, en cours, prochaine, à venir, annulée)
$now        = time();
$nextMarked = false;
$etats      = [];
foreach ($sessions as $s) {
    $cle = (int)$s['session_key'];
    $fin = !empty($s['date_end']) ? strtotime((string)$s['date_end']) : null;
    if (!empty($s['is_cancelled'])) {
        $etats[$cle] = 'cancelled'; // jamais « prochaine session »
    } elseif ($fin !== null && $fin < $now) {
        $etats[$cle] = 'past';
    } elseif (!$nextMarked) {
        $etats[$cle] = strtotime((string)$s['date_start']) <= $now ? 'live' : 'next';
        $nextMarked  = true;
    } else {
        $etats[$cle] = 'upcoming';
    }
}

// Session affichée : ?session= si elle fait partie du week-end, sinon la dernière terminée,
// sinon la prochaine
$sessionKey = filter_input(INPUT_GET, 'session', FILTER_VALIDATE_INT);
if (!$sessionKey || !isset($etats[$sessionKey])) {
    $terminees  = array_keys($etats, 'past', true);
    $sessionKey = $terminees ? end($terminees) : (array_keys(array_filter($etats, static fn($e) => $e === 'next' || $e === 'live'))[0] ?? null);
}
$session = null;
foreach ($sessions as $s) {
    if ((int)$s['session_key'] === $sessionKey) $session = $s;
}
$etat = $session ? $etats[$sessionKey] : null;

// Résultats, puis grille et pneus d'une course (un échec n'empêche pas le reste de la page)
$res = null;
$resultsError = $strategyError = false;
$strategie = ['grid' => [], 'stints' => []];
if ($etat === 'past') {
    try {
        foreach (f1_get_meeting_results($meetingKey, $sessions, $session['session_type'] === 'Race' ? $sessionKey : null) as $r) {
            if ($r['session_key'] === $sessionKey) $res = $r;
        }
    } catch (Throwable $e) {
        error_log('[F1Tracker] grandprix.php résultats : ' . $e->getMessage());
        $resultsError = true;
    }
    if ($res && $res['kind'] === 'race') {
        try {
            $strategie = f1_get_race_strategy($meetingKey, $sessionKey, $sessions);
        } catch (Throwable $e) {
            error_log('[F1Tracker] grandprix.php grille et pneus : ' . $e->getMessage());
            $strategyError = true;
        }
    }
}

// ----------------------
// 3) Préparation affichage
// ----------------------
$h = static fn(?string $texte): string => htmlspecialchars((string)$texte, ENT_QUOTES);

$nomGp      = meeting_name_fr($meeting['meeting_name'] ?? null) ?: 'Grand Prix';
$nomSession = session_name_fr($session['session_name'] ?? null);
$pageTitle  = ($nomSession !== '' ? $nomSession . ', ' : '') . $nomGp . ' – F1 Tracker';
require __DIR__ . '/includes/header.php';

$circuit      = country_name_fr($meeting['circuit'] ?? null) ?: 'Circuit inconnu';
$circuitImage = $meeting ? circuit_image_path((string)($meeting['circuit_slug'] ?? slugify($circuit))) : null;
$drapeau      = country_flag_path($meeting['country_code'] ?? null);

// Plage week-end (heure locale circuit) + saison pour le lien retour
$weekendText = '';
$seasonYear  = null;
if (!empty($meeting['weekend_start']) && !empty($meeting['weekend_end'])) {
    $weekendStart = new DateTime($meeting['weekend_start']);
    $weekendText  = format_weekend_range($weekendStart, new DateTime($meeting['weekend_end']));
    $seasonYear   = (int)$weekendStart->format('Y');
}

// Programme : sessions groupées par jour local du circuit
$days   = [];
$aVenir = false; // au moins une session à venir : l'ajout à l'agenda a un sens
foreach ($sessions as $s) {
    $localStart = new DateTime($s['local_start']);
    $frStart    = new DateTime($s['paris_start']);
    $etatS      = $etats[(int)$s['session_key']];
    $aVenir     = $aVenir || in_array($etatS, ['next', 'live', 'upcoming'], true);

    $dayKey = $localStart->format('Y-m-d');
    $days[$dayKey]['label'] ??= format_day_long_fr($localStart);
    $days[$dayKey]['sessions'][] = [
        'name'    => session_name_fr($s['session_name']) ?: 'Session',
        'local'   => $localStart->format('H:i'),
        'fr'      => $frStart->format('H:i'),
        // Jour en France affiché seulement s'il diffère du jour local (ex. Las Vegas, Australie)
        'fr_day'  => $frStart->format('Y-m-d') !== $dayKey ? format_day_short_fr($frStart) : null,
        'state'   => $etatS,
        'is_race' => ($s['session_type'] ?? '') === 'Race',
    ];
}

$stateLabels = ['live' => 'En cours', 'next' => 'Prochaine session', 'cancelled' => 'Annulée'];

$backHref  = $seasonYear ? 'calendar.php?year=' . $seasonYear : 'calendar_year.php';
$backLabel = $seasonYear ? 'Calendrier ' . $seasonYear : 'Calendrier';
$urlSession = static fn(int $cle): string => 'grandprix.php?meeting_key=' . (int)$meetingKey . '&amp;session=' . $cle;
$urlIci     = $sessionKey ? $urlSession($sessionKey) : 'grandprix.php?meeting_key=' . (int)$meetingKey;
$absent     = '<span class="is-absent"><span aria-hidden="true">—</span><span class="visually-hidden">Donnée absente</span></span>';

// Date de la session, à l'heure de Paris : « dimanche 11 oct., 14:00 »
$quand = '';
if ($session) {
    $debutParis = new DateTime($session['paris_start']);
    $quand = format_day_long_fr($debutParis) . ', ' . $debutParis->format('H:i') . ', heure de Paris';
}
?>

<a class="back-link" href="<?= $h($backHref) ?>"><?= icon('chevron-left') ?><?= $h($backLabel) ?></a>

<?php if ($errorMessage): ?>
  <div class="notice notice--action" role="alert">
    <p><?= $h($errorMessage) ?></p>
    <a class="btn btn--secondary btn--small" href="<?= $urlIci ?>">Réessayer</a>
  </div>
<?php endif; ?>

<?php if (!$meeting): ?>
  <?php if (!$errorMessage): ?>
    <div class="empty-state">
      <p>Aucun Grand Prix ne correspond à ce lien sur OpenF1. Choisissez-en un depuis le calendrier.</p>
    </div>
  <?php endif; ?>

<?php else: ?>

  <header class="gp-head">
    <h1 class="display"><?= $h($nomGp) ?></h1>
    <p class="gp-lieu">
      <?php if ($drapeau): ?>
        <img class="flag" src="<?= $h($drapeau) ?>" alt="<?= $h(country_name_fr($meeting['country_name'] ?? null)) ?>" width="28" height="21">
      <?php endif; ?>
      <span><?= $h($circuit) ?><?= $weekendText !== '' ? ', ' . $h($weekendText) : '' ?></span>
    </p>
  </header>

  <?php if (!empty($meeting['is_cancelled'])): ?>
    <p class="notice" role="status">Ce Grand Prix est annulé. Le programme est conservé pour mémoire.</p>

  <?php elseif ($session): ?>
    <!-- Onglets : une adresse par session (partage, retour et rechargement rendent la même) -->
    <nav class="session-tabs" aria-label="Sessions du week-end">
      <ul>
        <?php foreach ($sessions as $s): ?>
          <?php
            $cle    = (int)$s['session_key'];
            $long   = session_name_fr($s['session_name']) ?: 'Session';
            $court  = session_name_fr($s['session_name'], true) ?: 'Session';
            $classe = match ($etats[$cle]) { 'past' => '', 'cancelled' => ' class="is-cancelled"', default => ' class="is-upcoming"' };
            $suite  = match ($etats[$cle]) { 'past' => '', 'cancelled' => ', annulée', 'live' => ', en cours', default => ', à venir' };
          ?>
          <li>
            <a href="<?= $urlSession($cle) ?>"<?= $classe ?><?= $cle === $sessionKey ? ' aria-current="page"' : '' ?>>
              <span class="tab-long"><?= $h($long) ?></span><span class="tab-court" aria-hidden="true"><?= $h($court) ?></span><?php if ($suite !== ''): ?><span class="visually-hidden"><?= $suite ?></span><?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <section class="session-view" aria-labelledby="titre-session">
      <?php
        $rows     = $res['rows'] ?? [];
        $kind     = $res['kind'] ?? null;
        $total    = $kind === 'race' ? (int)max(array_map(static fn($r) => (int)$r['laps'], $rows)) : 0;
        $ruban    = $kind === 'race' && $total > 0 && $strategie['stints'];
        $grille   = $strategie['grid'];
        $liens    = $seasonYear && $seasonYear >= 2023; // fiches pilotes disponibles depuis 2023
        $faits    = array_filter([$quand, $total > 0 ? $total . ' tours' : '']);
      ?>
      <div class="session-head">
        <h2 id="titre-session"><?= $h($nomSession ?: 'Session') ?></h2>
        <p class="meta"><?= $h(implode(', ', $faits)) ?></p>
      </div>

      <?php if ($resultsError): ?>
        <div class="notice notice--action" role="alert">
          <p>Les résultats n’ont pas pu être chargés depuis OpenF1.</p>
          <a class="btn btn--secondary btn--small" href="<?= $urlIci ?>">Réessayer</a>
        </div>

      <?php elseif ($etat === 'cancelled'): ?>
        <p class="empty-state">Cette session a été annulée. Les autres sessions du week-end restent accessibles ci-dessus.</p>

      <?php elseif ($etat !== 'past'): ?>
        <?php
          $debut = format_day_long_fr($debutParis) . ' à ' . $debutParis->format('H:i') . ' (heure de Paris)';
          $sujet = match ($session['session_type']) {
              'Qualifying' => 'Les ' . mb_strtolower($nomSession) . ' ont lieu ',
              'Race'       => $session['session_name'] === 'Sprint' ? 'Le sprint a lieu ' : 'La course a lieu ',
              default      => str_starts_with((string)$session['session_name'], 'Practice') ? 'Les ' . mb_strtolower($nomSession) . ' ont lieu ' : 'Cette session a lieu ',
          };
        ?>
        <p class="empty-state">
          <?= $etat === 'live' ? 'Session en cours. Les résultats s’affichent ici une fois publiés par OpenF1.' : $h($sujet . $debut) . '. Les résultats s’afficheront ici.' ?>
        </p>

      <?php elseif (!$res): ?>
        <div class="notice notice--action" role="status">
          <p>OpenF1 n’a pas encore publié les résultats de cette session.</p>
          <a class="btn btn--secondary btn--small" href="<?= $urlIci ?>">Réessayer</a>
        </div>

      <?php else: ?>
        <?php if ($strategyError): ?>
          <div class="notice notice--action" role="status">
            <p>La grille de départ et les pneus n’ont pas pu être chargés depuis OpenF1.</p>
            <a class="btn btn--secondary btn--small" href="<?= $urlIci ?>">Réessayer</a>
          </div>
        <?php endif; ?>

        <table class="res-table res-table--<?= $kind ?><?= $ruban ? ' res-table--ruban' : '' ?>">
          <caption class="visually-hidden">Résultats, <?= $h($nomSession) ?>, <?= $h($nomGp) ?></caption>
          <thead>
            <tr>
              <th scope="col" class="c-pos"><abbr title="Position">Pos.</abbr></th>
              <?php if ($grille): ?>
                <th scope="col" class="c-grille"><span class="tab-long">Grille</span><span class="tab-court" aria-hidden="true">+/−</span></th>
              <?php endif; ?>
              <th scope="col">Pilote</th>
              <th scope="col" class="c-equipe">Écurie</th>
              <?php if ($kind === 'race'): ?>
                <th scope="col" class="c-num">Écart</th>
                <?php if ($ruban): ?>
                  <th scope="col" class="c-ruban"><span class="visually-hidden">Pneus, du tour 1 au tour <?= $total ?></span><?= ribbon_axis_svg($total) ?></th>
                <?php endif; ?>
                <th scope="col" class="c-num c-pts"><abbr title="Points">Pts</abbr></th>
                <td class="c-plus"></td>
              <?php elseif ($kind === 'qualifying'): ?>
                <th scope="col" class="c-num">Q1</th>
                <th scope="col" class="c-num">Q2</th>
                <th scope="col" class="c-num c-pts">Q3</th>
              <?php else: ?>
                <th scope="col" class="c-num">Meilleur tour</th>
                <th scope="col" class="c-num">Écart</th>
                <th scope="col" class="c-num c-pts">Tours</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
                $n       = $r['driver_number'];
                $statut  = format_result_status($r);
                $classe  = $statut !== null ? ' class="is-out"' : ($r['position'] === 1 ? ' class="is-first"' : '');
                $couleur = $r['team_colour'] ? ' data-team-colour="' . $h($r['team_colour']) . '"' : '';
                $depart  = $grille[$n] ?? null;
                // OpenF1 donne parfois un relais d'un tour à un pilote qui n'a pas pris le départ
                $relais  = $r['status'] === 'dns' ? [] : ($strategie['stints'][$n] ?? []);
                $balise  = $liens ? 'a' : 'span';
              ?>
              <tr<?= $classe ?><?= $couleur ?>>
                <td class="c-pos"><?= $r['position'] ?? '' ?></td>
                <?php if ($grille): ?>
                  <td class="c-grille"><span class="c-grille-in">
                    <span class="c-num c-grille-n"><?= $depart ?? $absent ?></span>
                    <?= $depart !== null && $r['position'] !== null ? format_positions_gained_html($depart - $r['position']) : '' ?>
                  </span></td>
                <?php endif; ?>
                <th scope="row">
                  <<?= $balise ?> class="res-pilote"<?= $liens ? ' href="driver.php?year=' . (int)$seasonYear . '&amp;number=' . $n . '"' : '' ?>>
                    <span class="team-bar<?= $r['second_car'] ? ' team-bar--2' : '' ?>" aria-hidden="true"></span>
                    <span class="res-nom"><?php if ($r['first_name'] !== '' && $r['last_name'] !== $r['name']): ?><span class="res-prenom"><?= $h($r['first_name']) ?> </span><?php endif; ?><?= $h($r['last_name']) ?><?php if ($kind === 'qualifying' && $statut !== null && array_filter($r['q'])): ?><small><?= $h($statut) ?></small><?php endif; ?></span>
                  </<?= $balise ?>>
                </th>
                <td class="c-equipe"><?= $r['team'] !== '' ? $h($r['team']) : $absent ?></td>

                <?php if ($kind === 'race'): ?>
                  <td class="c-num c-temps"><?= $h($statut ?? ($r['position'] === 1 ? format_race_duration($r['duration']) : format_gap($r['gap_to_leader']))) ?></td>
                  <?php if ($ruban): ?>
                    <td class="c-ruban">
                      <?php if ($relais): ?>
                        <?= stint_ribbon_svg($relais, $total, $r['status'] === 'dnf' ? $r['laps'] : null) ?>
                        <span class="visually-hidden"><?= $h(stints_text($relais)) ?></span>
                      <?php elseif ($r['status'] !== 'dns'): ?>
                        <span class="meta">Pneus non fournis par OpenF1</span>
                      <?php endif; ?>
                    </td>
                  <?php endif; ?>
                  <td class="c-num c-pts"><?= $h(format_points($r['points'] ?: null)) ?></td>
                  <td class="c-plus">
                    <button type="button" class="res-plus" data-detail aria-expanded="false" aria-controls="detail-<?= $n ?>" aria-label="Détail de <?= $h($r['name']) ?>" hidden><?= icon('chevron-right') ?></button>
                  </td>
                <?php elseif ($kind === 'qualifying'): ?>
                  <?php if ($statut !== null && !array_filter($r['q'])): ?>
                    <td class="c-num c-pts c-temps" colspan="3"><?= $h($statut) ?></td>
                  <?php else: ?>
                    <?php foreach ($r['q'] as $i => $temps): ?>
                      <td class="c-num<?= $i === 2 ? ' c-pts' : '' ?>"><?= $temps !== null ? $h(format_lap_time($temps)) : '' ?></td>
                    <?php endforeach; ?>
                  <?php endif; ?>
                <?php else: ?>
                  <td class="c-num c-temps"><?= $statut !== null ? $h($statut) : ($r['duration'] !== null ? $h(format_lap_time($r['duration'])) : $absent) ?></td>
                  <td class="c-num"><?= $r['position'] === 1 || $statut !== null ? '' : ($r['gap_to_leader'] !== null ? $h(format_gap($r['gap_to_leader'])) : $absent) ?></td>
                  <td class="c-num c-tours c-pts"><?= $r['laps'] ?? $absent ?></td>
                <?php endif; ?>
              </tr>
              <?php if ($kind === 'race'): ?>
                <!-- Détail à la demande (script/results.js) -->
                <tr class="res-detail" id="detail-<?= $n ?>" hidden>
                  <td colspan="8">
                    <dl>
                      <div><dt>Écurie</dt><dd><?= $r['team'] !== '' ? $h($r['team']) : $absent ?></dd></div>
                      <div><dt>Départ</dt><dd><?= $depart !== null ? $depart . ($depart === 1 ? 're' : 'e') . ' place' : $absent ?></dd></div>
                      <div><dt>Tours parcourus</dt><dd><?= $r['laps'] ?? $absent ?></dd></div>
                      <?php if ($relais): ?>
                        <div>
                          <dt>Trains de pneus</dt>
                          <dd>
                            <ul class="res-trains">
                              <?php foreach ($relais as $t): ?>
                                <li><?= tyre_badge_html($t['compound']) ?>
                                  <span><?= $t['lap_start'] === $t['lap_end'] ? 'Tour ' . $t['lap_start'] : 'Tours ' . $t['lap_start'] . ' à ' . $t['lap_end'] ?><?= $t['age'] === null ? '' : ($t['age'] === 0 ? ', neufs' : ', déjà utilisés ' . $t['age'] . ($t['age'] > 1 ? ' tours' : ' tour')) ?></span></li>
                              <?php endforeach; ?>
                            </ul>
                          </dd>
                        </div>
                      <?php endif; ?>
                    </dl>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>

        <?php if ($kind === 'race'): ?>
          <div class="res-pied">
            <?php if ($ruban): ?>
              <?php
                $vues    = array_unique(array_merge(...array_map(static fn($l) => array_column($l, 'compound'), array_values($strategie['stints']))));
                $gommes  = array_filter(array_keys(PNEUS), static fn($g) => in_array($g, $vues, true));
                $legende = ['soft' => 'Tendre', 'medium' => 'Medium', 'hard' => 'Dur', 'intermediate' => 'Intermédiaire', 'wet' => 'Pluie'];
              ?>
              <ul class="res-legende" aria-label="Légende des pneus">
                <?php foreach ($gommes as $g): ?>
                  <li><span class="tyre tyre--<?= $g ?>" aria-hidden="true"><?= PNEUS[$g][0] ?></span><?= $legende[$g] ?></li>
                <?php endforeach; ?>
                <?php if (in_array(null, $vues, true)): ?>
                  <li><span class="tyre" aria-hidden="true">?</span>Pneu inconnu</li>
                <?php endif; ?>
                <?php if (array_filter($rows, static fn($r) => $r['status'] === 'dnf')): ?>
                  <li><svg class="ruban-croix" viewBox="0 0 14 14" aria-hidden="true" focusable="false"><path d="M3 3l8 8M11 3l-8 8"/></svg>Abandon</li>
                <?php endif; ?>
              </ul>
            <?php elseif (!$strategyError): ?>
              <p>Pneus non fournis par OpenF1 pour cette session.</p>
            <?php endif; ?>
            <?php if ($liens): ?>
              <a class="text-link" href="championship.php?year=<?= (int)$seasonYear ?>&amp;apres=<?= (int)$meetingKey ?>">Championnat après ce Grand Prix</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($kind === 'race' && $res['session_name'] === 'Race'): ?>
          <!-- Faits marquants : chargés en asynchrone par script/highlights.js (données lourdes côté OpenF1) -->
          <section class="highlights" aria-labelledby="titre-faits" data-highlights data-session-key="<?= (int)$sessionKey ?>">
            <h3 id="titre-faits">Faits marquants</h3>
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
      <?php endif; ?>
    </section>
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
            width="1080" height="608"<?= $res ? ' loading="lazy"' : ' fetchpriority="high"' ?>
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
                  $sub = $stateLabels[$s['state']] ?? '';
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

<?php if ($res): ?>
<script src="<?= asset('script/team-colours.js') ?>"></script>
<script src="<?= asset('script/results.js') ?>"></script>
<script src="<?= asset('script/highlights.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
