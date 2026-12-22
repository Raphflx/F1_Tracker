<?php
declare(strict_types=1);

/**
 * Helpers texte (URLs, affichage, etc.)
 */

function day_en_to_fr(string $dayEn): string
{
    static $map = [
        'Monday' => 'lundi', 'Tuesday' => 'mardi', 'Wednesday' => 'mercredi',
        'Thursday' => 'jeudi', 'Friday' => 'vendredi', 'Saturday' => 'samedi', 'Sunday' => 'dimanche',
    ];
    return $map[$dayEn] ?? $dayEn;
}

function slugify(string $str): string
{
    // Enlève les accents
    $str = iconv('UTF-8', 'ASCII//TRANSLIT', $str);
    $str = strtolower($str);

    // Remplace tout ce qui n'est pas lettre ou chiffre par un tiret
    $str = preg_replace('/[^a-z0-9]+/', '-', $str);

    // Supprime les tirets en trop au début/fin
    $str = trim($str, '-');

    return $str !== '' ? $str : 'circuit';
}

/**
 * Chemin d'un CSS ou d'un JS du site suivi de sa version (?v=date de modification).
 * Le .htaccess met ces adresses en cache un an ; une modification change l'adresse,
 * donc le navigateur télécharge la nouvelle version. Fichier absent : chemin inchangé.
 */
function asset(string $path): string
{
    $fichier = __DIR__ . '/../' . $path;
    return is_file($fichier) ? $path . '?v=' . filemtime($fichier) : $path;
}

/**
 * Codes pays OpenF1 (3 lettres) → code ISO à 2 lettres du drapeau. Pour un nouveau pays :
 * l'ajouter ici puis lancer « node tools/drapeaux.js », qui génère img/drapeaux/<iso>.webp.
 */
const DRAPEAUX_PAYS = [
    'ARE' => 'ae', 'UAE' => 'ae', 'AUT' => 'at', 'AUS' => 'au', 'AZE' => 'az',
    'BEL' => 'be', 'BRN' => 'bh', 'BHR' => 'bh', 'BRA' => 'br', 'CAN' => 'ca',
    'CHN' => 'cn', 'ESP' => 'es', 'GBR' => 'gb', 'HUN' => 'hu', 'ITA' => 'it',
    'JPN' => 'jp', 'MON' => 'mc', 'MCO' => 'mc', 'MEX' => 'mx', 'NED' => 'nl',
    'NLD' => 'nl', 'QAT' => 'qa', 'KSA' => 'sa', 'SAU' => 'sa', 'SGP' => 'sg',
    'USA' => 'us',
];

/**
 * Drapeau d'un pays à partir du code OpenF1 (3 lettres, ex. "ITA").
 * Renvoie le chemin relatif de l'image si elle existe dans img/drapeaux/, sinon null.
 */
function country_flag_path(?string $countryCode): ?string
{
    $iso = DRAPEAUX_PAYS[strtoupper((string)$countryCode)] ?? null;
    if ($iso === null) {
        return null;
    }

    $path = "img/drapeaux/{$iso}.webp";
    return is_file(__DIR__ . '/../' . $path) ? $path : null;
}

/**
 * Couleur d'écurie OpenF1 ("3671C6") en "#3671c6", ou null si ce n'est pas
 * un hexadécimal à 6 chiffres (aucune autre valeur n'atteint le CSS).
 */
function team_colour_hex(mixed $value): ?string
{
    $hex = strtolower(ltrim(trim((string)$value), '#'));
    return preg_match('/^[0-9a-f]{6}$/', $hex) ? '#' . $hex : null;
}

/**
 * Plan du circuit à partir de son slug (ex. "yas-marina-circuit") : SVG généré depuis
 * OpenF1 par tools/tracer-circuits.php (nommé d'après le slug). Essaie aussi les
 * variantes de nom (tirets bas, sans suffixe "-circuit"). Chemin relatif ou null.
 */
function circuit_image_path(string $slug): ?string
{
    $base       = preg_replace('/-circuit$/', '', $slug);
    $candidates = array_unique([$slug, $base, str_replace('-', '_', $base)]);

    foreach ($candidates as $candidate) {
        $path = "img/circuits/{$candidate}.svg";
        if (is_file(__DIR__ . '/../' . $path)) {
            return $path;
        }
    }
    return null;
}

/**
 * Plan d'un circuit en SVG (1080 × 608, fond transparent, posé sur --map-bg), dans le
 * style des plans d'origine : piste noire épaisse, ligne centrale colorée par secteur
 * (1 rouge, 2 bleu, 3 jaune) avec une étiquette « SECTEUR n » (la couleur n'est jamais
 * seule à porter l'information), drapeau à damier sur la ligne de chronométrage.
 * $trace : résultat de circuit_trace_compute() ; $rotation : en degrés (sens horaire).
 * Aucun texte n'est écrit en <text> (une image SVG ne charge pas de police) : les lettres
 * sont des contours extraits de la police du site. Aucune donnée externe dans le SVG.
 */
const CIRCUIT_COULEURS = ['piste' => '#15151e', 'damier' => '#ffffff',
    'secteurs' => ['#e10600', '#2ba7e0', '#f5c400']];

