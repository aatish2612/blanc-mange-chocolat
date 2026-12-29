# Journal d'usage de l'IA - Alexandre

Journal des sessions d'IA d'Alexandre ZAPOLSKI (livrable Q3 du sujet : objectif, prompt, résultat, corrections apportées, analyse critique). Outil pour toutes les sessions : Claude (Anthropic), dans un projet Claude et via Claude Code.

Règles de ce journal :

- les prompts sont mes vrais messages, cités tels quels (fautes comprises). Quand la demande a été passée en plusieurs messages courts, je cite ceux qui portent l'objectif ou la décision, et je le dis ;
- tout ce qui est écrit ici s'appuie sur une trace : message, commit, pull request ou ticket Linear.

Le détail technique des sessions de code (prompt complet, corrections, limites) est dans `docs/ai-journal/` :

| Session | Fichiers détaillés |
|---|---|
| 5 (18 déc.) | `2026-12-18-framework-js-coeur.md`, `2026-12-18-framework-php-middlewares-auth.md`, `2026-12-18-schema-bdd.md`, `2026-12-18-brouillons-adr.md` |
| 7 (21 déc.) | `2026-12-21-api-comptes.md`, `2026-12-21-api-lobby.md` |
| 8 (21 déc.) | `2026-12-21-moteur-partie.md` |
| 9 (21-22 déc.) | `2026-12-21-contrat-webhooks.md`, `2026-12-22-webhooks-routes-admin.md` |
| 10 (21-22 déc.) | `2026-12-21-concurrence-rgpd.md`, `2026-12-22-dictionnaire-et-uml.md` |
| 12 (23 déc.) | `2026-12-23-suppression-compte.md` (branche `fix/sko-40-anonymiser-compte`) |

Dernière mise à jour : 29 décembre 2026.

## Session 1 - 1er décembre 2026 : fichier d'instructions et Linear

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : donner à l'équipe un fichier d'instructions commun pour l'IA, puis apprendre Linear et y installer le suivi du projet.
- **Prompt** :
    - « A l'aide des 2 documents présent dans le dossier, créé un CLAUDE.md que je vais envoyé à mes 2 camarades pour notre projet semestriel en commun afin qu'il puissent l'utiliser également »
    - « Apprend moi à utiliser Linear pour notre projet semestriel », puis « Tu as la possibilité de le faire ? Je ne connais pas Linear et je ne sais pas comment on s'en sert »
    - « Les 3 commentaire sont des notes que j'ai prise pour les décisions, nous en avons parlé à l'oral ensemble. […] En cas d'égalité, il serons départager par une manche final. L'angle B était ce qui était prévu au départ »
- **Résultat** :
    - le CLAUDE.md (règle « les frameworks ne connaissent rien du jeu », stack et interdits, arborescence, workflow Git, sécurité, RGAA), avec deux incohérences relevées entre le cahier des charges et le sujet (angle A avec 8 joueurs, rooms) ;
    - dans Linear : le projet, 6 jalons, 8 labels et les tickets SKO-5 à SKO-12 ;
    - des pistes techniques pour l'angle B (minuteur à date limite côté serveur, horodatage serveur, bonus de rapidité, 3 types de manches).
- **Corrections apportées** :
    - l'IA avait lu mes commentaires Linear comme des avis isolés ; je lui ai précisé que c'étaient des décisions prises à l'oral à trois ;
    - l'IA a ensuite corrigé sa propre lecture des rooms : elle avait d'abord cru que « publique » voulait dire « sans code ».
- **Analyse critique** :
    - l'IA a écrit qu'elle n'avait pas retrouvé l'exigence « publique ou privée » dans le sujet officiel : elle n'a pas inventé de certitude, la vérification restait à faire ;
    - le CLAUDE.md n'a pas suivi nos décisions : sa section 7.1 dit encore « un seul type de room », alors que nous avons choisi deux types le 7 décembre.

## Session 2 - 7 décembre 2026 : état des lieux et rooms

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : savoir où en était le projet et ce qu'il restait pour boucler le jalon J1.
- **Prompt** :
    - « Fait moi un état des lieux du projet », puis « Il reste quoi pour la j1 ? Je sais que l'on a mis de commentaire »
    - « On va faire 2 rooms, une room publique ou tout le monde peut se connecter, et une room privé sur invitation (liens ou code) »
