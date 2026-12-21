<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Championnat (championship.php)
|--------------------------------------------------------------------------
| - Classements pilotes et constructeurs d'une saison (OpenF1)
| - Après le dernier Grand Prix couru, ou après le GP choisi (?apres=meeting_key)
| - Points marqués et places gagnées ou perdues sur ce week-end
*/

require_once __DIR__ . '/lib/openf1.php';

// Paramètres : saison (défaut : année en cours) et Grand Prix (défaut : le dernier couru)
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => 2100]]);
$apres = filter_input(INPUT_GET, 'apres', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$yearChoisi = is_int($year);
$year = $yearChoisi ? $year : (int)date('Y');

$errorMessage = null;
$championnat = null;
$evolution = null;
$years = [];

try {
    $championnat = f1_get_championship($year, is_int($apres) ? $apres : null);
    // Début d'année sans course : on montre la saison précédente
    if (!$yearChoisi && !$championnat['drivers']) {
        $year = $year - 1;
        $championnat = f1_get_championship($year);
    }
    // Les classements OpenF1 commencent en 2023
    $years = array_values(array_filter(f1_get_years(), static fn($y) => $y >= 2023));
    // Évolution manche par manche, jusqu'au Grand Prix affiché (un appel pour la saison)
    $evolution = $championnat['meeting']
        ? f1_get_championship_progression($year, (int)$championnat['meeting']['meeting_key'])
        : null;
} catch (Throwable $e) {
    error_log('[F1Tracker] championship.php : ' . $e->getMessage());
    $errorMessage = 'Le championnat n’a pas pu être chargé depuis OpenF1. Réessayez dans quelques minutes.';
}

$pageTitle = 'Championnat ' . $year . ' – F1 Tracker';
$pageDescription = 'Classements des pilotes et des constructeurs de la saison ' . $year . ' de Formule 1, Grand Prix par Grand Prix.';

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$meeting  = $championnat['meeting'] ?? null;
$pilotes  = $championnat['drivers'] ?? [];
$equipes  = $championnat['teams'] ?? [];
$complete = $championnat['complete'] ?? false;

// Pilotes mis en avant dans le graphique : ?pilotes=12,63 (lien, script) ou pilotes[]=12
// (formulaire sans JS). Absent : les 5 premiers du classement. Vide : aucun. 8 au plus,
// numéros connus seulement ; emplacement de couleur = ordre du choix.
$numerosEvolution = array_map(static fn($p) => (int)$p['key'], $evolution['drivers'] ?? []);
$demandes = $_GET['pilotes'] ?? null;
// « Tout » : toutes les lignes en évidence et étiquetées, sans couleur de série
$modeTout = $demandes === 'tout';
if ($modeTout) {
    $choisis = [];
} elseif ($demandes === null) {
    $choisis = array_slice($numerosEvolution, 0, 5);
} else {
    $brut = is_array($demandes) ? $demandes : explode(',', (string)$demandes);
    $choisis = array_slice(array_values(array_unique(array_filter(
        array_map(static fn($v) => filter_var($v, FILTER_VALIDATE_INT) ?: 0, $brut),
        static fn($n) => in_array($n, $numerosEvolution, true)
    ))), 0, 8);
}
$choixEvolution = [];
foreach ($choisis as $i => $n) {
    $choixEvolution[$n] = $i + 1;
}
$lienEvolution = static function (array|string $numeros) use ($year, $meeting): string {
    return 'championship.php?year=' . (int)$year . ($meeting ? '&amp;apres=' . (int)$meeting['meeting_key'] : '')
        . '&amp;pilotes=' . ($numeros === 'tout' ? 'tout' : implode(',', array_map('intval', $numeros))) . '#evolution';
};
?>

<header class="page-head">
  <h1 class="display display--l">Championnat <?= (int)$year ?></h1>
  <?php if ($meeting): ?>
    <p class="lead">
      <?php if ($complete): ?>
        Classements finaux, après la dernière manche (<?= htmlspecialchars($meeting['meeting_name'], ENT_QUOTES) ?>).
      <?php else: ?>
        Classements après la manche <?= (int)$meeting['round'] ?> sur <?= (int)$championnat['rounds_total'] ?> (<?= htmlspecialchars($meeting['meeting_name'], ENT_QUOTES) ?>).
      <?php endif; ?>
    </p>
  <?php endif; ?>
</header>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php endif; ?>

<?php if ($years && !empty($championnat['meetings'])): ?>
  <!-- Choix de la saison et du Grand Prix (formulaire GET, sans JS : si la saison change,
       le serveur affiche son dernier Grand Prix couru) -->
  <form class="session-picker championship-picker" method="get" action="championship.php">
    <label>
      Saison
      <select name="year">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int)$y ?>"<?= (int)$y === $year ? ' selected' : '' ?>><?= (int)$y ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>
      Après le Grand Prix
      <select name="apres">
        <?php foreach (array_reverse($championnat['meetings']) as $m): ?>
          <option value="<?= (int)$m['meeting_key'] ?>"<?= $meeting && $m['meeting_key'] === $meeting['meeting_key'] ? ' selected' : '' ?>>
            <?= (int)$m['round'] ?>. <?= htmlspecialchars($m['meeting_name'], ENT_QUOTES) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit" class="btn btn--secondary">Afficher</button>
  </form>
