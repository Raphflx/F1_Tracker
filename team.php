<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Fiche écurie (team.php)
|--------------------------------------------------------------------------
| - Saison d'une écurie (?year=, ?nom= : nom OpenF1 exact, ex. « Red Bull Racing ») :
|   place au championnat des constructeurs, bilan, pilotes, Grand Prix par Grand Prix
| - Dernières actualités : lib/news.php (Google Actualités, titre + média + date + lien)
| - Données : f1_get_team_season() (mêmes caches que drivers.php et driver.php)
*/

require_once __DIR__ . '/lib/openf1.php';
require_once __DIR__ . '/lib/news.php';

$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2023, 'max_range' => 2100]]);
$year = is_int($year) ? $year : (int)date('Y');
$nom  = trim((string)filter_input(INPUT_GET, 'nom'));
$nom  = mb_substr($nom, 0, 60);

$errorMessage = null;
$fiche = null;
$actualites = null;

if ($nom === '') {
    http_response_code(400);
    $errorMessage = 'Aucune écurie indiquée. Choisissez une écurie dans la liste des pilotes et écuries.';
} else {
    try {
        $fiche = f1_get_team_season($year, $nom);
        if ($fiche === null) {
            http_response_code(404);
        } else {
            $actualites = team_news($fiche['team']);
        }
    } catch (Throwable $e) {
        error_log('[F1Tracker] team.php : ' . $e->getMessage());
        $errorMessage = 'La fiche de l’écurie n’a pas pu être chargée depuis OpenF1. Réessayez dans quelques minutes.';
    }
}

