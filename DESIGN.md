# DESIGN.md : règles d'interface de F1 Tracker

Référence unique pour toutes les pages. Direction : **« Ruban de course »**, validée le 22/12/2026.
**[fait]** = déjà dans le code. **[à venir]** = validé, pas encore codé. Sans mention : règle applicable dès maintenant.
**Page de référence** : `grandprix.php` (page session). En cas de doute, faire comme elle.
Les identifiants A1 à A21 renvoient aux constats de l'audit du 22/12/2026.

## 1. Intention

- **Pour qui** : des passionnés de F1 qui revivent une session terminée, sur ordinateur et sur mobile (hypothèse).
- **Tâche n°1** : trouver une session et comprendre en quelques secondes ce qui s'y est passé (hypothèse).
- **Caractère** : feuille de stratégie d'un ingénieur. Dense, exact, calme. L'interface est neutre, la couleur appartient aux données.
- **Signature** : le **ruban**. Une ligne par pilote, l'axe horizontal est le nombre de tours, un segment par train de pneus. **[fait]** sur la page session et le podium de l'accueil.
- **Où le ruban a le droit d'apparaître** : tableau d'une course ou d'un sprint, podium de l'accueil. Nulle part ailleurs : ni décor, ni chargement, ni en-tête, ni qualifications, ni essais.

## 2. Tokens

Les valeurs sont dans les blocs `:root` de **`style.css`**, seule source. Ce fichier ne donne que les noms et les rôles.
Les deux blocs du thème sombre (système et choix manuel) gardent les mêmes valeurs.

| Token | Rôle | État |
|---|---|---|
| `--page`, `--surface`, `--sunken` | Fond de page, fond de contenu, zone en retrait ou survolée | [fait] |
| `--ink`, `--ink-2`, `--ink-3` | Donnée principale, texte secondaire, libellé et donnée absente | [fait] |
| `--line`, `--line-strong` | Filet entre lignes, séparation de sections | [fait] |
| `--control-border` | Bord des champs et boutons (3:1 minimum) | [fait] |
| `--action`, `--on-action` | Bouton principal et onglet actif : encre, pas de rouge | [fait] |
| `--gain-text`, `--loss-text` | Places gagnées, places perdues | [fait] |
| `--tyre-soft`, `-medium`, `-hard`, `-inter`, `-wet` | Fond d'un segment ou d'un badge pneu | [fait] |
| `--on-tyre-*` | Lettre posée sur le pneu (4,5:1) | [fait] |
| `--tyre-line` | Contour des pneus clairs : encre en clair, transparent en sombre | [fait] |
| `--narrow` | Chasse étroite, 75 % | [fait] |
| `--team` | Couleur d'écurie, posée par `script/team-colours.js` | [fait] |
| `--serie-1` à `--serie-8` | Pilotes choisis dans un graphique | [fait] |
| `--flag-*`, `--map-bg` | Drapeaux de piste, fond des plans | [fait] |
| `--e-1` à `--e-7` | Espacements : 4, 8, 12, 16, 24, 32, 48 px | [fait] |
| `--t-1` à `--t-7` | Tailles de texte, voir section 4 | [fait] |
| `--r-control`, `--r-panel` | Champs et boutons ; panneaux et fenêtres | [fait] |
| `--fast`, `--slow`, `--ease` | Durées et courbe, voir section 10 | [fait] |

## 3. Couleurs