- **Résultat** :
    - l'état des lieux : ce qui était fait et ce qui restait ouvert dans Linear ;
    - la liste de ce qu'il restait pour le J1 ;
    - une alerte de vocabulaire : ce que nous appelions « room publique » (rejointe par code) correspond à ce que le sujet appelle une partie privée.
- **Corrections apportées** :
    - j'avais d'abord annoncé « des rooms publique avec un systeme de lien d'invitation ou de code » ; après l'alerte, j'ai décidé de faire deux types de rooms ;
    - j'ai validé les règles d'Axel (SKO-8) le même jour.
- **Analyse critique** :
    - en relisant les règles, j'ai écrit « Je comprend pas, il y a plein de truc qui ne vont pas » : le mot « salon » n'a pas le même sens dans les règles et dans le sujet. L'IA n'a pas pu ouvrir le fichier .docx des règles, elle a travaillé sur ce que je lui ai copié.

## Session 3 - 16 décembre 2026 : relancer le projet et comprendre l'outillage

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : clore le J1, découper la suite, et comprendre Git, Docker et le travail par pull request, que je n'avais jamais pratiqués.
- **Prompt** :
    - « Oui, dit moi ce que je dois faire aussi pour avancer »
    - « Manche de départage » (ma réponse sur l'égalité en fin de partie)
    - « Tout, je sais juste que l'on doit faire un jeu en ligne. Blanc Mangé coco »
    - « Git, Linear, les termes, ce qu'on doit faire, etc... »
- **Résultat** :
    - SKO-5 à SKO-8 passés en Done ; les tickets SKO-18 à SKO-28 créés avec mon accord ;
    - les fichiers de départ du dépôt (docker-compose avec PHP 8.4, PostgreSQL 18, nginx ; .env.example sans secret) ;
    - un lexique, la liste de mes tâches dans l'ordre, et les commandes Git et Docker expliquées pas à pas ;
    - la machine à états de la partie et de la manche, et la relecture de la première version du MCD d'Axel (6 corrections).
- **Corrections apportées** :
    - j'ai refusé de donner à l'IA l'accès en écriture au dépôt de l'équipe : j'ai cloné, testé et poussé moi-même ;
    - Docker ne démarrait pas avec le port par défaut de PostgreSQL (5432 et 5433 déjà pris chez moi) : port local passé à 5434 ;
    - j'ai ouvert mes premières PR (#2 structure du dépôt, #3 machine à états) et fusionné la #1 d'Aatish.
- **Analyse critique** :
    - le commentaire posté sur SKO-18 le reconnaît : j'avais validé les types de manches trop vite, avant de voir que l'Éliminatoire contredisait la règle « moins de 3 joueurs = abandon » ;
    - la première machine à états ne suivait pas les statuts du MCD d'Axel : il a fallu la corriger le 18 décembre (PR #7).

## Session 4 - 18 décembre 2026 : trancher la conception

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : débloquer le code en tranchant les types de manches (SKO-18) et le modèle de données (SKO-22).
- **Prompt** :
    - « Oui fait un état des lieux complet du projet »
    - « Tu peux t'occuper de tout ça aussi ou pas ? Je suis au travail, il faut que l'on avance »
- **Résultat** :
    - la proposition SKO-18 : Classique, Éliminatoire « perte d'1 point », Éclair (20 s, bonus +2) ; Enchères et Manche inversée en bonus ;
    - la relecture de la deuxième version du MCD en 10 points (critère de fin de partie, juge en Collectif, table session, cartes de secours, vote pour soi interdit…) ;
    - les commentaires Linear correspondants, postés en mon nom avec mon accord.
- **Corrections apportées** :
    - j'ai validé la proposition SKO-18 ; Axel a répondu « moi cela me va » et « c'est ok pour moi » sur SKO-22 ;
    - nous avons gardé les statuts de manche d'Axel plutôt que ceux de ma machine à états.
- **Analyse critique** :
    - l'IA a rappelé que le sujet impose au moins 3 types de manches : la version d'Axel en comptait 3, mais une seule était simple à coder ;
    - les commentaires postés en mon nom ont été rédigés par l'IA : je dois savoir défendre chaque point moi-même.

## Session 5 - 18 décembre 2026 : les trois frameworks, la base de données et les ADR

- **Outil** : Claude (Claude Code, plusieurs sessions en parallèle)
- **Objectif** : avancer le code des trois frameworks et de la base de données.
- **Prompt** :
    - « Tu pense que ça ne serait pas mieux de le faire dans claude code avec une armée d'agent ? », puis « Je demande car le temps nous est compté donc j'essaie d'avancer et de gagner du temsp »
    - « Oui oui ne t'inquiete pas. Il faut que l'on avance donc fait le. On fera la modification des attribution de ticket »
    - les consignes données à chaque session de code sont résumées dans `docs/ai-journal/`.
- **Résultat** :
    - framework PHP (PR #4 et #10), framework SASS (PR #5, 12 composants), framework JS (PR #6, 43 tests) ;
    - schéma PostgreSQL (PR #11 : 14 tables, migrations, 1 000 parties de démonstration) ;
    - brouillons des ADR 0002 à 0004 (PR #12) ;
    - un fork du dépôt à mon nom, pour que l'IA puisse pousser ses branches sans accès au dépôt d'Aatish.
- **Corrections apportées** :
    - les chantiers ont été lancés en parallèle une fois les types de manches (SKO-18) tranchés, chacun dans sa propre branche ;
    - erreurs de l'IA trouvées par ses propres tests : un CHECK SQL qui laissait passer une carte noire sans trou, un conteneur d'injection qui construisait une classe pour un paramètre optionnel, un `render(null)` qui plantait.
- **Analyse critique** :
    - c'est beaucoup de code généré en une journée : le sujet exige que je puisse expliquer le cœur des frameworks ligne par ligne ;
    - limites notées dans les journaux : DOM virtuel comparé par position sans clés, tests PHP en 8.3 et pas 8.4, validation des props provisoire.

## Session 6 - 18 décembre 2026 : intégrer les PR et se répartir le jeu

- **Outil** : Claude (projet Claude, connecteurs GitHub, Linear et Gmail)
- **Objectif** : faire arriver le code sur `main`, relire le contrat d'API d'Aatish et répartir la suite du travail.
- **Prompt** :
    - « Tu peux t'en occuper ? J'ai cru voir des mise à jour aussi par mails. Est-ce que Linear est relié au repo github ? Afin que tout soit relié et connecté pour plus de facilité »
    - « La PR de aatish est bonne ? »
    - « Pour la PR 3 de Aatish, il m'a repondu ça : C ok pour retirer l'email du schéma, ajoute personne_reelle et mets le pseudo à 3 stp »
    - « Répartie pour 2-3 personne, j'envoie ça dans le groupe Whatsapp. Aatish s'occupe deja du visuel »
- **Résultat** :
    - l'état réel de `main` après les fusions, reconstitué à partir des commits et des mails de notification ;
    - la relecture du contrat OpenAPI (PR #8) : 6 écarts bloquants avec le code ;
    - la migration 0006 demandée par Aatish (PR #13) ;
    - la répartition du jeu entre nous trois, avec des dates, et la mise à jour de Linear (SKO-29 à SKO-39 créés).
- **Corrections apportées** :
    - l'IA ne pouvait ni fusionner ni ouvrir de PR sur le dépôt d'Aatish (refus 403) : j'ai fait ces actions moi-même ;
    - Aatish a corrigé les 6 points de la #8, puis je l'ai approuvée.
- **Analyse critique** :
    - les PR #4, #5 et #7 avaient été fusionnées dans une branche intermédiaire et non dans `main` ; c'est Aatish qui l'a vu et qui l'a rattrapé avec la PR #9 ;
    - l'IA a d'abord affirmé, d'après un mail, que la #3 avait été fermée sans fusion ; c'était faux, je l'avais fusionnée. Elle l'a corrigé en lisant les commits ;
    - nous agissions sur les mêmes PR en même temps : la règle « s'annoncer avant chaque fusion » a été ajoutée à notre organisation.

## Session 7 - 21 décembre 2026 : API des comptes et du lobby

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : coder l'inscription, la connexion et le lobby (SKO-29 et SKO-30) selon le contrat d'API.
- **Prompt** :
    - « Tu peux t'occuper de SKO-29 et SKO-30 ? », puis « Oui. Comment je teste ? »
- **Résultat** :
    - les routes des comptes et du lobby dans `game/api`, avec le verrouillage de la room pour les actions simultanées ;
    - 38 tests contre PostgreSQL 18 ;
    - fusionnées par Aatish le 21 décembre (PR #14 et #15).
- **Corrections apportées** :
    - j'ai testé l'inscription à la main avec curl : ma première requête a reçu une erreur 422, parce que la commande de test fournie utilisait le champ `motDePasse` alors que l'API attend `password`. Avec le bon champ : 201, puis 409 pour un pseudo déjà pris ;
    - l'IA a corrigé deux erreurs pendant la session : un nom de room fait d'espaces faisait planter la base, et un champ `version` sortait dans une réponse sans être prévu par le contrat ;
    - j'ai validé deux écarts avec la machine à états (room vide abandonnée tout de suite ; règle des 120 s pas appliquée en salle d'attente).
- **Analyse critique** :
    - l'erreur `motDePasse` venait de l'IA : sans mon test à la main, elle serait passée inaperçue ;
    - les tests de l'IA ont tourné en PHP 8.3 et non dans notre image PHP 8.4 ; mon test à la main, lui, était en PHP 8.4.29 ;
    - failles connues : limite de connexion par IP seulement, pseudo d'un invité qui reste pris après expiration.

## Session 8 - 21 décembre 2026 : moteur de partie

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : faire jouer une partie complète par l'API (SKO-31) et pouvoir la montrer à l'équipe.
- **Prompt** :
    - « Met à jour Linear si besoin et passe à la suite »
    - « Fait en sorte d'avoir un lien que je peux partager à mon équipe afin qu'il puissent se rendre compte »
- **Résultat** :
    - le moteur dans `game/api/src/Partie/` : distribution, pose chronométrée, vote ou juge, points et bonus, 3 types de manches, départage, abandon ;
    - des minuteurs sans tâche planifiée : l'échéance est en base, la requête suivante fait avancer la partie ;
    - un script de démo et une page de rejeu de deux parties réelles, à partager à l'équipe ;
    - fusionné par Aatish le 22 décembre (PR #16), avec 60 tests qui passent sur PostgreSQL d'après son message.
- **Corrections apportées** :
    - un test était faux, pas le moteur : avec le bonus Éclair, deux joueurs finissaient à égalité et le moteur lançait, à raison, une manche de départage ;
    - une pose en retard recevait la mauvaise erreur (`WRONG_PHASE` au lieu de `TIME_UP`) ;
    - le mode d'une manche de départage pouvait changer à l'affichage du résultat.
- **Analyse critique** :
    - plusieurs règles ont été choisies par l'IA sans décision d'équipe (ordre des types de manches, 8 s d'affichage du résultat, pas de bonus en départage) : elles sont listées dans `docs/machine-etats.md` pour être tranchées ;
    - faille repérée : les identifiants croissants des propositions pourraient laisser deviner qui a posé quoi.

## Session 9 - 21 et 22 décembre 2026 : webhooks vers n8n

- **Outil** : Claude (Claude Code)
- **Objectif** : écrire le contrat entre notre API et n8n pour qu'Axel branche ses automatisations seul (SKO-36), puis le coder (SKO-37).
- **Prompt** :
    - le contrat a été lancé pendant la mise à jour de Linear du 21 décembre ; la consigne est résumée dans `docs/ai-journal/2026-12-21-contrat-webhooks.md` ;
    - pour le code : « Tu peux t'occuper de ce qu'il y a à faire ? Essaie d'etre le plus performant et le plus econome en tokens si possible. »
- **Résultat** :
    - `docs/contrat-webhooks.md` : 3 événements, signature HMAC-SHA256, fenêtre de 300 s contre le rejeu, 5 tentatives (PR #17) ;
    - le code : signature et envoi dans le framework PHP (sans aucun mot du jeu), routes de modération, migration 0009, 22 tests (PR #19).
- **Corrections apportées** :
    - l'IA s'est trompée sur un horodatage de test et l'a recalculé ;
    - elle a abandonné sa première idée (vérifier la signature avec le nœud Crypto de n8n), parce que ce nœud peut modifier les octets signés ;
    - d'après Aatish, c'est Axel qui valide et fusionne la #17, puisque c'est son contrat pour n8n.
- **Analyse critique** :
    - rien n'a été testé dans un vrai n8n (connecteur indisponible), seulement contre un faux n8n écrit en PHP ;
    - les routes `ping` et `stats` proposées par l'IA ne sont pas exigées par le sujet : elles n'ont pas été codées tant que l'équipe ne les a pas validées.

## Session 10 - 21 et 22 décembre 2026 : documents de conception

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : écrire les documents de conception qui manquaient : concurrence et registre des données personnelles (SKO-23), dictionnaire des données et architecture du framework PHP (SKO-22, SKO-27).
- **Prompt** :
    - SKO-23 lancé avec mon accord pendant la mise à jour de Linear du 21 décembre ; consigne : décrire seulement ce qui est codé et signaler les écarts ;
    - « Tu peux t'occuper de ce qu'il y a à faire ? » (22 déc.), puis « Je dois faire quoi pour "Dictionnaire des données et UML" ? » (23 déc.)
- **Résultat** :
    - `docs/concurrence.md` et `docs/registre-donnees-personnelles.md` (PR #18), avec un nouveau test : 6 processus pour 2 places, exactement 2 entrent ;
    - `docs/dictionnaire-donnees.md` (14 tables, 89 colonnes) et `docs/architecture-framework-php.md` (cycle de requête, diagramme de 26 classes) (PR #20).
- **Corrections apportées** :
    - la consigne citait un test « 6 joueurs pour 2 places » qui n'existait pas : il a été écrit, puis vérifié en retirant le verrou ;
    - la consigne présentait `room.version` comme un verrou optimiste : c'est faux, ce champ ne sert qu'à la synchronisation ;
    - le dictionnaire a été relu le 23 décembre contre le moteur fusionné.
- **Analyse critique** :
    - le registre a fait apparaître 9 écarts avec le RGPD, dont l'export et la purge des données qui ne sont pas codés : un registre écrit « de mémoire » les aurait annoncés comme faits ;
    - trois textes du dépôt disent encore que `room.version` est un verrou optimiste (migration 0002, ADR-0001, CLAUDE.md) : une erreur recopiée d'un document à l'autre finit par passer pour vraie ;
    - bugs trouvés en écrivant le dictionnaire, pas encore corrigés : supprimer un compte qui a déjà été juge est refusé par la base, et `participation.echeance_reconnexion_a` n'est écrite par aucun code.

## Session 11 - 21 au 23 décembre 2026 : fiche de révisions et documents sur l'IA

- **Outil** : Claude (projet Claude, connecteurs Google Drive et Google Docs)
- **Objectif** : avoir de quoi réviser pour l'oral, et remplir les documents sur l'usage de l'IA demandés par le sujet.
- **Prompt** :
    - « A partir de maintenant : explique moi chaque chose que l'on fait et écrit le dans un document à part que je pourrais relire et utiliser comme fiche de révisions. Hesite pas à mettre des commentaires simple mais compréhensible dans le code. »
    - « J'ai oublié de te demander mais on a un document à remplir sur l'utilisation de l'ia générative. Tu peux le faire ? tu vois de quelle document je parle ? Il est dans la consigne »
    - « J'aimerais aussi que tu me créer un document qui me permettent de comprendre et d'expliquer le projet à l'oral »
- **Résultat** :
    - une fiche de révisions (Google Doc, 20 sections : en bref, pourquoi, comment, pièges, questions probables du jury) ;
    - un document pour expliquer le projet à l'oral (vue d'ensemble et grille des compétences du bloc RNCP) ;
    - la déclaration d'usage de l'IA (annexe du dossier) et ce journal.
- **Corrections apportées** :
    - la première version de ce journal citait des messages sans contenu (« Oui », « Tu peux t'en occuper ? ») et laissait des phrases à compléter entre crochets, que je ne savais pas remplir. Je l'ai fait refaire : prompts choisis parmi mes vrais messages, et seulement des faits appuyés sur une trace.
- **Analyse critique** :
    - un journal rédigé par l'IA a tendance à me prêter des avis que je n'ai pas exprimés : il faut le relire et retirer ce qui ne vient pas de moi ;
    - la fiche de révisions est écrite par l'IA : la lire ne suffit pas, il faut savoir réexpliquer sans elle.

## Session 12 - 23 et 26 décembre 2026 : suppression de compte (SKO-40)

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : corriger le bug trouvé en session 10 : supprimer un compte qui a déjà été juge était refusé par la base.
- **Prompt** : la correction m'a été proposée (« le joueur devient "Joueur supprimé", ses parties restent ») et j'ai répondu « Oui ». Le détail est dans `docs/ai-journal/2026-12-23-suppression-compte.md`.
- **Résultat** :
    - le compte est anonymisé au lieu d'être effacé : pseudo remplacé par « Joueur supprimé », mot de passe effacé, sessions fermées, parties des autres joueurs conservées (migration 0010) ;
    - 4 tests ajoutés ou réécrits (CPT-18, CPT-21, CPT-22, CPT-23).
- **Corrections apportées** :
    - le 26 décembre, j'ai lancé moi-même la suite de tests de la branche : 63 tests réussis ;
    - je ne trouvais pas CPT-21 dans la liste, qui s'arrêtait à CPT-20 : les tests s'affichent dans l'ordre du fichier (18, 21, 22, 23, puis 19, 20), pas dans l'ordre des numéros. CPT-21 était bien passé.
- **Analyse critique** :
    - des numéros de tests qui ne suivent pas l'ordre d'affichage rendent le résultat difficile à vérifier : c'est un défaut de lisibilité du code généré ;
    - limite notée par l'IA : les webhooks déjà envoyés à n8n contiennent encore l'ancien pseudo.

## Bilan

- La grande majorité du code et des documents a été générée par l'IA. Mon rôle a été de demander, de décider (types de rooms, manche de départage, répartition du jeu) et d'ouvrir ou fusionner les PR.
- Ce que j'ai vérifié moi-même : peu de choses. Le lancement avec Docker, l'inscription testée à la main (session 7) et, le 26 décembre, la suite de tests de SKO-40 lancée moi-même (session 12). Depuis : le 28 décembre, une partie à trois joueurs jouée à la main sur le front (PR 23), où j'ai remarqué qu'un joueur de test d'une partie non terminée restait « prêt » dans le salon ; le 29 décembre, les tests du framework JS (PR 28, 45 sur 45) et du paquet de cartes (PR 29, 67 sur 67). Le 29 au soir, la PR 26 : une partie en 3 manches dans 3 onglets, sans rien poser à la manche 2 ; j'ai vu « Manche précédente annulée » puis l'étiquette rouge « Éliminatoire » à la manche 3, et j'ai approuvé la PR. Pendant ce test, j'ai remarqué qu'un pseudo d'invité déjà utilisé est refusé : c'est voulu (index unique en base), mais rien ne libère jamais ces pseudos. Le même soir, j'ai relu les cartes « hard » de la PR 30 et je les ai acceptées (les 90 tests API de cette PR ont été lancés par l'IA, pas par moi), puis j'ai lancé moi-même les tests de l'avatar de la PR 32 (`FILTRE=avatar`, 4 réussis, 0 échoué). Le reste a été testé par les tests écrits par l'IA, et par Aatish pour le moteur. Mesure prise le 23 décembre : je teste moi-même chaque livraison avant de la considérer comme terminée.
- Les erreurs de l'IA ne m'ont pas marqué sur le moment, mais les traces en montrent plusieurs : le champ `motDePasse` au lieu de `password` dans sa commande de test, un test cité dans une consigne qui n'existait pas, `room.version` présenté à tort comme un verrou optimiste, une PR annoncée comme fermée alors qu'elle était fusionnée.
- Ce que j'ai appris : comment réaliser un projet en groupe (tickets, branches, pull requests, relecture, répartition du travail).
- Autre IA que Claude : aucune pour l'instant.
- Le code généré est signalé : commits signés « Claude » ou « Claude (assistant IA) », mention dans les textes des PR, et un journal par session dans `docs/ai-journal/`.
- Ma décision pour l'oral, écrite le 21 décembre : « Pour l'oral je verrai à la fin. Je veux d'abord avoir un projet fini et je le relirai après. » Il faut relire tout le code avant la soutenance, en commençant par le cœur des frameworks.
- Reste à faire pour le livrable Q3 : la comparaison entre une solution écrite avec l'IA et une solution écrite sans IA sur une même brique d'un framework.