const CIRCUIT_GLYPHES = [
    // Contours générés depuis fonts/archivo-variable.woff2 (graisse 700, largeur 125 %) : [avance, tracé]
    'S' => [857, 'M440 12Q359 12 289 2Q220 -7 167 -32Q114 -57 85 -101Q56 -146 56 -215Q56 -217 56 -220Q56 -223 57 -225H226Q225 -221 225 -216Q225 -211 225 -205Q225 -174 250 -155Q275 -137 322 -128Q369 -120 432 -120Q459 -120 486 -122Q514 -124 539 -129Q565 -133 585 -141Q605 -149 617 -162Q629 -174 629 -191Q629 -215 605 -230Q582 -244 543 -253Q503 -262 453 -269Q404 -275 351 -284Q298 -292 249 -307Q199 -321 159 -344Q120 -368 96 -405Q73 -442 73 -496Q73 -546 98 -584Q123 -622 170 -648Q217 -674 283 -686Q350 -699 433 -699Q517 -699 582 -686Q647 -672 691 -647Q736 -621 758 -583Q781 -546 781 -498V-483H613V-494Q613 -516 591 -532Q570 -549 531 -559Q493 -569 442 -569Q375 -569 333 -560Q291 -552 271 -538Q251 -523 251 -506Q251 -484 275 -471Q298 -458 338 -450Q377 -442 427 -435Q476 -429 529 -420Q582 -411 632 -398Q681 -384 721 -360Q760 -336 784 -301Q807 -265 807 -212Q807 -131 760 -82Q713 -32 631 -10Q548 12 440 12Z'],
    'E' => [865, 'M92 0V-687H796V-551H265V-416H734V-282H265V-137H804V0Z'],
    'C' => [944, 'M488 12Q347 12 252 -28Q157 -69 110 -148Q62 -228 62 -344Q62 -514 171 -607Q280 -699 487 -699Q604 -699 693 -665Q782 -631 832 -568Q882 -505 882 -418H713Q713 -464 685 -497Q656 -529 605 -546Q553 -563 484 -563Q408 -563 353 -538Q298 -513 269 -467Q240 -421 240 -357V-332Q240 -268 269 -221Q298 -175 353 -150Q408 -125 484 -125Q557 -125 609 -141Q661 -157 690 -189Q718 -221 718 -267H883Q883 -182 834 -119Q785 -56 697 -22Q608 12 488 12Z'],
    'T' => [828, 'M328 0V-541H25V-687H802V-541H500V0Z'],
    'U' => [954, 'M477 12Q345 12 259 -28Q172 -68 130 -142Q87 -216 87 -318V-687H260V-326Q260 -230 316 -177Q373 -125 477 -125Q581 -125 637 -177Q694 -230 694 -326V-687H866V-318Q866 -216 824 -142Q782 -68 695 -28Q609 12 477 12Z'],
    'R' => [925, 'M92 0V-687H647Q721 -687 769 -657Q816 -627 840 -578Q864 -529 864 -469Q864 -407 832 -353Q801 -300 737 -269L880 0H686L565 -238H265V0ZM265 -374H596Q638 -374 662 -400Q687 -425 687 -465Q687 -493 676 -512Q665 -531 645 -541Q625 -551 596 -551H265Z'],
    ' ' => [313, ''],
    '1' => [683, 'M74 0V-130H297V-498H74V-589Q131 -593 186 -605Q241 -617 293 -638Q344 -659 389 -689H453V-130H659V0Z'],
    '2' => [765, 'M53 0V-41Q53 -91 76 -131Q98 -172 136 -205Q174 -238 220 -266Q266 -295 314 -320Q371 -351 422 -378Q472 -405 504 -434Q536 -462 536 -496Q536 -522 520 -542Q503 -561 470 -572Q436 -583 384 -583Q327 -583 290 -568Q252 -553 234 -528Q216 -504 216 -473V-447H61Q60 -454 59 -460Q58 -466 58 -474Q58 -546 99 -596Q141 -646 218 -673Q295 -699 400 -699Q467 -699 523 -687Q578 -675 619 -650Q659 -625 681 -588Q703 -550 703 -500Q703 -450 680 -410Q657 -370 618 -339Q580 -307 534 -281Q488 -256 441 -235Q403 -218 367 -202Q331 -186 303 -171Q276 -155 261 -137H710V0Z'],
    '3' => [772, 'M387 12Q272 12 196 -14Q120 -40 83 -85Q45 -131 45 -188V-206H201V-190Q201 -149 244 -126Q288 -102 370 -102Q464 -102 511 -130Q558 -157 558 -208Q558 -242 537 -260Q517 -279 483 -287Q449 -294 409 -294H298V-403H399Q434 -403 465 -412Q497 -421 517 -441Q538 -461 538 -493Q538 -521 518 -542Q498 -563 463 -574Q428 -585 381 -585Q338 -585 301 -574Q265 -563 243 -544Q221 -525 221 -499V-486H70V-509Q70 -562 109 -605Q148 -648 220 -674Q293 -699 393 -699Q488 -699 556 -676Q625 -652 661 -610Q698 -569 698 -513Q698 -472 680 -441Q662 -410 632 -390Q602 -370 566 -359V-355Q637 -342 679 -303Q721 -263 721 -186Q721 -129 682 -84Q644 -39 569 -13Q495 12 387 12Z'],
];