- Hors données, uniquement les neutres. Exceptions : drapeaux de pays, plans de circuit.
- Le rouge ne sert ni à une action, ni à une victoire, ni à un titre de champion (A12).
- **Écuries** : barre verticale à gauche du nom, ajustée à 3:1 par `script/team-colours.js` dans les deux thèmes. Jamais en fond de ligne. En texte, seulement pour le grand numéro du pilote (24 px minimum).
- **Coéquipiers [fait]** : même couleur, barre **pleine** pour le plus petit numéro de la session, barre **évidée** pour l'autre (`.team-bar`, 6 px de large : à 4 px le vide ne se voit pas). Le nom est toujours écrit. Si une courbe utilise un jour la couleur d'écurie : trait plein et trait pointillé, même règle.
- **Pneus** : couleurs officielles et lettre obligatoire, S, M, H, I, W. Contour à l'encre d'au moins 1 px en thème clair : le blanc et le jaune y sont sous 3:1.
- **Pneu inconnu** : fond `--sunken`, lettre « ? », jamais une couleur devinée.
- **Contrastes minimaux** : texte 4,5:1 ; texte de 24 px et plus, icônes, bords et barres 3:1.
- L'opacité ne sert jamais à atténuer un texte : changer de token.

| À faire | À éviter |
|---|---|
| `▼3` en `--loss-text`, avec « Perd 3 places » pour les lecteurs d'écran | Un « 3 » rouge seul |
| Segment jaune, contour encre, lettre « M » | Segment jaune sans lettre |
| Vainqueur en graisse 600 | Vainqueur en rouge |

## 4. Typographie

- Une seule famille : **Archivo** variable, auto-hébergée, graisses 400 à 700.
- Chasse **75 %** : noms de pilotes et chiffres des tableaux. Chasse **100 %** : tout le reste. **[fait]**
- Fichier de police : axes 75–100 %, 55 Ko, limite de 60 Ko (test H35).

| Token | Taille | Usage |
|---|---|---|
| `--t-1` | 12 px | Lettre de pneu (12 px aussi dans le ruban mobile), graduation d'axe. Jamais une phrase |
| `--t-2` | 14 px | En-tête de colonne, libellé, texte secondaire |
| `--t-3` | 16 px | Texte courant, données des tableaux, champs |
| `--t-4` | 20 px | Titre de section (h2) |
| `--t-5` | 24 px | Titre de page à 390 px |
| `--t-6` | 32 px | Titre de page dès 760 px |
| `--t-7` | 48 px | Numéro du pilote sur sa fiche, seul usage |

- Graisses : 400 texte, 500 libellé actif, 600 donnée principale et titres. Pas de 700.
- `font-variant-numeric: tabular-nums` partout. **[fait]**
- Colonnes de chiffres alignées à droite, même nombre de décimales dans toute la colonne.
- Casse de phrase. Pas de capitales espacées, pas d'italique.

## 5. Formats

| Donnée | Format | Exemple |
|---|---|---|
| Temps au tour | `m:ss.mmm`, point décimal | `1:26.381` |
| Durée de course | `h:mm:ss.mmm` | `1:42:00.785` |
| Écart | `+s.mmm s`, sans conversion en minutes | `+81.666 s` |
| Retard en tours | `+n tour(s)` | `+2 tours` |
| Autre mesure | Virgule décimale, espace insécable, unité | `2,1 s`, `308 km/h` |
| Plage de dates | Jour et mois abrégé | `9–11 oct. 2026` |
| Heure | 24 h, heure de Paris par défaut ; heure locale en plus, libellée | `14:00` |
| Donnée inconnue | `—` en `--ink-3`, et « Donnée absente » pour les lecteurs d'écran | `—` |
| Sans objet | Cellule vide | 0 point en course, Q2 d'un éliminé, position d'un abandon |
| Abandon | « Abandon » et tours parcourus | `Abandon, 29 tours` |
| Abandon classé | Position gardée, tours dans le détail | `18`, `Abandon, classé` |
| Disqualifié, non partant | En toutes lettres, sans position | `Disqualifié` |
| Position absente sans statut | « Non classé ». Ne jamais inventer la cause (A8). S'il a des temps, le statut passe sous le nom | `Non classé` |