$navSection = 'drivers.php';
$pageTitle = ($fiche ? $fiche['team'] . ' – Saison ' . $year : 'Écurie') . ' – F1 Tracker';
if ($fiche) {
    $pageDescription = 'Saison ' . $year . ' de l’écurie ' . $fiche['team'] . ' : place au championnat, pilotes, résultats Grand Prix par Grand Prix et dernières actualités.';
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$rang = static fn(?int $p): string => $p === null ? '—' : $p . ($p === 1 ? 'er' : 'e');
$pts  = static fn(?float $v): string => (format_points($v) ?: '0') . "\u{00A0}" . ((float)$v <= 1 ? 'pt' : 'pts');
?>

<a class="back-link" href="drivers.php?year=<?= (int)$year ?>"><?= icon('chevron-left') ?>Pilotes et écuries <?= (int)$year ?></a>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php elseif (!$fiche): ?>
  <div class="empty-state">
    <p>Aucune écurie de ce nom en <?= (int)$year ?>. Choisissez-en une dans la <a href="drivers.php?year=<?= (int)$year ?>">liste des pilotes et écuries <?= (int)$year ?></a>.</p>
  </div>
<?php else: $st = $fiche['stats']; ?>

  <header class="page-head team-head"<?= $fiche['team_colour'] ? ' data-team-colour="' . htmlspecialchars($fiche['team_colour'], ENT_QUOTES) . '"' : '' ?>>
    <span class="team-head-bar" aria-hidden="true"></span>
    <div>
      <h1 class="display display--l"><?= htmlspecialchars($fiche['team'], ENT_QUOTES) ?></h1>
      <p class="lead">
        Saison <?= (int)$year ?><?php if ($fiche['position'] !== null): ?>,
          <?= $rang($fiche['position']) ?> au championnat des constructeurs<?= $fiche['complete'] && $fiche['position'] === 1 ? ' (champion)' : '' ?>,
          <?= htmlspecialchars($pts($fiche['points']), ENT_QUOTES) ?><?php endif; ?>.
      </p>
    </div>
  </header>

  <!-- Bilan de la saison (cumul de ses pilotes) -->
  <dl class="driver-stats">
    <div class="driver-stat driver-stat--main">
      <dt>Constructeurs</dt>
      <dd>
        <span class="ds-value"><?= $fiche['position'] !== null ? (int)$fiche['position'] . '<sup>' . ($fiche['position'] === 1 ? 'er' : 'e') . '</sup>' : '—' ?></span>
        <span class="ds-detail"><?= htmlspecialchars($fiche['position'] !== null ? $pts($fiche['points']) : 'Classement non publié', ENT_QUOTES) ?></span>
      </dd>
    </div>
    <?php foreach (['wins' => 'Victoires', 'podiums' => 'Podiums', 'poles' => 'Pole positions', 'dnfs' => 'Abandons'] as $cle => $libelle): ?>
      <div class="driver-stat">
        <dt><?= $libelle ?></dt>
        <dd>
          <span class="ds-value"><?= (int)$st[$cle] ?></span>
          <span class="ds-detail">sur <?= (int)$st['rounds'] ?> Grand<?= $st['rounds'] > 1 ? 's' : '' ?> Prix</span>
        </dd>
      </div>
    <?php endforeach; ?>
  </dl>

  <div class="team-grid">
    <!-- Pilotes de l'écurie -->
    <section class="team-card" aria-labelledby="titre-pilotes-ecurie"<?= $fiche['team_colour'] ? ' data-team-colour="' . htmlspecialchars($fiche['team_colour'], ENT_QUOTES) . '"' : '' ?>>
      <header class="team-card-head">
        <h2 id="titre-pilotes-ecurie" class="team-card-title">Pilotes</h2>
      </header>
      <ul class="driver-cards">
        <?php foreach ($fiche['drivers'] as $p): ?>
          <li>
            <a class="driver-card" href="driver.php?year=<?= (int)$year ?>&amp;number=<?= (int)$p['key'] ?>"<?= !empty($p['team_colour']) ? ' data-team-colour="' . htmlspecialchars($p['team_colour'], ENT_QUOTES) . '"' : '' ?>>
              <span class="driver-card-number" aria-hidden="true"><?= (int)$p['key'] ?></span>
              <span class="driver-card-body">
                <span class="driver-card-name"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></span>
                <span class="driver-card-meta">
                  N° <?= (int)$p['key'] ?><?php if (($p['position'] ?? null) !== null): ?>, <?= $rang((int)$p['position']) ?> au championnat, <?= htmlspecialchars($pts($p['points']), ENT_QUOTES) ?><?php endif; ?>
                </span>
              </span>
              <?= icon('chevron-right') ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <!-- Dernières actualités (Google Actualités) -->
    <section class="team-card team-news" aria-labelledby="titre-actualites">
      <header class="team-card-head">
        <h2 id="titre-actualites" class="team-card-title">Dernières actualités</h2>
      </header>
      <?php if ($actualites === null): ?>
        <p class="meta team-news-vide">Les actualités ne sont pas disponibles pour le moment. Réessayez plus tard.</p>
      <?php elseif (!$actualites): ?>
        <p class="meta team-news-vide">Aucun article ces 30 derniers jours.</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($actualites as $a): ?>
            <li class="news-item">
              <a class="news-link" href="<?= htmlspecialchars($a['url'], ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($a['title'], ENT_QUOTES) ?><span class="visually-hidden"> (nouvel onglet)</span></a>
              <span class="news-meta"><?= htmlspecialchars($a['source'], ENT_QUOTES) ?> · <time datetime="<?= htmlspecialchars($a['date'], ENT_QUOTES) ?>"><?= htmlspecialchars(format_relative_fr($a['date']), ENT_QUOTES) ?></time></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="meta team-news-source">Articles trouvés par Google Actualités ; chaque lien ouvre le site du média.</p>
      <?php endif; ?>
    </section>
  </div>

  <!-- Grand Prix par Grand Prix -->
  <section class="championship-panel team-rounds" aria-labelledby="titre-saison-ecurie">
    <div class="championship-head">
      <h2 id="titre-saison-ecurie">Grand Prix par Grand Prix</h2>
    </div>
    <div class="results-scroll">
      <table class="results-table">
        <caption class="visually-hidden">Résultats de <?= htmlspecialchars($fiche['team'], ENT_QUOTES) ?> en <?= (int)$year ?></caption>
        <thead>
          <tr>
            <th scope="col" class="rt-pos">Manche</th>
            <th scope="col">Grand Prix</th>
            <th scope="col" class="rt-num">Meilleur en course</th>
            <th scope="col" class="rt-num">Pts</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($fiche['rounds'] as $r): $flag = country_flag_path($r['country_code'] ?? null); ?>
            <tr class="team-round">
              <td class="rt-pos"><?= (int)$r['round'] ?></td>
              <th scope="row" class="dt-gp">
                <a href="grandprix.php?meeting_key=<?= (int)$r['meeting_key'] ?>">
                  <?php if ($flag): ?><img class="flag" src="<?= htmlspecialchars($flag, ENT_QUOTES) ?>" alt="" width="20" height="15" loading="lazy"><?php endif; ?>
                  <?= htmlspecialchars($r['meeting_name'], ENT_QUOTES) ?>
                </a>
              </th>
              <?php if ($r['absent']): ?>
                <td class="rt-num dt-absent" colspan="2">Absente</td>
              <?php else: ?>
                <td class="rt-num"><?= $r['best'] ? (int)$r['best']['position'] . ' <span class="meta">(' . htmlspecialchars($r['best']['acronym'], ENT_QUOTES) . ')</span>' : '—' ?></td>
                <td class="rt-num rt-points"><?= htmlspecialchars(format_points($r['points']) ?: '0', ENT_QUOTES) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';
