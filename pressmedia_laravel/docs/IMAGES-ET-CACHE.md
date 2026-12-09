# Images responsives, logo, JavaScript et cache de pages

Suite du rapport PageSpeed de pressafrica.media (ordinateur 100/100/100/100, mobile 99 : LCP 2,1 s). Tout ce qui suit est
vérifié dans Google Chrome ; les mesures et les réserves sont dans le rapport de session.

## Images : variantes WebP et attribut `sizes`

| Élément | Où | Rôle |
|---|---|---|
| `App\Support\ImageVariants` | `app/Support` | Largeurs 240, 320, 420, 560, 720, 860 et 1280 px, qualité 74 pour les variantes, jamais d'agrandissement. `srcset` annonce la **largeur réelle** du fichier (un fichier `-860` large de 784 px est annoncé « 784w »). |
| `App\Support\ImageSizes` | `app/Support` | Un `sizes` exact par emplacement (carte large, carte moyenne, héros, couverture d'article, colonne latérale, magazine, podcast...), mesuré dans Chrome à 390, 768, 1024, 1280 et 1536 px. Si la grille CSS change, on remesure et on ne modifie que ce fichier. |
| `MediaStore::store()` | téléversements | Écrit l'image principale (WebP, qualité 80, 2400 px au plus) puis ses variantes. `MediaStore::delete()` supprime aussi les variantes. |
| `php artisan media:variants` | à lancer une fois en production | Crée les variantes manquantes des images **déjà** dans la médiathèque. Idempotent. `--dry-run` liste sans écrire ; `--recompress` ré-encode les variantes dérivées quand le gain est d'au moins 8 % ; `--id=N` cible une image. |

Les couvertures importées du prototype n'existaient qu'en 420, 860 et 1280 px : une carte affichée à 280 px téléchargeait donc
le fichier de 420 px, et un emplacement de 584 px celui de 860 px.

## Logo

Le prototype annonçait deux fichiers (420 et 607 px) et un emplacement faux (`768px`/`112px`). Mesures Chrome : 150 px à partir
de 1024 px, 96 px en dessous, 68 px dans la barre mobile. `php artisan site:assets` écrit maintenant `logo-160/220/300.webp`
(5,8 / 9,6 / 14,7 Kio, contre 32,6 Kio pour le 420) ; `Chrome::render()` les met dans le `srcset` dès qu'ils existent, avec les
`sizes` mesurés. Sans ces fichiers, le balisage d'origine reste en place.

## JavaScript (prototype_html/assets/js/app.js)

Trois lectures de géométrie qui suivaient une écriture dans le DOM forçaient un recalcul de mise en page (31 + 16 ms) :
l'apparition au défilement (`.reveal`, lue puis écrite élément par élément), le bouton « haut de page » et la barre de
progression de lecture. Les lectures sont maintenant groupées avant les écritures, l'apparition au défilement part au repos du
navigateur (`onIdle`) et la barre de lecture est calculée au premier `requestAnimationFrame`.
`public/assets/js/app.js` est généré : `php artisan site:assets` recopie et minifie le prototype.

## CSS critique par type de page (désactivé par défaut)

`resources/critical/<type>.css` (accueil, article, rubrique thématique, archive, 5 pages média, à propos, contact, recherche,
pages légales) contient seulement les règles de `app.min.css` que le type de page peut utiliser (31 à 43 Ko au lieu de 79 Ko).
`App\Support\CriticalCss` choisit le fichier d'après la classe du `<body>` et `site/layout.blade.php` l'insère en ligne ;
la feuille complète n'est alors demandée qu'au premier toucher, clavier ou défilement (navigateur au repos) ou au début d'une
visite Turbo, puis insérée avant la feuille des commentaires (même ordre de cascade). Turbo remplace la feuille du type de page
(`data-turbo-track="dynamic"`) et retire ses copies une fois la feuille complète en place. Repli automatique sur la feuille
bloquante : type sans fichier, manifeste (`resources/critical/manifest.json`, empreinte de `app.min.css`) qui ne correspond
plus au CSS copié par `site:assets`, page affichée avec un message (erreurs, ancienne saisie, `status`) ou page d'information.

**Activation** : `CRITICAL_CSS=true`. **Régénération** (site local qui répond, Chrome et `puppeteer-core`, hors dépôt) :
`TOOLS_DIR=<dossier avec node_modules/puppeteer-core> node scripts/build-critical-css.mjs http://127.0.0.1:8000` après chaque
`php artisan site:assets` qui change `app.min.css`. Le script visite les pages types en 390, 768 et 1350 px et vérifie que
chaque page annonce son type.

**Pourquoi c'est éteint** (Lighthouse 13 mobile, `php -S` + proxy gzip, médianes de 5 passes, machine chargée donc bruitée) :

| Page | Bloquant (actuel) | Inline + feuille complète différée |
|---|---|---|
| Accueil | 75-80 (FCP 1,46 s, TBT 0,75-1,1 s) | 72-78 (FCP 1,15 s, TBT 0,86-1,6 s) |
| Article | 88-90 (FCP 1,3 s, TBT 0,4 s) | 71-74 (FCP 1,4-1,6 s, TBT 1,2-1,4 s) |
| Contact | 87-89 (FCP 1,07-1,15 s) | 79-88 (FCP 1,13-1,26 s) |

1. Le LCP ne bouge pas (image de la une ou texte, pas la feuille de style).
2. Le TBT augmente : avec la feuille bloquante, la première mise en page (style et mise en page lourds sur un DOM de 180 Ko)
   a lieu avant la première peinture, donc hors TBT ; en ligne, la première peinture arrive plus tôt et le même travail tombe
   après elle. Charger la feuille complète au repos après le chargement ajoute en plus une tâche de 600 ms (re-style de tout
   le document).
3. Le HTML grossit de 7 à 10 Ko gzip (une aller-retour de plus avec la fenêtre TCP initiale), ce qui annule le gain d'une
   requête bloquante en moins (16 Ko gzip).
4. Peindre plus tôt expose le changement de police (mesuré, polices comptées à chaque image) : l'en-tête mesure 227 px à la
   première peinture, avant Alegreya et Encode Sans, puis 207 px quand elles arrivent (CLS 0,02 à 0,08 en 390 px, 0 avec la
   feuille bloquante qui retarde la peinture jusqu'aux polices préchargées). Une version activée demanderait des polices de
   repli aux métriques ajustées (`size-adjust`, `ascent-override`).
5. Un essai `content-visibility:auto` sur les sections sous la ligne de flottaison n'a pas baissé le TBT de façon mesurable
   et a fait passer l'accessibilité de 100 à 97 : abandonné.

Vérifié, activé : navigations Turbo (accueil, rubrique, article, contact, média, retour) sans erreur JavaScript, une seule
feuille complète, aucune feuille critique résiduelle, `scrollWidth <= clientWidth` en 390 et 1350 px ; couverture des règles
(styles calculés et boîtes avant/après ajout de la feuille complète) identique hors animation du bandeau d'actualité.

## Poids du DOM : contenu masqué en `<template>` (TBT mobile)

Le DOM des pages publiques allait de 780 à 1 330 éléments dont 300 à 540 jamais visibles à l'ouverture : pages 2 à 4 du
bloc « Actualité économique » de l'accueil, cellules « Afficher plus » des rubriques thématiques, pages 2 et suivantes des
archives, et quatre boîtes de dialogue (menu mobile, recherche, newsletter, connexion) présentes sur chaque page.
Ces contenus restent dans le HTML, mais dans un `<template>` : le navigateur ne construit pas leurs éléments.

| Contenu | Balisage | Activé par (`prototype_html/assets/js/app.js`) |
|---|---|---|
| Accueil, pages économie 2 à 4 | `<template data-econ-page="n">` | `fill()` au clic sur « Suivant » |
| Rubrique thématique, cellules 10 et suivantes | `<template data-more-batch>` par lot de 9 | « Afficher plus » insère un lot |
| Archive, pages 2 et suivantes | `<template data-page="n">` | `fill()` au clic sur la pagination |
| Menu mobile, recherche, newsletter, connexion | `<template data-dialog>` (`Chrome::lazyDialogs`) | `unpackDialogs()` au premier `data-open` : le contenu est remis au même endroit, `bindOffcanvas()` et `bindLogin()` rattachent les gestionnaires |

Le bandeau cookies reste un vrai élément (il s'ouvre seul à la première visite). Les articles des pages masquées restent
accessibles par `?page=N`, les sitemaps et les autres blocs, mais plus comme liens du DOM de la page.

Mesure (Chrome, 390 px, éléments du DOM) : accueil 1 326 à 927, article 801 à 644, rubrique thématique (politique) 781 à 577,
archive (presse en ligne) 1 202 à 476. Le poids du HTML ne change pas (le contenu des `<template>` est dans la page) : seul
le DOM construit diminue. Lighthouse mobile (3 passes entrelacées A/B, machine très bruitée) : l'article gagne en
général 5 à 20 points, l'accueil et la rubrique varient de -10 à +20 d'une passe à l'autre, sans différence tenable. Raison :
un sous-arbre `display:none` ne coûte presque rien en style et en mise en page (le nombre d'objets de mise en page est le
même avant et après) ; les deux longues tâches restantes (première mise en page, puis nouvelle mise en page à l'arrivée des
polices) portent sur le contenu réellement affiché. Captures 390/768/1350 px après défilement complet : identiques au pixel
près (hors carrousel de l'accueil). Pas de changement de CSS : `app.min.css`, le manifeste et `CRITICAL_CSS` ne sont pas
concernés. Après modification de `app.js` : `php artisan site:assets`.

## Fichiers techniques : robots.txt, sitemaps, llms.txt, manifest, sw.js

Ces routes passent hors du groupe « session » (`withoutMiddleware` dans `routes/web.php`) : ni session, ni cookie, ni CSRF.
`PublicHeaders` ajoute `Cache-Control: public, max-age=3600` (sw.js : `public, no-cache`) et un ETag, donc 304 pour les robots.
Avant, chaque appel de robots.txt démarrait une session (une ligne en base avec `SESSION_DRIVER=database`).

## Cache des pages publiques (PageCache)

L'en-tête `X-Page-Cache` est maintenant **toujours** présent sur les pages publiques :

| Valeur | Sens |
|---|---|
| `miss` | page rendue puis stockée |
| `hit` | page servie depuis le cache |
| `off` | `PAGE_CACHE=false` (ou configuration en cache périmée) |
| `bypass` | visiteur personnel : équipe connectée, message flash, erreurs de formulaire, requête non GET, réponse non stockable (404, redirection) |
| `error` | le dossier du cache n'est pas inscriptible ; la page est servie quand même |

Absence totale de l'en-tête = le middleware ne s'exécute pas : code plus ancien déployé ou `config:cache` périmé.

### Réglages à contrôler en production
1. `PAGE_CACHE=true` dans le `.env` (valeur par défaut `true`), puis `php artisan config:clear`.
2. `storage/framework/cache/pages` existe et est inscriptible par l'utilisateur PHP.
3. `php artisan site:assets` (logo, app.js) puis `php artisan media:variants --dry-run` puis `php artisan media:variants`.
4. `curl -sI https://pressafrica.media/fr` deux fois : `X-Page-Cache: miss` puis `hit`. `curl -sI .../robots.txt` : aucun `Set-Cookie`.

### Pourquoi la session n'est pas supprimée pour les lecteurs anonymes
Les pages portent des formulaires (commentaire, contact, newsletter) qui exigent un jeton CSRF lié à la session. Sans session,
un lecteur qui poste recevrait une erreur 419, et les lecteurs sans JavaScript ne pourraient plus écrire. Les retirer demande de
changer la stratégie CSRF (jeton chargé à la première interaction par un appel JavaScript) : changement de sécurité à décider.
Gain attendu : plus de `Set-Cookie` ni d'écriture de session par page vue, pages cachables par un CDN (`public, s-maxage`).