function circuit_svg(array $trace, float $rotation = 0.0): string
{
    [$W, $H, $marge] = [1080, 608, 72];
    $pts = $trace['points'];
    $n   = count($pts);
    [$i2, $i3] = $trace['sectors'];

    // Rotation puis mise à l'échelle centrée ; y inversé (repère OpenF1 vers le haut)
    $a = deg2rad($rotation);
    $tournes = array_map(static fn($p) => [$p[0] * cos($a) + $p[1] * sin($a), $p[0] * sin($a) - $p[1] * cos($a)], $pts);
    $xs = array_column($tournes, 0);
    $ys = array_column($tournes, 1);
    $echelle = min(($W - 2 * $marge) / max(max($xs) - min($xs), 1), ($H - 2 * $marge) / max(max($ys) - min($ys), 1));
    $dx = ($W - (max($xs) - min($xs)) * $echelle) / 2 - min($xs) * $echelle;
    $dy = ($H - (max($ys) - min($ys)) * $echelle) / 2 - min($ys) * $echelle;
    $P = array_map(static fn($p) => [$p[0] * $echelle + $dx, $p[1] * $echelle + $dy], $tournes);

    // Simplification (Ramer-Douglas-Peucker, 0,3 px) : invisible, et 3 à 4 fois moins de points
    $simplifier = static function (array $l) use (&$simplifier): array {
        $c = count($l);
        if ($c < 3) return $l;
        [$a, $b] = [$l[0], $l[$c - 1]];
        $long = max(hypot($b[0] - $a[0], $b[1] - $a[1]), 1e-9);
        $max = 0.0;
        $iMax = 0;
        for ($i = 1; $i < $c - 1; $i++) {
            $d = abs(($b[0] - $a[0]) * ($a[1] - $l[$i][1]) - ($a[0] - $l[$i][0]) * ($b[1] - $a[1])) / $long;
            if ($d > $max) { $max = $d; $iMax = $i; }
        }
        if ($max <= 0.3) return [$a, $b];
        return array_merge(array_slice($simplifier(array_slice($l, 0, $iMax + 1)), 0, -1), $simplifier(array_slice($l, $iMax)));
    };
    $liste = static fn(array $l): string => implode(' ', array_map(static fn($p) => sprintf('%.1f,%.1f', $p[0], $p[1]), $simplifier($l)));
    // Normale (unitaire) au point i
    $normale = static function (int $i) use ($P, $n): array {
        $a = $P[($i - 1 + $n) % $n];
        $b = $P[($i + 1) % $n];
        $l = max(hypot($b[0] - $a[0], $b[1] - $a[1]), 1e-9);
        return [-($b[1] - $a[1]) / $l, ($b[0] - $a[0]) / $l];
    };
    // Plus petite distance d'un rectangle (centre, demi-largeur, demi-hauteur) à la piste
    $distancePiste = static function (float $cx, float $cy, float $dl, float $dh) use ($P): float {
        $min = INF;
        foreach ($P as $p) {
            $ex = max(abs($p[0] - $cx) - $dl, 0);
            $ey = max(abs($p[1] - $cy) - $dh, 0);
            $min = min($min, hypot($ex, $ey));
        }
        return $min;
    };

    $rendu = [];
    $rendu[] = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d">', $W, $H, $W, $H);
    $troncons = [array_slice($P, 0, $i2 + 1), array_slice($P, $i2, $i3 - $i2 + 1), array_merge(array_slice($P, $i3), [$P[0]])];
    // Piste : les trois tronçons simplifiés bout à bout (mêmes sommets que les lignes colorées)
    $rendu[] = sprintf('<polygon points="%s" fill="none" stroke="%s" stroke-width="28" stroke-linejoin="round"/>',
        implode(' ', array_map($liste, $troncons)), CIRCUIT_COULEURS['piste']);
    foreach ($troncons as $k => $t) {
        $rendu[] = sprintf('<polyline points="%s" fill="none" stroke="%s" stroke-width="4" stroke-linejoin="round" stroke-linecap="round"/>',
            $liste($t), CIRCUIT_COULEURS['secteurs'][$k]);
    }

    // Emplacements déjà pris (étiquettes, damier) : [cx, cy, demi-largeur, demi-hauteur]
    $pris = [];
    $libre = static function (float $cx, float $cy, float $dl, float $dh) use (&$pris, $W, $H): bool {
        if ($cx - $dl < 4 || $cx + $dl > $W - 4 || $cy - $dh < 4 || $cy + $dh > $H - 4) return false;
        foreach ($pris as [$x, $y, $l, $h]) {
            if (abs($cx - $x) < $dl + $l + 6 && abs($cy - $y) < $dh + $h + 6) return false;
        }
        return true;
    };
    // Cherche, autour du point i puis de ses voisins, un emplacement hors de la piste
    $placer = static function (int $i, float $dl, float $dh, int $portee) use ($P, $n, $normale, $distancePiste, $libre): ?array {
        foreach ([0, 4, -4, 8, -8, 12, -12, 18, -18, 24, -24] as $decalage) {
            if (abs($decalage) > $portee) continue;
            $j = ($i + $decalage + $n) % $n;
            [$nx, $ny] = $normale($j);
            foreach ([26, 40, 56] as $ecart) {
                foreach ([1, -1] as $cote) {
                    $d  = $ecart + max($dl * abs($nx), $dh * abs($ny));
                    $cx = $P[$j][0] + $cote * $nx * $d;
                    $cy = $P[$j][1] + $cote * $ny * $d;
                    if ($distancePiste($cx, $cy, $dl, $dh) >= 20 && $libre($cx, $cy, $dl, $dh)) {
                        return [$cx, $cy];
                    }
                }
            }
        }
        return null;
    };

    // Drapeau à damier (4 × 3 cases) à côté de la ligne de chronométrage
    [$cx, $cy] = $placer(0, 12, 9, 0) ?? $placer(0, 12, 9, 8) ?? [$P[0][0], $P[0][1] - 30];
    $pris[] = [$cx, $cy, 12, 9];
    $cases = '';
    for ($r = 0; $r < 3; $r++) {
        for ($c = 0; $c < 4; $c++) {
            $cases .= sprintf('<rect x="%.1f" y="%.1f" width="6" height="6" fill="%s"/>', $cx - 12 + $c * 6, $cy - 9 + $r * 6,
                ($r + $c) % 2 ? CIRCUIT_COULEURS['damier'] : CIRCUIT_COULEURS['piste']);
        }
    }
    $rendu[] = sprintf('<g stroke="%s" stroke-width="0.6">%s</g>', CIRCUIT_COULEURS['piste'], $cases);

    // Étiquettes « SECTEUR n » au milieu de chaque secteur
    $taille = 18;                      // hauteur de corps (px)
    $k = $taille / 1000;               // unités de police → px
    $milieux = [intdiv($i2, 2), intdiv($i2 + $i3, 2), intdiv($i3 + $n, 2) % $n];
    foreach ($milieux as $s => $m) {
        $texte = 'SECTEUR ' . ($s + 1);
        $largeur = 0;
        foreach (str_split($texte) as $ch) $largeur += CIRCUIT_GLYPHES[$ch][0];
        $dl = $largeur * $k / 2 + 10;
        $dh = 0.686 * $taille / 2 + 7;
        $pos = $placer($m, $dl, $dh, 24);
        if ($pos === null) continue;   // pas de place : le secteur reste repérable par sa couleur et sa position
        [$cx, $cy] = $pos;
        $pris[] = [$cx, $cy, $dl, $dh];
        $glyphes = '';
        $x = $cx - $largeur * $k / 2;
        foreach (str_split($texte) as $ch) {
            [$avance, $trace_] = CIRCUIT_GLYPHES[$ch];
            if ($trace_ !== '') {
                $glyphes .= sprintf('<path transform="translate(%.1f %.1f) scale(%.4f)" d="%s"/>', $x, $cy + 0.686 * $taille / 2, $k, $trace_);
            }
            $x += $avance * $k;
        }
        $rendu[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="6" fill="%s" stroke="%s" stroke-width="2"/><g fill="%s">%s</g>',
            $cx - $dl, $cy - $dh, 2 * $dl, 2 * $dh, CIRCUIT_COULEURS['piste'], CIRCUIT_COULEURS['secteurs'][$s],
            CIRCUIT_COULEURS['damier'], $glyphes);
    }

    $rendu[] = '</svg>';
    return implode("\n", $rendu) . "\n";
}