- Fonctions : `format_lap_time()`, `format_race_duration()`, `format_gap()` (`lib/datetime.php`), `format_points()` (`lib/text.php`). Ne pas formater dans une page.
- Le point est réservé aux chronos, la virgule à tout le reste.
- Sessions, pays et Grands Prix sont affichés **en français**, par une table unique dans `lib/text.php`. Valeur inconnue : texte d'OpenF1. `session_name_fr()`, `country_name_fr()`, `meeting_name_fr()`. **[fait]** partout, agenda compris ; les adresses gardent les noms d'OpenF1.
- Libellés courts des onglets à 390 px : EL1, Qualif. sprint, Sprint, Qualif., Course ; le nom complet reste lu par les lecteurs d'écran.

## 6. Mise en page

- Largeur maximale `--maxw`, marges `--gutter`. Tout espacement est un token `--e-*`.
- Points de rupture : **640, 760, 1024 px**. Pas de nouveau palier. **[fait]**
- Aucun défilement horizontal de la page, à aucune largeur, 320 px compris. Sous 366 px, marges et données des tableaux se resserrent (16 → 14 px). **[fait]**
- **Structure d'une page** : lien retour, titre, faits (date, circuit), choix ou onglets, donnée principale, détail, contexte.
- Le titre et les faits tiennent en deux lignes ; aucun chiffre clé ni plan avant la donnée principale.
- La 1re ligne de données est à **480 px du haut au plus**, à 1440 comme à 390 px (842 et 1 021 px à l'audit, A3). **[fait]** : 252 à 480 px selon la page, tests E27 et E28.
- Un tableau est posé sur `--surface`, sans carte dans une carte. Les panneaux arrondis sont réservés aux contenus indépendants.
- Entre deux sections : `--e-6` ou `--e-7`. Dans un groupe : `--e-2` à `--e-4`.
- Mobile : barre de navigation en bas, 5 onglets au plus. Tout élément collant du bas s'ajoute à `scroll-padding-bottom`. **[fait]**

## 7. Composants

Tout élément interactif a les états repos, survol, focus visible et actif. Focus : contour de 2 px à l'encre, jamais masqué.
Cible tactile : 44 × 44 px minimum jusqu'à 760 px ; 36 px de haut au-delà.

| Composant | Quand | Quand pas | États propres | Exemple |
|---|---|---|---|---|
| Onglets de sessions | Passer d'une session à l'autre dans un week-end | Filtrer un tableau | Actif, à venir (`--ink-3`), annulée (barrée) | [fait] `.session-tabs` |
| Sélecteur en cascade | Aller d'une saison ou d'un GP à un autre | Changer de session dans le même GP | Chargement, erreur avec choix précédent rendu | [fait] `script/session-picker.js` |
| Tableau de résultats | Comparer des pilotes ou des écuries | Moins de 4 valeurs | Vide, partiel, en erreur | [fait] `.res-table` |
| Ligne pilote | Dans tout tableau de pilotes | Texte courant | Classé, abandon, disqualifié, non partant, non classé | [fait] `driver_name_html()` |
| Ruban | Voir section 1 | Voir section 1 | Complet, abandon, pneu inconnu, relais absents | [fait] `stint_ribbon_svg()` |
| Bilan | 4 à 7 valeurs d'une saison, sans carte | Comparer des pilotes : tableau | Non publié | [fait] `.bilan` |
| Bande de saison | Avancement, avec le texte à côté et la légende | Navigation : les encoches ne sont pas des liens | Courue, en cours, prochaine, à venir | [fait] `season_strip_html()` |
| Badge pneu | Légende, détail d'un pilote | Dans un ruban : le segment suffit | S, M, H, I, W, ? | [fait] `tyre_badge_html()` |
| Détail à la demande | Information utile à moins d'un lecteur sur deux | Donnée principale | Ouvert, fermé | [fait] `<details>` ; dans un tableau, bouton et ligne suivante (`script/results.js`) |
| Message | Erreur, annulation, données de secours | Conseil permanent | Information, erreur avec « Réessayer » | [fait] `retry_notice_html()` |
| Skeleton | Donnée qui peut dépasser 400 ms | Donnée déjà en cache | Chargement, puis donnée ou message | [fait] `script/highlights.js` ; page entière : `includes/attente.php` |

- **Onglets de sessions** : de vrais liens, `?session=<session_key>`, avec `aria-current="page"`. Partage, retour et rechargement rendent la même session. Sans paramètre, ou paramètre inconnu : la dernière session terminée, sinon la prochaine.
- **Tableau** : `<table>`, `<caption>`, `scope`. En-têtes toujours collants : aucun parent du tableau ne doit avoir `overflow`. **[fait]**
- **Colonnes à 390 px** : position, places gagnées, nom de famille, écart, points. Le ruban passe sous la ligne, sur toute la largeur. Un bouton de 44 px en fin de ligne ouvre le détail (écurie, départ, tours, trains de pneus). Aucune colonne coupée ; ce qui ne tient pas va dans le détail.
- **Zone qui défile** (tableau large) : `tabindex="0"`, `role="region"` et un nom accessible. 1re colonne fixe, séparée par un filet. **[fait]**
- **Skeleton** : mêmes dimensions que le contenu final, sans fausse valeur.

## 8. Graphiques

| Question | Forme |
|---|---|
| Quelle stratégie, quand l'arrêt, où l'abandon ? | Ruban |
| Comment les points évoluent-ils ? | Courbes, `championship.php#evolution` **[fait]** |
| Qui a combien ? | Tableau, barre fine en appui |
| Une seule valeur | Un nombre et son libellé, pas de graphique |

**Ruban [fait]**
- Axe commun à tous les pilotes : tour 1 au nombre de tours du vainqueur. Graduations sous l'en-tête de colonne : premier tour, milieu, dernier tour.
- 2 px de surface entre deux segments. Hauteur : 16 px, et 12 px jusqu'à 760 px.
- Positions en pourcentage dans le SVG : le ruban suit sa colonne sans style en ligne.
- Lettre au début du segment s'il fait au moins 6 % de l'axe (19 px à 390 px) ; sinon elle reste dans le détail et le texte.
- Un abandon arrête le ruban et porte une croix. Rien n'est dessiné après. Un pilote à un tour a un ruban plus court, sans croix.
- Non-partant : pas de ruban, même si OpenF1 fournit un relais d'un tour (vu à Miami 2026).
- Légende sous le tableau : seulement les gommes de la session, et la croix.
- Relais OpenF1 consécutifs, même gomme et âge continu : **un seul segment**. Un même train est parfois découpé en plusieurs relais.
- Départ : colonne « Grille », numéro et places gagnées ; à 390 px, places gagnées seules. Données : `starting_grid` de la séance qui fixe la grille. Pénalités comprises, vérifié sur 10 courses de 2023 et 2026.
- Équivalent texte sur chaque ligne : « Tendres tours 1 à 32, mediums tours 33 à 62 ».
- Relais absents : « Pneus non fournis par OpenF1 », pas de ruban vide.

**Courbes**
- Toute la grille en gris, 8 pilotes au plus en couleur. La couleur suit le pilote, jamais son rang. **[fait]**
- Acronyme au bout de la ligne, unité et axe nommés, tableau équivalent sous le graphique. **[fait]**
- Un seul axe vertical. Survol, toucher et flèches du clavier donnent les mêmes valeurs. **[fait]**
- Mobile : le graphique défile dans son cadre et s'ouvre sur la fin de saison. **[fait]**

## 9. Textes

- Français, vouvoiement, phrases courtes. Le nom d'une action ne change pas d'un écran à l'autre.
- Un bouton dit ce qu'il ouvre : « Voir la course » si elle est finie, « Voir les horaires » si elle est à venir.
- **Erreur** : ce qui manque, puis l'action. « Les résultats n'ont pas pu être chargés. » et le bouton « Réessayer ».
- **État vide** : la raison et la suite. « La course a lieu dimanche 14 mars à 15:00. »
- Données de secours : date et heure de la copie affichées. **[fait]**
- Donnée simulée : écrite « simulée » à côté de la donnée, jamais mêlée à une vraie.

## 10. Mouvement

- `--fast` (120 ms) : survol, focus, ouverture. `--slow` (240 ms) : changement de contenu. Courbe `--ease`. **[fait]**
- Autorisé : ouvrir un détail, déplacer une ligne triée, signaler une valeur qui vient de changer.
- Seulement `opacity`, `transform` et les couleurs. Rien en boucle, sauf l'icône d'un chargement en cours.
- `prefers-reduced-motion` : aucune animation, le changement est immédiat. **[fait]**

## 11. Interdits

- Badge LIVE, point clignotant, animation en boucle d'attente (A5).
- Rouge pour un bouton, un onglet ou une victoire (A12).
- « Race », « Practice 1 », « United Arab Emirates » dans l'interface (A9).
- État périmé affiché comme actuel (A6).
- Tiret sans explication (A8), information portée par la couleur seule.
- Tableau rogné à droite (A7, A11).
- « Réessayez » sans bouton (A14).
- État important absent de l'URL (A2).
- Grille de cartes identiques pour des données comparables : faire un tableau (A19).
- Dégradé, halo, emoji, carbone, italique « vitesse », logo ou police officiels de la F1. Damier : seulement sur la ligne d'arrivée d'un plan.

## 12. Checklist de fin de page

Répondre par oui, non ou non vérifié, à 1440, 768 et 390 px, en clair et en sombre.

1. La page répond-elle à sa question principale sans défiler ?
2. L'URL rend-elle le même écran après partage, retour et rechargement ?
3. Aucun défilement horizontal de la page, aucune colonne coupée ?
4. `php tools/verifier-tokens.php` sort-il sans erreur ?
5. Le contraste est-il d'au moins 4,5:1 (texte) et 3:1 (graphique) ?
6. Chaque couleur est-elle doublée d'un texte, d'une lettre ou d'une forme ?
7. Tout est-il utilisable au clavier, avec un focus visible et non masqué ?
8. Les cibles font-elles 44 px jusqu'à 760 px ?
9. Les chiffres suivent-ils les formats de la section 5 ?
10. Tous les textes sont-ils en français ?
11. Les cas abandon, disqualification, non classé et donnée absente sont-ils affichés ?
12. L'erreur d'API propose-t-elle « Réessayer » ou une autre issue ?
13. Un retour est-il visible en moins de 400 ms, cache vide compris ? **[fait]** (page d'attente, tests H42 et E29)
14. LCP < 2,5 s, INP < 200 ms, CLS < 0,1 ?
15. axe-core donne-t-il 0 défaut, blocs dépliables ouverts ?

**Contrôle avant chaque commit d'interface** : `php tools/verifier-tokens.php`. Il signale les couleurs en dur hors des blocs `:root` et les variables CSS utilisées sans être définies.

## 13. Décisions

| Date | Choix | Raison |
|---|---|---|
| 22/12/2026 | Direction « Ruban de course » plutôt que « Tour de référence » | Seule à montrer pneus, arrêts et remontées (A1) |
| 22/12/2026 | Interface neutre, `--kerb` abandonné | Le rouge avait au moins quatre sens (A12) |
| 22/12/2026 | Tokens gardés dans `style.css` | Convention du CLAUDE.md, pas de fichier de plus |
| 22/12/2026 | Archivo 75–100 % au lieu de 100–125 % | « Verstappen » : 67 px au lieu de 85 ; fichier plus léger |
| 22/12/2026 | Live timing retiré du menu et de l'accueil | Hors direction ; la page et son adresse restent |
| 22/12/2026 | Faits marquants sous le tableau | Au-dessus, ils repoussaient le résultat (A3) |
| 22/12/2026 | Appels OpenF1 en parallèle, cache vide | La grille et les pneus ajoutaient 1,3 s |
| 22/12/2026 | Point pour les chronos, virgule ailleurs | Usage du chronométrage, français pour le reste |
| 22/12/2026 | Jaune et blanc officiels malgré moins de 3:1 en clair | Couleurs attendues ; contour et lettre compensent |
