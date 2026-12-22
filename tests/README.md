# Tests de F1 Tracker

Tous les tests tournent en local, sans clé d'API. Le dossier `tests/` n'est jamais servi par le site (`.htaccess`, et les scripts refusent de répondre hors ligne de commande).

```bash
bash tests/run.sh            # unitaires, contrastes, HTTP, navigateur
bash tests/run.sh --reel     # + vérification avec les vraies données OpenF1 (réseau requis)
```

| Suite | Commande | Prérequis |
|---|---|---|
| Unitaires | `php tests/unit.php` | PHP 8.1+ |
| Contrastes | `python3 tests/contrast.py` | Python 3 |
| HTTP | `bash tests/http.sh` | PHP, curl, flock |
| Navigateur | `node tests/e2e.js` | Node, Playwright + Chromium, axe-core (`npm install` à la racine) |
| Apache (.htaccess) | `bash tests/apache.sh` | Apache 2.4 (`apt install apache2`) ; suite ignorée s'il est absent |
| Données réelles | `php tests/real-data.php` | Accès à api.openf1.org |

Les suites HTTP et navigateur lancent leur propre fausse API (`tests/mock-openf1.php`), qui imite OpenF1 jusque dans ses filtres (égalité, bornes `>=` / `<=`) et son 404 « No results found » quand rien ne correspond, et le site avec le serveur intégré de PHP. Elles utilisent les variables `F1_OPENF1_BASE_URL` et `F1_CACHE_DIR` et un dossier de cache temporaire. Si un port est déjà pris, elles s'arrêtent avec le code 2.

Derrière un proxy sortant, PHP utilise la variable standard `https_proxy`. Si ce proxy présente son propre certificat, indiquez-le avec `SSL_CERT_FILE`.

## Plan de tests et résultats attendus

### Unitaires (`unit.php`)