/**
 * Positions verticales d'étiquettes sans chevauchement (fonction pure) : chaque étiquette
 * reste au plus près de sa position voulue, à $ecart au moins de ses voisines, entre $haut
 * et $bas. $ys : [clé => y voulu] ; renvoie [clé => y placé] (mêmes clés).
 */
function labels_layout(array $ys, float $ecart, float $haut, float $bas): array
{
    asort($ys);
    $cles = array_keys($ys);
    $pos  = array_values($ys);
    $n = count($pos);
    for ($i = 0; $i < $n; $i++) {           // de haut en bas : pousser vers le bas
        $pos[$i] = max($pos[$i], $haut, $i > 0 ? $pos[$i - 1] + $ecart : $haut);
    }
    for ($i = $n - 1; $i >= 0; $i--) {      // puis remonter ce qui dépasse en bas
        $pos[$i] = min($pos[$i], $i < $n - 1 ? $pos[$i + 1] - $ecart : $bas);
    }
    return array_combine($cles, $pos);
}

/**
 * Étiquettes directes sélectives (fonction pure, mode « Tout » du graphique) : chaque
 * étiquette reste exactement à sa position voulue, et seulement s'il y a la place. Les clés
 * sont essayées dans l'ordre de $ys (priorité : ordre du classement) ; une étiquette à moins
 * de $ecart d'une étiquette déjà gardée est écartée. Renvoie [clé => y] des étiquettes gardées.
 */
function labels_select(array $ys, float $ecart): array
{
    $gardees = [];
    foreach ($ys as $cle => $y) {
        foreach ($gardees as $autre) {
            if (abs($autre - $y) < $ecart) continue 2;
        }
        $gardees[$cle] = $y;
    }
    return $gardees;
}

/**
 * Graphique de l'évolution du championnat des pilotes (SVG en ligne, championship.php),
 * selon la méthode « mise en avant + contexte » : chaque pilote est une fine ligne grise,
 * les pilotes choisis ($choix : [numéro => emplacement 1..8]) prennent une couleur de la
 * palette catégorielle (--serie-1…8, validée en clair et en sombre) et leur acronyme au bout
 * de la ligne (l'identité ne repose jamais sur la couleur seule). Couleurs, épaisseurs et
 * survol : style.css et script/championship-chart.js (données lues dans data-points).
 * $manches : rounds de f1_get_championship_progression() ; $pilotes : ses drivers.
 * $tout : mode « Tout » : toutes les lignes à la même encre, toutes étiquetées (jamais 25
 * couleurs) ; le survol met une ligne en avant (script/championship-chart.js).
 */
function championship_chart_svg(array $manches, array $pilotes, array $choix, bool $tout = false): string
{
    if ($tout) {
        $choix = [];
    }
    [$W, $H] = [760, 400];
    [$g, $d, $h, $b] = [44, 64, 14, 34];    // marges : gauche (axe), droite (étiquettes), haut, bas
    $largeur = $W - $g - $d;
    $hauteur = $H - $h - $b;
    $n = count($manches);
    $max = 0.0;
    foreach ($pilotes as $p) {
        foreach ($p['serie'] as $v) $max = max($max, (float)$v);
    }
    // Graduation « ronde » : 4 à 6 lignes
    $pas = 1;
    foreach ([5, 10, 25, 50, 100, 150, 200, 250, 500, 1000] as $candidat) {
        $pas = $candidat;
        if ($max / $candidat <= 6) break;
    }
    $haut = max($pas, ceil($max / $pas) * $pas);
    $x = static fn(int $i): float => $g + ($n > 1 ? $i * $largeur / ($n - 1) : $largeur / 2);
    $y = static fn(float $v): float => $h + $hauteur * (1 - $v / $haut);
    $f = static fn(float $v): string => rtrim(rtrim(sprintf('%.1f', $v), '0'), '.');

    $svg = [sprintf('<svg class="evo-chart%s" viewBox="0 0 %d %d" data-gauche="%d" data-droite="%d" data-haut="%d" data-bas="%d" data-max="%s" data-manches="%s" data-noms="%s" aria-hidden="true" focusable="false">',
        $tout ? ' is-tout' : '', $W, $H, $g, $W - $d, $h, $H - $b, $f($haut),
        implode('|', array_map(static fn($m) => (int)$m['round'], $manches)),
        htmlspecialchars(implode('|', array_map(static fn($m) => str_replace('|', ' ', meeting_name_fr((string)$m['meeting_name'])), $manches)), ENT_QUOTES))];

    // Grille et axes (traits fins, discrets)
    $svg[] = '<g class="evo-grid">';
    for ($v = 0; $v <= $haut; $v += $pas) {
        $svg[] = sprintf('<line x1="%d" x2="%d" y1="%s" y2="%s"/><text class="evo-axis" x="%d" y="%s" text-anchor="end">%s</text>',
            $g, $W - $d, $f($y($v)), $f($y($v)), $g - 8, $f($y($v) + 4), $f($v));
    }
    foreach ($manches as $i => $m) {
        $svg[] = sprintf('<text class="evo-axis" x="%s" y="%d" text-anchor="middle">%d</text>', $f($x($i)), $H - $b + 18, (int)$m['round']);
    }
    $svg[] = sprintf('<text class="evo-axis evo-axis-title" x="%s" y="%d" text-anchor="middle">Manche</text>', $f($g + $largeur / 2), $H - 2);
    $svg[] = '</g>';

    // Lignes : contexte d'abord, pilotes choisis par-dessus
    $tri = $pilotes;
    usort($tri, static fn($a, $b2) => isset($choix[(int)$a['key']]) <=> isset($choix[(int)$b2['key']]));
    $svg[] = '<g class="evo-lines">';
    $fins = [];
    foreach ($tri as $p) {
        $num = (int)$p['key'];
        $chemin = '';
        $dernier = null;
        foreach ($p['serie'] as $i => $v) {
            if ($v === null) continue;
            $chemin .= ($chemin === '' ? 'M' : 'L') . $f($x($i)) . ' ' . $f($y((float)$v));
            $dernier = [$i, (float)$v];
        }
        if ($chemin === '') continue;
        $slot = $choix[$num] ?? null;
        $svg[] = sprintf('<path class="evo-line%s" d="%s" data-numero="%d" data-acronyme="%s" data-nom="%s" data-points="%s"%s/>',
            $slot ? ' is-selected' : '', $chemin, $num, htmlspecialchars((string)$p['acronym'], ENT_QUOTES),
            htmlspecialchars((string)$p['name'], ENT_QUOTES),
            implode(',', array_map(static fn($v) => $v === null ? '' : $f((float)$v), $p['serie'])),
            $slot ? ' data-slot="' . (int)$slot . '"' : '');
        $fins[$num] = $dernier;
    }
    $svg[] = '</g>';

    // Acronymes : pilotes choisis → au bout de leur ligne, écartés s'ils se chevauchent ;
    // mode « Tout » → seulement là où il y a la place (dans l'ordre du classement), sans
    // déplacement ; les lignes groupées restent identifiables au survol et dans l'infobulle
    $voulus = [];
    foreach ($pilotes as $p) {
        $num = (int)$p['key'];
        if (isset($fins[$num]) && ($tout || isset($choix[$num]))) $voulus[$num] = $y($fins[$num][1]);
    }
    $places = $tout ? labels_select($voulus, 14) : labels_layout($voulus, 14, $h + 4, $H - $b);
    $svg[] = '<g class="evo-labels">';
    foreach ($tri as $p) {
        $num = (int)$p['key'];
        if (!isset($fins[$num])) continue;
        // Trait de rappel de la fin de la ligne vers son acronyme, quand celui-ci a été déplacé
        $yFin = $y($fins[$num][1]);
        $yEtiq = $places[$num] ?? $yFin;
        $svg[] = sprintf('<line class="evo-leader" x1="%s" y1="%s" x2="%s" y2="%s" data-numero="%d"%s/>',
            $f($x($fins[$num][0]) + 1), $f($yFin), $f($x($fins[$num][0]) + 6), $f($yEtiq), $num,
            isset($choix[$num]) && abs($yEtiq - $yFin) > 3 ? '' : ' hidden');
        $svg[] = sprintf('<text class="evo-label" x="%s" y="%s" data-numero="%d"%s>%s</text>',
            $f($x($fins[$num][0]) + 8), $f(($places[$num] ?? $y($fins[$num][1])) + 4), $num,
            isset($places[$num]) ? '' : ' hidden', htmlspecialchars((string)$p['acronym'], ENT_QUOTES));
    }
    $svg[] = '</g>';

    // Survol (script/championship-chart.js) : ligne verticale et points de la manche visée
    $svg[] = sprintf('<line class="evo-crosshair" y1="%d" y2="%d" hidden/><g class="evo-dots"></g>', $h, $H - $b);
    $svg[] = '</svg>';
    return implode("\n", $svg) . "\n";
}

