<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Contrôle des tokens de design (ligne de commande uniquement)
|--------------------------------------------------------------------------
| php tools/verifier-tokens.php [dossier]
| - Couleurs en dur hors des blocs :root de style.css (CSS, pages, JS)
| - Variables CSS utilisées sans être définies (sauf valeur de repli)
| Code de sortie : 0 si tout est conforme, 1 sinon. Règles : DESIGN.md
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$racine = rtrim($argv[1] ?? dirname(__DIR__), '/');

// Seules exceptions : là où une variable CSS ne peut pas être lue
const EXCEPTIONS = [
    'includes/header.php' => '/<meta name="theme-color"/',        // barre du navigateur
    'lib/text.php'        => "/CIRCUIT_COULEURS =|^\s*'secteurs' =>/", // plans SVG chargés en <img>
];

const COULEUR = '/(?<![&\w])#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})(?![\w-])'
    . '|\b(?:rgb|hsl)a?\(\s*[\d.]|\b(?:oklch|oklab|lch|lab|hwb)\(\s*[\d.]/i';
const COULEUR_NOMMEE = '/\b(?:white|black|red|green|blue|yellow|orange|gr[ae]y|silver|purple|pink|brown|gold|navy|teal)\b(?!-)/i';

/** Remplace les commentaires par des espaces, sans changer les numéros de ligne. */
function sans_commentaires(string $code, bool $lignes): string
{
    $motif = $lignes ? '~/\*.*?\*/|(?<![:\'"\w])//[^\n]*|<!--.*?-->~s' : '~/\*.*?\*/~s';
    return preg_replace_callback($motif, static fn($m) => preg_replace('/[^\n]/', ' ', $m[0]), $code);
}

$ligne = static fn(string $code, int $position): int => substr_count($code, "\n", 0, $position) + 1;
$erreurs = [];
$cheminCss = $racine . '/style.css';
if (!is_file($cheminCss)) {
    fwrite(STDERR, "style.css introuvable dans $racine\n");
    exit(1);
}
$css = sans_commentaires((string)file_get_contents($cheminCss), false);

// 1) CSS : une couleur n'est permise que dans un token (--nom) d'un bloc :root
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $blocs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
foreach ($blocs as $bloc) {
    $estRacine = str_starts_with(trim($bloc[1][0]), ':root');
    preg_match_all('/([\w-]+)\s*:\s*([^;]+)/', $bloc[2][0], $declarations, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($declarations as $d) {
        [$propriete, $valeur] = [$d[1][0], $d[2][0]];
        if ($estRacine && str_starts_with($propriete, '--')) continue;
        $sansVariables = preg_replace('/--[\w-]+/', '', $valeur);
        if (preg_match(COULEUR, $sansVariables) || preg_match(COULEUR_NOMMEE, $sansVariables)) {
            $erreurs[] = 'style.css:' . $ligne($css, $bloc[2][1] + $d[1][1])
                . " couleur en dur : $propriete: " . trim($valeur);
        }
    }
}

// 2) Pages PHP, gabarits et scripts
$fichiers = array_merge(
    glob($racine . '/*.php') ?: [],
    glob($racine . '/includes/*.php') ?: [],
    glob($racine . '/script/*.js') ?: [],
    glob($racine . '/lib/text.php') ?: []
);
$sources = $css;
foreach ($fichiers as $fichier) {
    $nom  = substr($fichier, strlen($racine) + 1);
    $code = sans_commentaires((string)file_get_contents($fichier), true);
    $sources .= "\n" . $code;
    foreach (explode("\n", $code) as $i => $texte) {
        if (isset(EXCEPTIONS[$nom]) && preg_match(EXCEPTIONS[$nom], $texte)) continue;
        // Une ancre (href="#…") n'est pas une couleur
        $texte = preg_replace('/href="[^"]*"/', '', $texte);
        if (preg_match(COULEUR, $texte, $m)) {
            $erreurs[] = "$nom:" . ($i + 1) . ' couleur en dur : ' . $m[0];
        }
    }
}

// 3) Variables utilisées mais jamais définies (CSS, ou setProperty en JS)
preg_match_all('/(?<![\w-])(--[\w-]+)\s*:/', $css, $definies);
preg_match_all('/setProperty\(\s*[\'"](--[\w-]+)/', $sources, $poseesEnJs);
$connues = array_flip(array_merge($definies[1], $poseesEnJs[1]));
foreach (array_merge([$cheminCss], $fichiers) as $fichier) {
    $code = $fichier === $cheminCss ? $css : sans_commentaires((string)file_get_contents($fichier), true);
    preg_match_all('/var\(\s*(--[\w-]+)\s*(,)?/', $code, $usages, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($usages as $u) {
        $repli = isset($u[2]);
        if (!$repli && !isset($connues[$u[1][0]])) {
            $erreurs[] = substr($fichier, strlen($racine) + 1) . ':' . $ligne($code, $u[0][1])
                . ' variable non définie : ' . $u[1][0];
        }
    }
}

foreach ($erreurs as $e) {
    echo $e, "\n";
}
echo $erreurs ? count($erreurs) . " problème(s)\n" : "Tokens : aucun problème\n";
exit($erreurs ? 1 : 0);
