<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Conversion des images en WebP (ligne de commande uniquement)
|--------------------------------------------------------------------------
|   php tools/convertir-images.php
|
| - img/circuits/*.png|jpg  → .webp à la même taille, qualité 82
|   (dessins au trait : aucune différence visible, ~ -75 % de poids)
| - img/drapeaux/*.png|jpg  → .webp 56 × 56 px, qualité 85
|   (affichés en 20 à 28 px : 56 px couvre les écrans haute densité)
| Le fichier source est supprimé une fois le WebP écrit. Les pages ne
| cherchent que des .webp (circuit_image_path(), country_flag_path()).
| Prérequis : PHP avec GD compilé avec WebP (imagewebp).
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!function_exists('imagewebp')) {
    fwrite(STDERR, "GD sans prise en charge du WebP : impossible de convertir.\n");
    exit(1);
}

$racine = dirname(__DIR__);
$lots = [
    'img/circuits' => ['taille' => null, 'qualite' => 82],
    'img/drapeaux' => ['taille' => 56, 'qualite' => 85],
];

$total = 0;
foreach ($lots as $dossier => $options) {
    foreach (glob("$racine/$dossier/*.{png,jpg,jpeg}", GLOB_BRACE) ?: [] as $source) {
        $image = str_ends_with(strtolower($source), '.png') ? imagecreatefrompng($source) : imagecreatefromjpeg($source);
        if ($image === false) {
            fwrite(STDERR, "Illisible : $source\n");
            continue;
        }
        imagepalettetotruecolor($image);

        if ($options['taille'] !== null) {
            $cote   = $options['taille'];
            $reduit = imagecreatetruecolor($cote, $cote);
            imagealphablending($reduit, false);
            imagesavealpha($reduit, true);
            imagefill($reduit, 0, 0, imagecolorallocatealpha($reduit, 0, 0, 0, 127));
            imagecopyresampled($reduit, $image, 0, 0, 0, 0, $cote, $cote, imagesx($image), imagesy($image));
            $image = $reduit;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        $cible = preg_replace('/\.(png|jpe?g)$/i', '.webp', $source);
        if (!imagewebp($image, $cible, $options['qualite'])) {
            fwrite(STDERR, "Échec de l'écriture : $cible\n");
            continue;
        }
        printf("%-40s %6.1f Ko → %6.1f Ko\n", substr($cible, strlen($racine) + 1),
            filesize($source) / 1024, filesize($cible) / 1024);
        unlink($source);
        $total++;
    }
}
echo "$total image(s) convertie(s).\n";