<?php endif; ?>

<?php if (!$pilotes): ?>
  <?php if (!$errorMessage): ?>
    <div class="empty-state">
      <p>Aucun classement publié pour <?= (int)$year ?> pour le moment. Il apparaît après le premier Grand Prix de la saison.</p>
    </div>
  <?php endif; ?>
<?php else: ?>

  <?php $tetePilotes = max(1.0, $pilotes[0]['points']); $teteEquipes = max(1.0, $equipes[0]['points'] ?? 1.0); ?>
  <div class="championship-layout">

    <!-- Pilotes -->
    <section class="championship-panel" aria-labelledby="titre-pilotes">
      <div class="championship-head">
        <h2 id="titre-pilotes">Pilotes</h2>
        <?php if ($complete): ?>
          <p class="championship-champion">Champion : <?= htmlspecialchars($pilotes[0]['name'], ENT_QUOTES) ?></p>
        <?php endif; ?>
      </div>
      <div class="results-scroll">
        <table class="results-table championship-table">
          <caption class="visually-hidden">Championnat des pilotes <?= (int)$year ?></caption>
          <thead>
            <tr>
              <th scope="col" class="rt-pos">Pos.</th>
              <th scope="col" class="ch-move-col"><span class="visually-hidden">Évolution</span></th>
              <th scope="col">Pilote</th>
              <th scope="col" class="rt-team">Écurie</th>
              <th scope="col" class="rt-num">Points</th>
              <th scope="col" class="rt-num ch-gap">Écart</th>
              <th scope="col" class="rt-num">Ce GP</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pilotes as $p): ?>
              <tr<?= $p['team_colour'] ? ' data-team-colour="' . htmlspecialchars($p['team_colour'], ENT_QUOTES) . '"' : '' ?><?= $p['position'] === 1 ? ' class="is-first"' : '' ?>>
                <td class="rt-pos"><?= $p['position'] ?? '—' ?></td>
                <td class="ch-move-col"><?= format_positions_gained_html($p['positions_gained']) ?></td>
                <th scope="row" class="rt-driver">
                  <a class="rt-driver-in driver-link" href="driver.php?year=<?= (int)$year ?>&amp;number=<?= (int)$p['key'] ?>">
                    <span class="st-team-bar" aria-hidden="true"></span>
                    <strong><?= htmlspecialchars($p['acronym'], ENT_QUOTES) ?></strong>
                    <span class="rt-name"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></span>
                  </a>
                </th>
                <td class="rt-team"><?= htmlspecialchars($p['team'] ?: '—', ENT_QUOTES) ?></td>
                <td class="rt-num ch-points">
                  <span class="ch-points-in">
                    <progress class="ch-bar" max="<?= htmlspecialchars((string)$tetePilotes, ENT_QUOTES) ?>" value="<?= htmlspecialchars((string)$p['points'], ENT_QUOTES) ?>" aria-hidden="true"></progress>
                    <span class="ch-points-val"><?= htmlspecialchars(format_points($p['points']) ?: '0', ENT_QUOTES) ?></span>
                  </span>
                </td>
                <td class="rt-num ch-gap"><?= $p['gap_to_leader'] > 0 ? '−' . htmlspecialchars(format_points($p['gap_to_leader']), ENT_QUOTES) : '' ?></td>
                <td class="rt-num ch-gained"><?= htmlspecialchars(format_points_gained($p['points_gained']), ENT_QUOTES) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Constructeurs -->
    <?php if ($equipes): ?>
      <section class="championship-panel" aria-labelledby="titre-equipes">
        <div class="championship-head">
          <h2 id="titre-equipes">Constructeurs</h2>
          <?php if ($complete): ?>
            <p class="championship-champion">Champion : <?= htmlspecialchars($equipes[0]['key'], ENT_QUOTES) ?></p>
          <?php endif; ?>
        </div>
        <div class="results-scroll">
          <table class="results-table championship-table">
            <caption class="visually-hidden">Championnat des constructeurs <?= (int)$year ?></caption>
            <thead>
              <tr>
                <th scope="col" class="rt-pos">Pos.</th>
                <th scope="col" class="ch-move-col"><span class="visually-hidden">Évolution</span></th>
                <th scope="col">Écurie</th>
                <th scope="col" class="rt-num">Points</th>
                <th scope="col" class="rt-num">Ce GP</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($equipes as $t): ?>
                <tr<?= $t['team_colour'] ? ' data-team-colour="' . htmlspecialchars($t['team_colour'], ENT_QUOTES) . '"' : '' ?>>
                  <td class="rt-pos"><?= $t['position'] ?? '—' ?></td>
                  <td class="ch-move-col"><?= format_positions_gained_html($t['positions_gained']) ?></td>
                  <th scope="row" class="rt-driver">
                    <span class="rt-driver-in">
                      <span class="st-team-bar" aria-hidden="true"></span>
                      <strong class="ch-team-name"><?= htmlspecialchars((string)$t['key'], ENT_QUOTES) ?></strong>
                    </span>
                  </th>
                  <td class="rt-num ch-points">
                    <span class="ch-points-in">
                      <progress class="ch-bar" max="<?= htmlspecialchars((string)$teteEquipes, ENT_QUOTES) ?>" value="<?= htmlspecialchars((string)$t['points'], ENT_QUOTES) ?>" aria-hidden="true"></progress>
                      <span class="ch-points-val"><?= htmlspecialchars(format_points($t['points']) ?: '0', ENT_QUOTES) ?></span>
                    </span>
                  </td>
                  <td class="rt-num ch-gained"><?= htmlspecialchars(format_points_gained($t['points_gained']), ENT_QUOTES) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
  </div>

  <?php if ($meeting): ?>
    <p class="championship-note meta">
      « Ce GP » : points marqués pendant ce week-end, sprint compris.
      <a href="grandprix.php?meeting_key=<?= (int)$meeting['meeting_key'] ?>">Voir les résultats de ce Grand Prix</a>
    </p>
  <?php endif; ?>

  <?php if (!empty($evolution['drivers']) && count($evolution['rounds']) >= 2): ?>
    <!-- Évolution des points : tous les pilotes en gris, les pilotes choisis en couleur -->
    <section class="championship-panel evo" id="evolution" aria-labelledby="titre-evolution">
      <div class="championship-head">
        <h2 id="titre-evolution">Évolution des points</h2>
        <p class="meta">Points cumulés après chaque manche, sprint compris (manches 1 à <?= (int)end($evolution['rounds'])['round'] ?>).</p>
      </div>

      <form class="evo-form" method="get" action="championship.php#evolution" data-evo-form>
        <input type="hidden" name="year" value="<?= (int)$year ?>">
        <?php if ($meeting): ?><input type="hidden" name="apres" value="<?= (int)$meeting['meeting_key'] ?>"><?php endif; ?>
        <fieldset class="evo-choix">
          <legend>Pilotes mis en avant <span class="meta">(8 au plus)</span></legend>
          <div class="evo-options">
            <?php foreach ($evolution['drivers'] as $p): $n = (int)$p['key']; ?>
              <label class="evo-option" title="<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>">
                <input type="checkbox" name="pilotes[]" value="<?= $n ?>"<?= isset($choixEvolution[$n]) ? ' checked' : '' ?>>
                <span class="evo-swatch" aria-hidden="true"<?= isset($choixEvolution[$n]) ? ' data-slot="' . $choixEvolution[$n] . '"' : '' ?>></span>
                <span><?= htmlspecialchars($p['acronym'], ENT_QUOTES) ?><span class="visually-hidden"> (<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>)</span></span>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
        <div class="evo-actions">
          <button type="submit" class="btn btn--secondary btn--small" data-evo-afficher>Afficher</button>
          <a class="btn btn--secondary btn--small" href="<?= $lienEvolution(array_slice($numerosEvolution, 0, 5)) ?>" data-evo-preset="5">Les 5 premiers</a>
          <a class="btn btn--secondary btn--small" href="<?= $lienEvolution('tout') ?>" data-evo-preset="tout">Tout</a>
          <a class="btn btn--secondary btn--small" href="<?= $lienEvolution([]) ?>" data-evo-preset="0">Aucun</a>
          <p class="evo-message meta" role="status" data-evo-message></p>
        </div>
        <p class="evo-aide meta" data-evo-aide<?= $modeTout ? '' : ' hidden' ?>>
          Tous les pilotes : survolez une ligne pour la mettre en avant (au clavier, flèches haut et bas).
          Cochez un pilote pour revenir à une sélection en couleur.
        </p>
      </form>

      <figure class="evo-figure">
        <div class="evo-scroll" tabindex="0" role="group" aria-label="Graphique de l’évolution des points. Flèches gauche et droite : parcourir les manches." data-evo-graphique>
          <?= championship_chart_svg($evolution['rounds'], $evolution['drivers'], $choixEvolution, $modeTout) ?>
          <div class="evo-tooltip" hidden></div>
        </div>
        <figcaption class="meta">Chaque ligne grise est un pilote ; survolez ou touchez le graphique pour lire les points d’une manche. Les données sont aussi dans le tableau ci-dessous.</figcaption>
      </figure>

      <details class="evo-table">
        <summary>Tableau des points manche par manche</summary>
        <div class="results-scroll">
          <table class="results-table">
            <caption class="visually-hidden">Points cumulés de chaque pilote après chaque manche, <?= (int)$year ?></caption>
            <thead>
              <tr>
                <th scope="col">Pilote</th>
                <?php foreach ($evolution['rounds'] as $m): ?>
                  <th scope="col" class="rt-num"><abbr title="<?= htmlspecialchars($m['meeting_name'], ENT_QUOTES) ?>"><?= (int)$m['round'] ?></abbr></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($evolution['drivers'] as $p): ?>
                <tr>
                  <th scope="row"><?= htmlspecialchars($p['acronym'], ENT_QUOTES) ?><span class="visually-hidden"> (<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>)</span></th>
                  <?php foreach ($p['serie'] as $v): ?>
                    <td class="rt-num"><?= $v === null ? '—' : htmlspecialchars(format_points((float)$v) ?: '0', ENT_QUOTES) ?></td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
    </section>
    <script src="<?= asset('script/championship-chart.js') ?>"></script>
  <?php endif; ?>

  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