| Id | Vérification | Résultat attendu |
|---|---|---|
| U1–U3 | Plage d'un week-end (un mois, deux mois, deux années) | `11–13 déc. 2026`, `28 mars – 1 avr. 2026`, `30 déc. 2026 – 2 janv. 2027` |
| U4 | Décalages GMT OpenF1 | `-05:00:00` → −300 min, `04:00:00` → 240, vide ou invalide → 0 |
| U5 | Slug | `São Paulo` → `sao-paulo` |
| U6 | Plans de circuit | `yas-marina-circuit` → `img/circuits/yas-marina-circuit.svg`, inconnu → `null` |
| U6b | Tracé (`circuit_trace_compute`) | Cercle de 1 257 m en 100 s : ~209 points (un tous les 6 m), limites de secteur à 30 % et 65 % ; 15 s sans position (trou de 190 m) → `null` (échouait avant la vérification sur les positions brutes) ; moins de 100 positions → `null` |
| U6c | Plan SVG (`circuit_svg`) | Cadre 1080 × 608, une piste, 3 lignes de secteur aux bonnes couleurs, 3 étiquettes « SECTEUR n », damier de 12 cases ; aucun `<script>`, `<text>`, `<foreignObject>`, lien ni gestionnaire d'événement |
| U7c | Pilotes par écurie (`drivers_by_team`) | Écuries dans l'ordre des constructeurs (Y, X), pilotes dans l'ordre du championnat (3 avant 1), pilote sans écurie → « Écurie inconnue » en dernier |
| U7 | Drapeaux | `ITA` → `it.webp`, `UAE` → `ae.webp`, `XXX` ou `../../etc` → `null` |
| U7b | `asset()` | `style.css` → `style.css?v=<date de modification>`, fichier absent → chemin inchangé |
| U8c | Évolution (`championship_progression_compute`) | Sprint puis course → dernière séance comptée ; pilote absent → points repris (42) ; arrivé en cours → `null` avant |
| U8d | `labels_layout` | Écart de 14 ; étiquettes remontées pour rester dans le cadre |
| U8e | `championship_chart_svg` | 3 lignes, 1 mise en avant (emplacement 1), 1 acronyme visible, nom échappé, aucun script |
| U8f | Mode « Tout » | `is-tout` ; 10 pilotes espacés + 15 groupés → 11 acronymes, au bout de leur ligne, écart ≥ 12, aucun trait de rappel, aucune couleur de série |
| U8g | `team_season_compute` | Bilan cumulé (1 victoire, 3 podiums, 1 pole, 1 abandon, meilleur 1, 2 GP) ; meilleur résultat par GP (abandon ignoré : P5 de BBB), points sprint compris (8,5), GP sans pilote → absent |
| U8h | `team_news_query` | « Red Bull Racing » → `"Red Bull" F1`, « Haas F1 Team » → `"Haas" F1`, « Racing Bulls », « Ferrari » |
| U8i | `news_parse_rss` | Tri par date, suffixe « - Média » retiré, lien `javascript:` écarté, doublon retiré, titre avec `<script>` gardé en texte (échappé à l'affichage), flux illisible → `[]` |
| U8j | `format_relative_fr` | à l'instant, il y a 5 h, hier, il y a 4 jours, 2 déc., 20 nov. 2025 |
| U8k | `stints_merge` | Un même train découpé par OpenF1 → un seul relais ; gommes inconnues jamais fusionnées ; chevauchement corrigé |
| U8l | `stint_ribbon_svg`, `stints_text` | Segments en %, lettre absente sous 6 % de l'axe, croix d'abandon, équivalent texte |
| U8m | `format_result_status` | Abandon et ses tours, abandon classé, disqualifié, non partant, « Non classé » sans cause |
| U8n | Noms en français | Sessions, pays, Grands Prix ; texte d'OpenF1 si inconnu |
| U8o | Nom de pilote | Échappé, prénom à part, barre évidée du coéquipier, lien facultatif |
| U8p | Fiche écurie, abandon classé | Position 18 gardée, avec le nom du pilote |
| U8 | Couleur d'écurie | `3671C6` → `#3671c6`, valeur non hexadécimale → `null` |
| U8b | Formatage des résultats | `86.381` → `1:26.381`, `5256.635` → `1:27:36.635`, `+1 LAP` → `+1 tour`, `+2 LAPS` → `+2 tours`, `0.5` pt → `0,5` |
| U9 | État de piste | Safety car → jaune, drapeau rouge → rouge, aucun message → « Clair » |
| U9b | Championnat (week-end avec sprint) | Points du sprint et de la course cumulés (+33), places gagnées ou perdues, écart au leader |
| U9h | Faits marquants | Meilleur tour, vitesse de pointe, arrêt le plus court (temps à l'arrêt < 1,5 s ignoré), total des dépassements et pilote qui en a fait le plus |
| U9i | Faits marquants avant 2025 | Temps dans la voie des stands, passages du 1er tour ignorés (drapeau rouge) ; données absentes → `null` |
| U9d | iCalendar : échappement | `,` `;` `\` et retour à la ligne échappés |
| U9e | iCalendar : repli des lignes | 75 octets maximum, aucun caractère UTF-8 coupé, texte reconstitué à l'identique |
| U9f | iCalendar : fichier complet | 2 événements, heures converties en UTC, « Annulée : » + `STATUS:CANCELLED`, fins de ligne CRLF uniquement |
| U9g | URL du site | Hôte invalide (injection d'en-tête) remplacé par `localhost`, dossier `api/` retiré |
| U9c | Affichage du championnat | `+33`, rien pour 0 point ; ▲1 « Gagne 1 place », ▼2 « Perd 2 places », « Même place » |
| U10 | Session suivie | En cours, sinon la prochaine, sinon la dernière |
| U10b | Session suivie | Une session annulée n'est jamais choisie |
| U11 | Durées de vie du cache | Terminé → 30 j, à venir → 1 h, saisons → 12 h, en cours → 15 s, vide → 5 min |
| U12 | Cache | 1er appel : réseau. 2e appel : cache frais, sans appel |
| U13 | Cache périmé | Servi tout de suite, sans appel réseau |
| U14 | Rafraîchissement | La nouvelle donnée remplace l'ancienne |
| U15–U16 | Rafraîchissement en échec | Données gardées, échec noté, date de secours fournie |
| U17–U18 | Fichier de cache | Commence par `<?php exit; ?>` ; exécuté directement, il ne renvoie rien |
| U19 | Fichier corrompu | Ignoré |
| U20 | Panne sans copie | Exception, la page affiche son message d'erreur |
| U21–U22 | Démo terminée | 57/57 tours, tous les pilotes ont bouclé 57 tours |
| U23–U24 | Démo en cours | 20 pilotes, positions 1 à 20, écarts croissants depuis 0, composés et couleurs valides |
| U25 | Démo, tour forcé | Le tour forcé est respecté |
| U26 | Démo à venir | Grille de 20 pilotes, aucun tour |

### HTTP (`http.sh`)

| Id | Vérification | Résultat attendu |
|---|---|---|
| H1 | Les 11 pages principales | 200 |
| H2 | Grand Prix sans clé ou avec une clé invalide | 400 |
| H3 | Grand Prix inconnu | 200 et message « Aucun Grand Prix ne correspond » |
| H3b | Grand Prix annulé dans le calendrier | Ligne « Annulé », sans numéro, absent de la bande de saison |
| H3c | Page d'un Grand Prix annulé | Avis « Ce Grand Prix est annulé », 5 sessions « Annulée » |
| H3d | Page d'un GP passé | 5 onglets, la course par défaut, le vainqueur en tête |
| H3e | Course et qualifications (`?session=`) | 25 points au vainqueur, « Abandon, 12 tours », « +1 tour », Q1/Q2/Q3, « Non classé » |
| H3j | Grille et pneus d'une course | 19 rubans, train découpé fusionné, gomme inconnue, relais absents, croix d'abandon |
| H3k | `?session=` | Inconnue → session par défaut ; à venir → date de la session, aucun tableau |
| H3f | GP à venir ou annulé | Aucune section « Résultats » |
| H3g | Championnat | 20 pilotes, 10 écuries, « après la manche 7 sur 8 », pas encore de champion |
| H3h | Championnat après le dernier GP | Le pilote 2 prend la tête : ▲1 et ▼1, +25 points |
| H3i | Championnat, autres cas | Saison précédente : deux champions (pilotes, constructeurs) ; GP inconnu → dernier GP couru ; saison sans course → message |
| H24 | API faits marquants | Meilleur tour P03 (79,5 s, tour 2), vitesse P05 (335 km/h), arrêt P07 (2,1 s), 12 dépassements dont 5 par P04 |
| H25 | API faits marquants, erreurs | Sans session → 400 ; essais, course à venir ou annulée → 404 |
| H26 | Bloc faits marquants | Sur la course d'un GP passé (4 tuiles), absent d'un GP à venir |
| H27 | Fiche pilote (P02) | 1er au championnat, 3 victoires, 7 podiums, 0 pole, 0 abandon, sur 7 courses |
| H28 | Fiche pilote (P20) et liens | 7 abandons ; liens vers les fiches depuis le championnat (20) et depuis les résultats d'un GP |
| H29 | Fiche pilote, erreurs | Sans numéro → 400 ; pilote sans résultat → 404 et message |
| H31a | Page des pilotes | 20 liens vers les fiches, 10 écuries, dans le même ordre que le championnat des constructeurs |
| H31e | Onglet « Pilotes » | Présent sur les 11 pages, actif sur la liste et sur une fiche pilote |
| H31f | Saison invalide, retour | `?year=abc` → 200 (saison par défaut) ; la fiche renvoie vers la liste de sa saison |
| H38 | Évolution du championnat | 20 lignes, 5 pilotes mis en avant par défaut, tableau 20 pilotes × 7 manches |
| H38b | Choix des pilotes | `?pilotes=12,30` → 2 ; inconnus ignorés → 1 ; 10 demandés → 8 ; vide → 0 ; `pilotes[]` (formulaire sans JS) → 2 |
| H38c | Couleurs | Emplacements dans l'ordre du choix (n° 30 → 1, n° 12 → 2) |
| H38d | « Tout » | `?pilotes=tout` → `is-tout`, 1 à 19 acronymes (là où il y a la place), aucune ligne en couleur ; lien « Tout » présent |
| H39 | Pilotes et écuries | Titre et `<h1>` « Pilotes et écuries », 10 liens vers `team.php` |
| H39b | Fiche Écurie 1 | 200 ; 2 pilotes ; 7 GP ; 8 actualités, la plus récente « Article 3 » après le titre piégé ; 8 liens `target="_blank" rel="noopener noreferrer"` ; aucun `javascript:` ; `<script>` du titre échappé |
| H39c | Erreurs | Sans nom → 400 ; écurie inconnue → 404 + « Aucune écurie… » ; nom piégé jamais renvoyé tel quel |
| H39d | Flux en panne | Page 200, « actualités ne sont pas disponibles », pilotes affichés |
| H40 | Accueil | Podium de la dernière course : 3 pilotes, 3 rubans, légende, lien vers la session ; prochain Grand Prix |
| H41 | Noms OpenF1 | Aucun nom anglais de Grand Prix ou de session sur 6 pages et dans l'agenda |
| H42 | Cache vide, OpenF1 à 1 s par appel | 9 pages répondent en moins de 400 ms avec la page d'attente |
| H42b | Page d'attente, garde-fous | `api/` reste en JSON ; paramètre piégé échappé ; `Cache-Control: no-store` |
| H43 | `tools/prechauffer.php` | Code 0, aucune sortie ; 8 pages s'affichent ensuite sans page d'attente |
| H30 | OpenF1 « No results found » (404) | Traité comme une liste vide : saison sans GP → 200 et `[]` (avant la correction, H3, H3i et H21 échouaient aussi) |
| H19 | Agenda d'un GP | `text/calendar` en pièce jointe, 5 sessions, identifiants (UID) stables d'un appel à l'autre |
| H20 | Abonnement à la saison | 48 sessions dont 5 annulées ; « courses seulement » : 9 |
| H21 | Agenda, erreurs | Sans paramètre → 400, GP inconnu → 404, en texte simple |
| H22 | Agenda, en-tête `Host` malveillant | Jamais recopié dans les liens |
| H23 | Boutons agenda | Présent sur un GP à venir, absent d'un GP passé ; calendrier avec deux abonnements `webcal://` |
| H4 | API statut sans `session_key` | 400 et `{"data":null,"error":"…"}` |
| H5–H6 | API classement | 404 hors démo, 20 pilotes en démo |
| H7 | API saisons | JSON contenant l'année en cours |
| H8 | Paramètres malveillants (`<script>`, `<b>`) | Jamais renvoyés tels quels |
| H9 | HTML rendu | Aucun script ni style en ligne (CSP `'self'`) |
| H10 | `.htaccess` | Bloque `cache/` et `tests/` |
| H10b | `.htaccess` | Bloque `node_modules/`, `package.json` et `package-lock.json` (outils de test) |
| H11–H12 | Fichiers de cache | `.php` avec garde ; demandés par le web, corps vide |
| H13 | Cache frais | Réponse en moins de 100 ms |
| H14 | Cache périmé, OpenF1 à 2 s | Page en moins de 300 ms (repli `Content-Length` sans PHP-FPM) |
| H14b | Après H14 | Le cache est rafraîchi en arrière-plan |
| H15 | OpenF1 en panne, avec cache | Moins de 300 ms et mention « Affichage des données du JJ/MM à HH:MM » |
| H16 | OpenF1 muette, sans cache | Abandon en 3 s environ et message d'erreur |
| H17 | `cache/` | Ignoré par git |
| H18 | Code suivi | Aucun secret |
| H31 | Images | `img/circuits` : uniquement des SVG ; `img/drapeaux` : uniquement des WebP (et la licence de flag-icons) ; aucun PNG ou JPEG référencé par les pages |
| H32 | Poids et contenu des images | 26 plans SVG ≤ 20 Ko sans contenu actif ; 21 drapeaux WebP ≤ 3 Ko |
| H32b | Page d'un GP | Le plan affiché est le SVG du circuit |
| H32c | Drapeaux flag-icons | Tous en 56 × 42 (4:3), licence MIT présente (`LICENSE-flag-icons.txt`), flag-icons cité dans les crédits |
| H32d | Dimensions déclarées | `<img class="flag">` en 28 × 21 (accueil, calendrier) et 20 × 15 (fiche pilote) : pas de décalage au chargement |
| H33 | CSS et JS | Toutes les inclusions des 11 pages portent `?v=` |
| H34 | Plan du circuit | `fetchpriority="high"` sur la page d'un GP à venir ; `loading="lazy"` sur l'accueil (sous le podium) |
| H35 | Police | ≤ 60 Ko (axes limités à ceux du site) |
| H36 | `.htaccess` | Règles de cache (`immutable`, 30 jours) et de compression présentes |

### Navigateur (`e2e.js`)

| Id | Vérification | Résultat attendu |
|---|---|---|
| E1 | Thème | Système sombre → fond sombre au 1er rendu ; clic → clair mémorisé, appliqué dès le 1er rendu suivant ; 2e clic → retour au système (stockage vidé) |
| E2 | 11 pages × 2 thèmes × 2 largeurs | Aucune erreur JS |
| E3 | 375 px | Aucun débordement horizontal |
| E4 | 375 px | Toute cible isolée fait au moins 44 × 44 px (case à cocher : son étiquette entière, qui forme une seule cible avec elle) |
| E5 | Pulsation | Dépassement (▲/▼), arrêt au stand et meilleur tour pulsent |
| E6 | `prefers-reduced-motion` | Aucune pulsation |
| E7 | « Actualiser » | Une ligne dépliée le reste |
| E8 | Cascade | Saison précédente > Italian Grand Prix : 5 sessions, la course est affichée |
| E9 | Zoom du plan au clavier | Entrée ouvre (focus sur « Fermer »), 3 × Tab puis 3 × Maj+Tab restent dans la fenêtre, Échap ferme (focus rendu au plan) |
| E10 | 1re tabulation | Lien « Aller au contenu » visible |
| E13 | Focus non masqué (WCAG 2.4.11) | À 375 px, 60 tabulations sur 5 pages (championnat, fiche pilote, calendrier, résultats, live) : aucun élément focalisé ne chevauche la barre d'onglets ni la barre d'actions collante du live |
| E14 | axe-core | 0 défaut sur les 11 pages, en clair à 1440 px et en sombre à 375 px, blocs `<details>` ouverts |
| E22 | Pilotes en mobile | Barre d'onglets : Accueil, Calendrier, Pilotes, Championnat (4, sans Crédits) ; onglet → liste → clic sur le 1er pilote → sa fiche (titre = son nom) |
| E23 | En-tête sur tablette | 660, 768, 900 et 1024 px : pas de débordement, aucun libellé sur deux lignes (échouait à 660 et 768 px avant la barre d'onglets jusqu'à 760 px) |
| E24 | Évolution, navigateur | 5 par défaut ; ajout puis retrait : les autres gardent leur couleur ; 9e refusé avec message ; adresse `pilotes=` à 8 ; 8 acronymes visibles ; survol de la manche 7 : infobulle triée (8 lignes), 8 points, ligne verticale visible ; flèches : manche 5 (échouait avant `toggleAttribute`) |
| E25 | « Tout », navigateur | Clic sur « Tout » : acronymes partiels, aucune couleur, adresse `pilotes=tout` ; survol de la ligne du 1er : 1 ligne en avant (P02), son acronyme visible, mis en avant dans l'infobulle ; ↓ : pilote suivant ; cocher un pilote : retour à la sélection |
| E26 | Fiche écurie, navigateur | 1440 px : onglet « Pilotes et écuries » ; clic sur la 1re écurie → sa fiche (titre = nom, 8 actualités en nouvel onglet, onglet actif) ; 1024 px : onglet « Pilotes » |
| E15 | Live, onglet caché | Horloge simulée : en 30 s visibles, ≥ 1 statut et ≥ 3 classements ; 2 min cachées → 0 requête ; au retour → 1 statut et 1 classement immédiatement |
| E16 | Données de secours | Navigateur à New York, `stale_since` 13:05 UTC → « …données du 16/12 à 14:05. » (heure de Paris) |
| E17 | `theme-color` | Système sombre `#ffffff`/`#121417` ; thème clair forcé → `#ffffff` sur les deux balises (aussi après rechargement) ; retour au système → valeurs d'origine |
| E18 | Navigation du live, panne | Chargement des Grands Prix refusé → saison, Grands Prix et sessions précédents conservés, « Les Grands Prix N n’ont pas pu être chargés. Choix précédent conservé : réessayez dans un instant. » |
| E19 | Copier l'adresse | Presse-papiers = adresse du champ, bouton « Adresse copiée », annonce « Adresse copiée dans le presse-papiers. » |
| E20 | Faits marquants, panne | 1er appel en 503 → emplacements gris masqués, « Réessayer » visible ; après clic → les 4 valeurs |
| E21 | Toucher | `touch-action: manipulation` (liens, boutons), surbrillance = 12 % de `--ink` |
| E12 | Faits marquants | Chargés en asynchrone : 4 valeurs affichées (`1:19.500`, `335 km/h`, `2,1 s`, `12`), plus d'emplacement gris, pilotes colorés |
| E11 | Page session | Onglets, rechargement et retour gardent la session ; détail d'un pilote au clavier ; barres d'écuries à au moins 3:1, une sur deux évidée |
| E27 | Page session, mise en page | 1440, 768 et 390 px : 1re ligne à 480 px au plus, en-têtes collants, tableau jamais plus large que la page |
| E28 | Autres pages, mise en page | 1440, 1030, 768, 390 et 320 px : 1re ligne à 480 px au plus (sauf 320), en-têtes collants, aucun tableau coupé |
| E29 | Cache vide, navigateur | Page d'attente en moins de 400 ms, puis page complète : adresse inchangée, ancre suivie, scripts actifs, aucune erreur |
| E29b | Cache vide, échecs | Panne OpenF1 → « Réessayer » ; connexion coupée → message ; sans JavaScript → page complète |

### Apache (`apache.sh`)

Apache isolé (configuration temporaire, port 18480, modules headers, alias, deflate, mime) servant le dépôt avec son vrai `.htaccess`. Sans module PHP : seuls les fichiers statiques et les règles sont testés.

| ID | Cas | Résultat attendu |
|---|---|---|
| A1, A2 | CSS et JS avec `?v=` | `Cache-Control: public, max-age=31536000, immutable` |
| A3 | CSS sans version | `Cache-Control: no-cache` |
| A4 | Plan SVG, drapeau WebP, police, favicon | `Cache-Control: public, max-age=2592000` (30 jours) |
| A5 | CSS, JS, plan SVG | `Content-Encoding: gzip` si le navigateur l'accepte |
| A6 | Image WebP | Pas recompressée |
| A7 | Fichier statique | En-têtes de sécurité présents (CSP, `nosniff`) |
| A8 | `tests/`, `cache/`, `package.json`, `package-lock.json`, `node_modules/`, `tools/`, `.git/`, `.md`, `.htaccess` | 404 |
| A9 | CSS, plan SVG, manifest | 200 ; plan servi en `image/svg+xml` |

### Contrastes (`contrast.py`)

Chaque couple texte/fond (dont le vert des places gagnées) et chaque élément graphique, dans les deux thèmes : texte à 4,5:1 minimum, anneaux de pneus, encoches et bords de champs à 3:1. Le texte posé sur le fond de pulsation est vérifié aussi.

### Données réelles (`real-data.php`, à la demande)

| Id | Vérification | Résultat attendu |
|---|---|---|
| R1 | Saisons | De 2023 à l'année en cours |
| R2 | Saison en cours | Au moins 20 manches, toutes datées, au plus un « prochain » |
| R3 | Drapeaux | Chaque pays des deux dernières saisons a son drapeau |
| R4 | Plans de circuit | Un circuit sans plan affiche « Plan du circuit non disponible ». La liste des plans à fournir est affichée pour information |
| R5 | Programmes | Sessions triées, aucun Grand Prix passé sans session |
| R6 | Annulations (`is_cancelled`) | Grand Prix « Annulé », non numéroté, jamais « prochain », sessions marquées |
| R7 | Résultats de la saison en cours | Chaque GP couru (non annulé) a sa course : vainqueur, 25 points |
| R8 | São Paulo 2023 (saison ancienne, sprint) | 5 sessions (essais, 2 qualifications, sprint, course), pilotes à un tour |
| R9 | Championnat de la saison en cours | Points décroissants, leader à 0, tous les pilotes nommés (même ceux absents du dernier GP), au moins 10 constructeurs |
| R10 | Championnat 2023 après São Paulo | Verstappen 1er, +33 points (sprint + course) |
| R12 | Faits marquants réels | Dernière course de la saison (temps à l'arrêt entre 1,5 et 6 s) et São Paulo 2023 (voie des stands, après le 1er tour) : valeurs réalistes, pilotes nommés |
| R15 | Pilotes réels | Saison passée : ≥ 20 pilotes, ≥ 10 écuries classées, écuries dans l'ordre 1, 2, 3 |
| R16 | Évolution réelle | Saison passée : ≥ 20 manches, ≥ 20 pilotes, dernier point de chaque série = classement |
| R17 | Fiche écurie réelle | Championne de la saison passée : ≥ 2 pilotes, ≥ 20 GP, Σ points des GP = total constructeurs ; Google Actualités : ≥ 1 article daté, lien https |
| R14 | Tracé réel | Madring (meeting 1294) : qualification, ≥ 500 points, secteurs dans l'ordre, longueur ≈ 5,4 km |
| R13 | Fiche pilote réelle | Verstappen 2023 : champion, 19 victoires, 21 podiums, 22 courses ; absences d'Ocon en 2026 comptées ; numéro sans résultat → `null` |
| R11 | Agenda de la saison réelle | Une entrée par session, sessions annulées marquées, lignes de 75 octets maximum |

Le live timing réel n'est pas testé : il est mis de côté pour l'instant.