/**
 * Icône (trait 1,5 px, 16 px) en SVG inline : pas de dépendance externe (CSP 'self').
 * $name : 'chevron-left' | 'chevron-right' | 'expand' | 'sun' | 'moon' | 'home' | 'calendar' | 'helmet' | 'trophy' | 'timer' | 'info' | 'refresh' | 'list'
 */
function icon(string $name): string
{
    static $paths = [
        'chevron-left'  => '<path d="m10 4-4 4 4 4"/>',
        'chevron-right' => '<path d="m6 4 4 4-4 4"/>',
        'expand'        => '<path d="M10 2.5h3.5V6M6 13.5H2.5V10M13.5 2.5 9 7M2.5 13.5 7 9"/>',
        'sun'           => '<circle cx="8" cy="8" r="3"/><path d="M8 1.5v1.5M8 13v1.5M1.5 8H3M13 8h1.5M3.4 3.4l1 1M11.6 11.6l1 1M3.4 12.6l1-1M11.6 4.4l1-1"/>',
        'moon'          => '<path d="M13.5 9.5A5.5 5.5 0 0 1 6.5 2.5a5.5 5.5 0 1 0 7 7Z"/>',
        'home'          => '<path d="M2.5 7 8 2.5 13.5 7v6a.5.5 0 0 1-.5.5H10v-4H6v4H3a.5.5 0 0 1-.5-.5Z"/>',
        'calendar'      => '<rect x="2.5" y="3.5" width="11" height="10" rx="1.5"/><path d="M2.5 6.5h11M5.5 2v3M10.5 2v3"/>',
        'helmet'        => '<path d="M2.5 12V9.5a5.5 5.5 0 0 1 11 0v1a1.5 1.5 0 0 1-1.5 1.5Z"/><path d="M8.5 6.5h4.6M8.5 6.5V9h5"/>',
        'trophy'        => '<path d="M5 2.5h6v3.5a3 3 0 0 1-6 0Z"/><path d="M5 4H3a2 2 0 0 0 2 3M11 4h2a2 2 0 0 1-2 3M8 9v3M5.5 13.5h5"/>',
        'timer'         => '<circle cx="8" cy="9" r="5"/><path d="M8 9V6.5M6.5 1.5h3"/>',
        'info'          => '<circle cx="8" cy="8" r="6"/><path d="M8 7.5v3.5M8 5h.01"/>',
        'refresh'       => '<path d="M13.5 8a5.5 5.5 0 1 1-1.6-3.9M13.5 2v3h-3"/>',
        'list'          => '<path d="M5.5 4h8M5.5 8h8M5.5 12h8M2.5 4h.01M2.5 8h.01M2.5 12h.01"/>',
    ];
    return '<svg class="icon icon--' . htmlspecialchars($name, ENT_QUOTES) . '" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Points : 25.0 → "25", 0.5 → "0,5", null → "".
 */
function format_points(?float $points): string
{
    if ($points === null) {
        return '';
    }
    return rtrim(rtrim(number_format($points, 1, ',', ''), '0'), ',');
}

/**
 * Points marqués sur un week-end : 25 → "+25", 0 → "".
 */
function format_points_gained(float $points): string
{
    return $points > 0 ? '+' . format_points($points) : '';
}

/**
 * Places gagnées ou perdues au championnat, en HTML : flèche + nombre, avec un texte
 * pour les lecteurs d'écran (l'information ne repose jamais sur la couleur seule).
 */
function format_positions_gained_html(?int $n): string
{
    if ($n === null || $n === 0) {
        return '<span class="ch-move ch-move--same"><span aria-hidden="true">=</span><span class="visually-hidden">Même place</span></span>';
    }
    $gain = $n > 0;
    $abs  = abs($n);
    return sprintf(
        '<span class="ch-move ch-move--%s"><span aria-hidden="true">%s%d</span><span class="visually-hidden">%s %d %s</span></span>',
        $gain ? 'up' : 'down', $gain ? '▲' : '▼', $abs, $gain ? 'Gagne' : 'Perd', $abs, $abs > 1 ? 'places' : 'place'
    );
}

// ---------------------------------------------------------
// Noms OpenF1 en français (table unique ; valeur inconnue : texte d'OpenF1)
// ---------------------------------------------------------

const SESSIONS_FR = [
    'Practice 1' => 'Essais libres 1', 'Practice 2' => 'Essais libres 2', 'Practice 3' => 'Essais libres 3',
    'Qualifying' => 'Qualifications', 'Sprint Qualifying' => 'Qualifications sprint', 'Sprint Shootout' => 'Qualifications sprint',
    'Sprint' => 'Sprint', 'Race' => 'Course',
    'Day 1' => 'Jour 1', 'Day 2' => 'Jour 2', 'Day 3' => 'Jour 3', 'Day 4' => 'Jour 4',
];

const SESSIONS_FR_COURT = [
    'Practice 1' => 'EL1', 'Practice 2' => 'EL2', 'Practice 3' => 'EL3',
    'Qualifying' => 'Qualif.', 'Sprint Qualifying' => 'Qualif. sprint', 'Sprint Shootout' => 'Qualif. sprint',
];

const PAYS_FR = [
    'Australia' => 'Australie', 'Austria' => 'Autriche', 'Azerbaijan' => 'Azerbaïdjan', 'Bahrain' => 'Bahreïn',
    'Belgium' => 'Belgique', 'Brazil' => 'Brésil', 'Canada' => 'Canada', 'China' => 'Chine', 'Hungary' => 'Hongrie',
    'Italy' => 'Italie', 'Japan' => 'Japon', 'Mexico' => 'Mexique', 'Monaco' => 'Monaco', 'Netherlands' => 'Pays-Bas',
    'Portugal' => 'Portugal', 'Qatar' => 'Qatar', 'Saudi Arabia' => 'Arabie saoudite', 'Singapore' => 'Singapour',
    'Spain' => 'Espagne', 'Turkey' => 'Turquie', 'United Arab Emirates' => 'Émirats arabes unis',
    'United Kingdom' => 'Royaume-Uni', 'United States' => 'États-Unis',
];

const GRANDS_PRIX_FR = [
    'Abu Dhabi' => 'd’Abu Dhabi', 'Australian' => 'd’Australie', 'Austrian' => 'd’Autriche', 'Azerbaijan' => 'd’Azerbaïdjan',
    'Bahrain' => 'de Bahreïn', 'Barcelona' => 'de Barcelone', 'Belgian' => 'de Belgique', 'British' => 'de Grande-Bretagne',
    'Canadian' => 'du Canada', 'Chinese' => 'de Chine', 'Dutch' => 'des Pays-Bas', 'Emilia Romagna' => 'd’Émilie-Romagne',
    'Hungarian' => 'de Hongrie', 'Italian' => 'd’Italie', 'Japanese' => 'du Japon', 'Las Vegas' => 'de Las Vegas',
    'Mexican' => 'du Mexique', 'Mexico City' => 'de Mexico', 'Miami' => 'de Miami', 'Monaco' => 'de Monaco',
    'Portuguese' => 'du Portugal', 'Qatar' => 'du Qatar', 'Saudi Arabian' => 'd’Arabie saoudite', 'Singapore' => 'de Singapour',
    'Spanish' => 'd’Espagne', 'São Paulo' => 'de São Paulo', 'Turkish' => 'de Turquie', 'United States' => 'des États-Unis',
];

/** « Practice 1 » → « Essais libres 1 » ; $court : libellé d'un onglet étroit (« EL1 »). */
function session_name_fr(?string $nom, bool $court = false): string
{
    $nom = (string)$nom;
    return ($court ? SESSIONS_FR_COURT[$nom] ?? null : null) ?? SESSIONS_FR[$nom] ?? $nom;
}

/** « United Kingdom » → « Royaume-Uni ». */
function country_name_fr(?string $nom): string
{
    return PAYS_FR[(string)$nom] ?? (string)$nom;
}

/** « Singapore Grand Prix » → « Grand Prix de Singapour ». */
function meeting_name_fr(?string $nom): string
{
    $nom = (string)$nom;
    if ($nom === 'Pre-Season Testing') return 'Essais de pré-saison';
    $lieu = str_ends_with($nom, ' Grand Prix') ? substr($nom, 0, -strlen(' Grand Prix')) : null;
    return $lieu !== null && isset(GRANDS_PRIX_FR[$lieu]) ? 'Grand Prix ' . GRANDS_PRIX_FR[$lieu] : $nom;
}

// ---------------------------------------------------------
// Résultats et ruban de pneus (DESIGN.md, sections 5 et 8)
// ---------------------------------------------------------

/**
 * Statut d'un pilote en toutes lettres, ou null s'il a simplement fini.
 * $r : ligne de f1_get_meeting_results(). Sans cause fournie : « Non classé », jamais deviné.
 */
function format_result_status(array $r): ?string
{
    $tours = $r['laps'] ?? null;
    return match ($r['status']) {
        'dnf' => $r['position'] !== null ? 'Abandon, classé'
            : ($tours === null ? 'Abandon' : 'Abandon, ' . $tours . "\u{00A0}" . ($tours > 1 ? 'tours' : 'tour')),
        'dns' => 'Non partant',
        'dsq' => 'Disqualifié',
        'unclassified' => 'Non classé',
        default => null,
    };
}

/**
 * Nom d'un pilote précédé de la barre de son écurie, en lien vers sa fiche si $href est donné.
 * $p : name, first_name, last_name, second_car. $note : petit texte sous le nom (statut…).
 */
function driver_name_html(array $p, ?string $href = null, string $note = ''): string
{
    $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES);
    $nom = ($p['last_name'] ?? '') !== '' ? $p['last_name'] : $p['name'];
    $prenom = ($p['first_name'] ?? '') !== '' && $nom !== $p['name'] ? '<span class="res-prenom">' . $h($p['first_name']) . ' </span>' : '';
    $balise = $href !== null ? 'a' : 'span';
    return '<' . $balise . ' class="res-pilote"' . ($href !== null ? ' href="' . $h($href) . '"' : '') . '>'
        . '<span class="team-bar' . (!empty($p['second_car']) ? ' team-bar--2' : '') . '" aria-hidden="true"></span>'
        . '<span class="res-nom">' . $prenom . $h($nom) . ($note !== '' ? '<small>' . $h($note) . '</small>' : '') . '</span></' . $balise . '>';
}

/** Drapeau et nom d'un Grand Prix, en lien vers sa page. $r : meeting_key, meeting_name, country_code. */
function meeting_link_html(array $r): string
{
    $drapeau = country_flag_path($r['country_code'] ?? null);
    return '<a class="gp-link" href="grandprix.php?meeting_key=' . (int)$r['meeting_key'] . '">'
        . ($drapeau ? '<img class="flag" src="' . htmlspecialchars($drapeau, ENT_QUOTES) . '" alt="" width="28" height="21" loading="lazy">' : '')
        . '<span>' . htmlspecialchars(meeting_name_fr($r['meeting_name'] ?? null) ?: 'Grand Prix', ENT_QUOTES) . '</span></a>';
}

/** Donnée absente : tiret visible, texte pour les lecteurs d'écran (DESIGN.md, section 5). */
function absent_html(): string
{
    return '<span class="is-absent"><span aria-hidden="true">—</span><span class="visually-hidden">Donnée absente</span></span>';
}

/** Message d'erreur avec le bouton « Réessayer » ($url : la même page). */
function retry_notice_html(string $message, string $url, string $role = 'alert'): string
{
    return '<div class="notice notice--action" role="' . htmlspecialchars($role, ENT_QUOTES) . '"><p>' . htmlspecialchars($message, ENT_QUOTES)
        . '</p><a class="btn btn--secondary btn--small" href="' . htmlspecialchars($url, ENT_QUOTES) . '">Réessayer</a></div>';
}

/**
 * Bande de la saison : une encoche par manche numérotée, puis la légende des états présents.
 * La bande est décorative pour les lecteurs d'écran : l'avancement est écrit à côté.
 */
function season_strip_html(array $meetings): string
{
    $noms = ['past' => 'Courue', 'live' => 'En cours', 'next' => 'Prochaine', 'upcoming' => 'À venir'];
    $encoches = $legende = '';
    $vus = [];
    foreach ($meetings as $m) {
        if ($m['round'] === null) continue;
        $vus[$m['state']] = true;
        $encoches .= sprintf('<li class="is-%s" title="%s">%d</li>', htmlspecialchars($m['state'], ENT_QUOTES),
            htmlspecialchars($m['round'] . '. ' . ($m['meeting_label'] ?? ''), ENT_QUOTES), $m['round']);
    }
    foreach ($noms as $etat => $nom) {
        if (isset($vus[$etat])) $legende .= '<li><span class="season-cle is-' . $etat . '"></span>' . $nom . '</li>';
    }
    return '<div aria-hidden="true"><ol class="season-strip">' . $encoches . '</ol>'
        . (count($vus) > 1 ? '<ul class="res-legende">' . $legende . '</ul>' : '') . '</div>';
}

/** Légende d'un tableau à ruban : seulement les gommes présentes, et la croix d'abandon. */
function tyre_legend_html(array $stints, bool $abandons = false): string
{
    $noms = ['soft' => 'Tendre', 'medium' => 'Medium', 'hard' => 'Dur', 'intermediate' => 'Intermédiaire', 'wet' => 'Pluie'];
    $vues = array_unique(array_merge([], ...array_map(static fn($l) => array_column($l, 'compound'), array_values($stints))));
    $html = '';
    foreach (PNEUS as $g => [$lettre]) {
        if (in_array($g, $vues, true)) {
            $html .= '<li><span class="tyre tyre--' . $g . '" aria-hidden="true">' . $lettre . '</span>' . $noms[$g] . '</li>';
        }
    }
    if (in_array(null, $vues, true)) {
        $html .= '<li><span class="tyre" aria-hidden="true">?</span>Pneu inconnu</li>';
    }
    if ($abandons) {
        $html .= '<li><svg class="ruban-croix" viewBox="0 0 14 14" aria-hidden="true" focusable="false"><path d="M3 3l8 8M11 3l-8 8"/></svg>Abandon</li>';
    }
    return '<ul class="res-legende" aria-label="Légende des pneus">' . $html . '</ul>';
}

/** Gommes : [lettre, nom au pluriel, variante CSS (.tyre--…, .ruban-seg--…)]. */
const PNEUS = [
    'soft' => ['S', 'tendres'], 'medium' => ['M', 'mediums'], 'hard' => ['H', 'durs'],
    'intermediate' => ['I', 'intermédiaires'], 'wet' => ['W', 'pluie'],
];

/** Badge pneu : lettre visible, nom lu par les lecteurs d'écran. */
function tyre_badge_html(?string $gomme): string
{
    [$lettre, $nom] = PNEUS[$gomme] ?? ['?', 'pneu inconnu'];
    return '<span class="tyre' . (isset(PNEUS[$gomme]) ? ' tyre--' . $gomme : '') . '"><span aria-hidden="true">' . $lettre
        . '</span><span class="visually-hidden">' . $nom . '</span></span>';
}

/** Équivalent texte d'un ruban : « Tendres tours 1 à 32, mediums tours 33 à 62 ». */
function stints_text(array $relais): string
{
    $morceaux = array_map(static function (array $r): string {
        $nom = PNEUS[$r['compound']][1] ?? 'pneus inconnus';
        return $nom . ($r['lap_start'] === $r['lap_end']
            ? ' tour ' . $r['lap_start']
            : ' tours ' . $r['lap_start'] . ' à ' . $r['lap_end']);
    }, $relais);
    return ucfirst(implode(', ', $morceaux));
}

/**
 * Ruban de pneus d'un pilote (SVG) : un segment par train, axe commun de $total tours.
 * Positions en pourcentage : le ruban suit la largeur de sa colonne, sans style en ligne (CSP).
 * La lettre n'est écrite que si le segment fait au moins 6 % de l'axe (16 px sur le plus
 * petit ruban affiché). $abandonApres : tour de l'abandon (croix), null si le pilote a fini.
 */
function stint_ribbon_svg(array $relais, int $total, ?int $abandonApres = null): string
{
    $pct = static fn(float $v): string => rtrim(rtrim(sprintf('%.3f', $v / max(1, $total) * 100), '0'), '.') . '%';
    $svg = '';
    foreach ($relais as $r) {
        $debut = min($r['lap_start'] - 1, $total);
        $duree = min($r['lap_end'], $total) - $debut;
        if ($duree <= 0) continue;
        $gomme = isset(PNEUS[$r['compound']]) ? $r['compound'] : null;
        $svg .= '<svg class="ruban-seg ruban-seg--' . ($gomme ?? 'inconnu') . '" x="' . $pct($debut) . '" width="' . $pct($duree) . '" height="100%">'
            . '<rect width="100%" height="100%" rx="2"/>'
            . ($duree / $total >= 0.06 ? '<text x="7" y="50%" dy="0.36em">' . (PNEUS[$gomme][0] ?? '?') . '</text>' : '')
            . '</svg>';
    }
    if ($abandonApres !== null) {
        $svg .= '<svg class="ruban-croix" x="' . $pct(min($abandonApres, $total)) . '" y="50%" width="12" height="12" overflow="visible">'
            . '<path d="M3 -4l8 8M11 -4l-8 8"/></svg>';
    }
    return '<svg class="ruban" width="100%" aria-hidden="true" focusable="false">' . $svg . '</svg>';
}

/** Graduations du ruban : premier tour, milieu, dernier tour. */
function ribbon_axis_svg(int $total): string
{
    return '<svg class="ruban-axe" width="100%" aria-hidden="true" focusable="false">'
        . '<text x="0" y="12">Tour 1</text>'
        . '<text x="50%" y="12" text-anchor="middle">' . (int)round($total / 2) . '</text>'
        . '<text x="100%" y="12" text-anchor="end">' . $total . '</text></svg>';
}

// ---------------------------------------------------------
// iCalendar (RFC 5545) : export des sessions vers un agenda
// ---------------------------------------------------------

/**
 * Échappe un texte iCalendar : antislash, point-virgule, virgule, retours à la ligne.
 */
function ics_escape(string $texte): string
{
    $texte = str_replace(["\r\n", "\r"], "\n", $texte);
    return strtr($texte, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\n" => '\n']);
}

/**
 * Replie une ligne à 75 octets maximum (suite précédée d'une espace), sans couper
 * un caractère UTF-8 en deux.
 */
function ics_fold(string $ligne): string
{
    $morceaux = [];
    $limite = 75;
    while (strlen($ligne) > $limite) {
        $coupe = $limite;
        // Ne pas couper au milieu d'un caractère multi-octets (octets de continuation 10xxxxxx)
        while ($coupe > 0 && (ord($ligne[$coupe]) & 0xC0) === 0x80) {
            $coupe--;
        }
        $morceaux[] = substr($ligne, 0, $coupe);
        $ligne = substr($ligne, $coupe);
        $limite = 74; // la ligne de suite commence par une espace
    }
    $morceaux[] = $ligne;
    return implode("\r\n ", $morceaux);
}

/**
 * Construit un fichier iCalendar complet (lignes CRLF, repliées).
 * $evenements : liste de [uid, start (ISO 8601), end, summary, location, description, url, cancelled].
 * Les heures sont écrites en UTC : l'agenda les affiche dans le fuseau de l'utilisateur.
 */
function ics_build_calendar(string $nom, array $evenements): string
{
    $utc = static fn(?string $iso): string =>
        (new DateTime((string)$iso))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $maintenant = gmdate('Ymd\THis\Z');

    $lignes = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//F1 Tracker//Calendrier F1//FR',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . ics_escape($nom),
        // Abonnement : l'agenda vérifie les changements (horaires, annulations) toutes les 6 h
        'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
        'X-PUBLISHED-TTL:PT6H',
    ];

    foreach ($evenements as $e) {
        $lignes[] = 'BEGIN:VEVENT';
        $lignes[] = 'UID:' . ics_escape((string)$e['uid']);
        $lignes[] = 'DTSTAMP:' . $maintenant;
        $lignes[] = 'DTSTART:' . $utc($e['start']);
        $lignes[] = 'DTEND:' . $utc($e['end']);
        $lignes[] = 'SUMMARY:' . ics_escape(($e['cancelled'] ? 'Annulée : ' : '') . $e['summary']);
        if (!empty($e['location']))    $lignes[] = 'LOCATION:' . ics_escape($e['location']);
        if (!empty($e['description'])) $lignes[] = 'DESCRIPTION:' . ics_escape($e['description']);
        if (!empty($e['url']))         $lignes[] = 'URL:' . $e['url'];
        $lignes[] = 'STATUS:' . ($e['cancelled'] ? 'CANCELLED' : 'CONFIRMED');
        $lignes[] = 'TRANSP:TRANSPARENT'; // n'occupe pas l'agenda (on peut regarder en travaillant)
        $lignes[] = 'END:VEVENT';
    }
    $lignes[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('ics_fold', $lignes)) . "\r\n";
}

/**
 * URL absolue du site pour un chemin (liens dans les fichiers .ics, abonnement).
 * L'hôte vient de la requête : il est validé pour éviter toute injection d'en-tête.
 */
function site_url(string $chemin): string
{
    $hote = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/i', $hote)) {
        $hote = 'localhost';
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $dossier = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    // Depuis api/, le site est un niveau au-dessus
    $dossier = preg_replace('#/api$#', '', $dossier);
    return ($https ? 'https' : 'http') . '://' . $hote . $dossier . '/' . ltrim($chemin, '/');
}
