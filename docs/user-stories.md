# User stories (SKO-21)

- **Livrable** : A1 du sujet (au moins 15 user stories, avec critères d'acceptation et priorités).
- **Auteurs** : US01 à US18 rédigées par **Axel Dabadie** (16 décembre 2026, ticket SKO-21), avant son départ du groupe. US19 à US27, mise à jour des critères et suivi : Alexandre, avec Claude (28 décembre 2026).
- **Sources** : `docs/openapi.yaml`, `docs/machine-etats.md`, cahier des charges (CDC), code de `main` au 28 décembre 2026.
- **Parcours et diagrammes** : `docs/parcours-joueurs.md` (SKO-20).

## Comment lire ce document

Une user story dit **qui** veut **quoi** et **pourquoi**. Ses critères d'acceptation disent comment vérifier que c'est fait : chacun se répond par oui ou par non.

**Priorité (MoSCoW)**

| Priorité | Sens |
|---|---|
| Must | Sans elle, le jeu n'est pas livrable ou le sujet n'est pas respecté |
| Should | Importante, à faire dès que les Must sont finies |
| Could | Bonus, seulement s'il reste du temps |
| Won't | Écartée pour cette version, gardée pour mémoire |

**État** : ce qui existe vraiment dans le code, séparé entre serveur (API) et écran.

| État | Sens |
|---|---|
| Fait | Dans `main`, avec des tests |
| En relecture | Codé, mais pas encore fusionné dans `main` |
| À faire | Pas codé |

Une story est **terminée** quand son API et son écran sont faits. Au 28 décembre, aucun écran n'est encore dans `main`.

## Vue d'ensemble

| ID | Story | Priorité | API | Écran |
|---|---|---|---|---|
| US01 | S'inscrire, se connecter, jouer en invité | Must | Fait | En relecture (PR 23) |
| US02 | Rejoindre une partie par la liste ou par code | Must | Fait | En relecture (PR 23) |
| US03 | Poser ses cartes | Must | Fait | À faire (SKO-33) |
| US04 | Désigner une réponse (juge ou vote) | Must | Fait | À faire (SKO-33) |
| US05 | Voir les scores | Must | Fait | À faire (SKO-33) |
| US06 | Enchérir sur des cartes | Could | À faire | À faire |
| US07 | Reprendre sa partie après une coupure | Must | Fait | En relecture (PR 23) pour la salle d'attente, à faire pour la partie |
| US08 | Suivre la partie en spectateur | Won't | Non prévu | Non prévu |
| US09 | Gagner un bonus de rapidité | Must | Fait | À faire (SKO-33) |
| US10 | Signaler une carte | Should | En relecture (PR 19) | À faire |
| US11 | Ajouter ses propres cartes | Won't | Non prévu | Non prévu |
| US12 | Créer une partie | Must | Fait | En relecture (PR 23) |
| US13 | Lancer la partie | Must | Fait | En relecture (PR 23) |
| US14 | Exclure un joueur | Could | À faire | À faire |
| US15 | Proposer une revanche | Should | Fait | À faire |
| US16 | Traiter les signalements sans code | Must | En relecture (PR 19) | En relecture (`feat/sko-38-n8n`) |
| US17 | Masquer une carte | Should | En relecture (PR 19), incomplet | En relecture (`feat/sko-38-n8n`) |
| US18 | Suivre l'activité du jeu | Could | En relecture (PR 19) | En relecture (`feat/sko-38-n8n`) |
| US19 | Se préparer en salle d'attente | Must | Fait | En relecture (PR 23) |
| US20 | Jouer une manche limitée dans le temps | Must | Fait | À faire (SKO-33) |
| US21 | Connaître le vainqueur | Must | Fait | À faire (SKO-33) |
| US22 | Quitter sans bloquer les autres | Must | Fait | En relecture (PR 23) |
| US23 | Consulter son historique et le classement général | Should | Fait | À faire |
| US24 | Discuter pendant la partie | Should | À faire | À faire |
| US25 | Gérer son profil et ses données | Should | Fait en partie | À faire |
| US26 | Jouer avec des cartes nouvelles, sans doublon | Must | À faire pour l'IA (SKO-34) | Sans écran |
| US27 | Jouer au clavier et avec un lecteur d'écran | Must | Sans objet | En relecture (PR 23) pour 4 écrans, à faire pour la partie |

**Total : 27 stories**, dont 16 Must, 6 Should, 3 Could et 2 Won't.

## Joueur

### US01 : s'inscrire, se connecter, jouer en invité (Must)

En tant que **joueur**, je veux **créer un compte, me connecter ou jouer en invité**, afin de **commencer vite, avec ou sans compte**.

- Le pseudo fait 3 à 20 caractères : lettres sans accent, chiffres, `_` et `-`. Aucun e-mail n'est demandé.
- Le mot de passe fait au moins 8 caractères et il est stocké haché.
- Un pseudo déjà pris est refusé avec un message (409 `IDENTIFIER_TAKEN`).
- Un mauvais mot de passe et un pseudo inconnu donnent le même message, pour ne pas révéler quels comptes existent.
- Après 10 essais de connexion par minute, le serveur bloque (429).
- Un invité ne saisit qu'un pseudo.
- Recharger la page ne déconnecte pas. Fermer l'onglet, si.

Tests : CPT-01 à CPT-12.

### US02 : rejoindre une partie (Must)

En tant que **joueur**, je veux **rejoindre une partie depuis la liste ou avec un code**, afin de **jouer avec des inconnus ou avec mes amis**.

- Le salon liste les parties publiques en attente qui ont des places libres, et se met à jour toutes les 3 s.
- Je peux filtrer par mode de jeu, par contenu et par nombre de places libres.
- Le code fait 6 lettres ou chiffres. Le lien d'invitation fait la même chose en un clic.
- Un code inconnu, une partie complète ou déjà commencée affiche un message clair (404 `INVALID_CODE`, 409 `ROOM_FULL`, 409 `ROOM_STARTED`).
- Une partie privée n'est pas dans la liste, et on ne peut pas y entrer sans son code (403 `PRIVATE_ROOM`).
- Je ne peux être que dans une partie à la fois (409 `ALREADY_IN_ROOM`).

Tests : LOB-03 à LOB-09. Détail : parcours 1.

### US03 : poser ses cartes (Must)

En tant que **joueur**, je veux **poser une ou plusieurs cartes blanches**, afin de **compléter la carte noire de façon drôle**.

- J'ai 7 cartes en main, complétées après chaque manche.
- Je pose autant de cartes que de trous (1 à 3), et leur ordre compte.
- Je ne peux poser que des cartes de ma main (422 `CARD_NOT_IN_HAND`).
- Une pose reçue après la fin du temps est refusée (409 `TIME_UP`).
- Envoyer deux fois la même pose ne compte qu'une fois.
- En mode Juge, le juge ne pose pas (403 `JUDGE_CANNOT_ANSWER`).

Tests : PAR-02, PAR-04, PAR-16. Détail : parcours 2.

### US04 : désigner une réponse (Must)

En tant que **juge ou votant**, je veux **désigner la meilleure réponse, ou la plus nulle en manche Éliminatoire**, afin de **décider qui marque ou perd un point**.

- Les réponses sont mélangées et anonymes. Les auteurs sont révélés avec les points.
- En mode Juge, seul le juge choisit (403 `NOT_JUDGE`). En mode Collectif, tout le monde vote, juge compris.
- Je ne peux pas voter pour ma réponse (422 `OWN_PROPOSITION`), ni voter deux fois (409 `ALREADY_VOTED`).
- En cas d'égalité, la voix du juge départage, sinon l'heure de pose.

Tests : PAR-03, PAR-05, PAR-06, REG-02 à REG-04.

### US05 : voir les scores (Must)

En tant que **joueur**, je veux **voir les scores pendant la partie**, afin de **savoir où j'en suis**.

- Les scores se mettent à jour après chaque manche, sans recharger la page.
- Le résultat de la manche montre le gagnant (ou la pire carte), les points et leur raison.
- Le résultat reste affiché 8 s avant la manche suivante.

Tests : PAR-05, PAR-06, REG-05, REG-06.

### US06 : enchérir sur des cartes (Could)

En tant que **joueur**, je veux **enchérir sur des cartes blanches**, afin d'**améliorer ma main**.

- Une vente a lieu à la manche 1, puis toutes les 5 manches, pendant 30 s.
- Les mises sont secrètes et leur total ne dépasse pas mon solde.
- Seul le gagnant paie.

Bonus depuis la décision du 18 décembre (SKO-18). Rien n'est prévu dans la base ni dans l'API.

### US07 : reprendre sa partie après une coupure (Must)

En tant que **joueur**, je veux **retrouver ma partie après une coupure**, afin de **ne pas perdre ma place ni mes points**.

- Pendant une coupure, un bandeau indique que le jeu essaie de se reconnecter, et il réessaie tout seul.
- Après 60 s sans nouvelles, les autres me voient « Absent ».
- Si je reviens pendant la partie, je retrouve la même main et le même score, même après plus de 60 s.
- Mon absence ne bloque pas la manche : le minuteur la fait avancer.

Tests : LOB-17, PAR-13.

### US08 : suivre la partie en spectateur (Won't)

En tant que **spectateur**, je veux **suivre une partie sans y jouer**, afin de **regarder mes amis**.

- Je vois la partie, sans pouvoir poser ni voter.
- Je ne vois jamais la main des joueurs.

Écartée : cette story servait aux joueurs éliminés, et plus personne n'est éliminé (la pire carte fait perdre 1 point, SKO-18). Une partie commencée refuse les nouveaux (409 `ROOM_STARTED`).

### US09 : gagner un bonus de rapidité (Must)

En tant que **joueur**, je veux **gagner un bonus quand je réponds vite et bien**, afin d'**être récompensé dans un jeu en temps limité**.

- Le premier à poser gagne +1, ou +2 en manche Éclair.
- Le bonus n'est donné que si sa réponse reçoit au moins une voix (en mode Juge : si elle est choisie).
- Il n'y a pas de bonus en manche Éliminatoire ni en manche de départage.
- L'ordre d'arrivée est celui du serveur, jamais celui du navigateur.

Tests : REG-05, REG-06.

### US10 : signaler une carte (Should)

En tant que **joueur**, je veux **signaler une carte choquante**, afin de **la faire retirer**.

- Je choisis un motif : haineux, sexuel, violent, personne réelle ou autre.
- Je ne peux signaler une carte qu'une fois (409 `ALREADY_REPORTED`).
- Je ne peux signaler que les cartes d'une partie à laquelle j'ai participé (403 `NOT_MEMBER`).
- Une confirmation s'affiche.

Tests : WH-02, WH-03 (PR 19). Une **réponse** entière ne peut pas être signalée, seulement une carte. Détail : parcours 3.

### US11 : ajouter ses propres cartes (Won't)

En tant que **joueur**, je veux **écrire mes propres cartes**, afin de **personnaliser la partie**.

- Une carte fait 200 caractères au maximum.
- Elle n'existe que dans la partie où je l'ai écrite.

### US19 : se préparer en salle d'attente (Must)

En tant que **joueur**, je veux **voir qui est là et dire que je suis prêt**, afin de **commencer quand tout le monde est prêt**.

- Les arrivées, les départs et les « Prêt » des autres apparaissent en 3 s environ, sans recharger la page.
- Je peux changer d'avis tant que la partie n'est pas lancée.
- Une phrase dit ce qu'on attend, par exemple « Encore 1 joueur à attendre : Noah n'est pas prêt ».
- Un joueur absent depuis 60 s ne bloque plus le lancement (branche `feat/salle-attente-absents`, à fusionner).

Tests : LOB-10, LOB-16, LOB-17, ABS-01, ABS-03.

### US20 : jouer une manche limitée dans le temps (Must)

En tant que **joueur**, je veux **voir le temps qu'il me reste**, afin de **répondre avant la fin**.

- La pose dure 60 s, plus 20 s par trou supplémentaire, ou 20 s en manche Éclair. Le vote dure 45 s.
- Le compte à rebours suit l'heure du serveur, avec moins de 1 s d'écart entre les joueurs.
- Si tout le monde a répondu, on passe à la suite sans attendre.
- Une manche sans réponse ou sans vote est annulée, et la partie continue.
- Les trois types de manches s'enchaînent : Classique, Éclair, Éliminatoire.

Tests : PAR-04, PAR-15, REG-01. L'écart de 1 s se mesurera sur l'écran de partie.

### US21 : connaître le vainqueur (Must)

En tant que **joueur**, je veux **voir le classement final**, afin de **savoir qui a gagné**.

- La partie s'arrête au nombre de manches ou de points choisi par l'hôte.
- En cas d'égalité en tête, seuls les joueurs à égalité jouent une manche de départage.
- Après deux départages annulés de suite, la victoire est partagée.
- L'écran de fin montre le classement et permet de retourner au salon.

Tests : PAR-07 à PAR-11.

### US22 : quitter sans bloquer les autres (Must)

En tant que **joueur**, je veux **quitter une partie à tout moment**, afin de **partir sans gêner les autres**.

- Si l'hôte part, le rôle passe au joueur arrivé le plus tôt.
- Une partie en cours sous 3 joueurs connectés pendant 120 s est abandonnée. Si un joueur revient à temps, elle continue.
- Une salle d'attente vide disparaît du salon.

Tests : LOB-14, LOB-15, PAR-12, PAR-13.

### US23 : consulter son historique et le classement général (Should)

En tant que **joueur avec un compte**, je veux **revoir mes parties et me situer parmi les autres**, afin de **suivre mes progrès**.

- L'historique liste mes parties terminées, de la plus récente à la plus ancienne, avec mon rang et mon score.
- Le classement général trie par victoires, puis par points.
- Les deux listes sont paginées.

- Une room quittée avant le lancement n'apparaît pas dans l'historique.
- Un compte supprimé reste dans l'historique des autres (« Joueur supprimé »), mais sort du classement général.

Fait côté API (`GET /api/me/history`, `GET /api/leaderboard`), écrans à faire. **Demandé par le sujet (B4).**

Tests : HIS-01 à HIS-07, CLG-01 à CLG-05.

### US24 : discuter pendant la partie (Should)

En tant que **joueur**, je veux **écrire aux autres joueurs**, afin de **réagir et de me concerter avant le vote**.

- Un message fait 1 à 280 caractères. Un message vide ou trop long est refusé.
- Trop de messages d'affilée sont bloqués (429).
- Seuls les membres de la partie lisent et écrivent.

Codé côté serveur (`/api/rooms/{roomId}/messages`, table `message`, SKO-42) ; reste l'écran. **Demandé par le sujet (B4).**

### US25 : gérer son profil et ses données (Should)

En tant que **joueur**, je veux **voir mes statistiques et contrôler mes données**, afin de **garder la main sur mon compte**.

- Je vois mes parties, victoires, points et manches gagnées, et je peux changer de pseudo. *Fait côté API.*
- Je peux supprimer mon compte, sauf pendant une partie (409 `IN_GAME`). Mes anciennes parties restent, au nom de « Joueur supprimé ». *Correction en relecture (PR 22).*
- Je choisis mon avatar dans une liste. *Fait côté API (`PATCH /api/me`), écran à faire.*
- Je peux télécharger mes données. *À faire (`GET /api/me/export`).*

Tests : CPT-15 à CPT-19, CPT-24 à CPT-27.

### US26 : jouer avec des cartes nouvelles, sans doublon (Must)

En tant que **joueur**, je veux **des cartes différentes à chaque partie**, afin de **ne pas m'ennuyer**.

- Aucune carte n'apparaît deux fois dans une partie.
- Les cartes sont générées par une IA appelée par le serveur. La clé n'est jamais dans le navigateur.
- Si l'IA échoue, la partie démarre avec le paquet de cartes de secours.
- Une partie classique ne contient jamais de carte Hard.

État : le tirage dans le paquet de secours marche (PAR-01), le paquet complet attend sa fusion (`feat/sko-35-paquet-cartes`, tests CAR-01 à CAR-07). La génération par IA n'est pas codée (SKO-34).

### US27 : jouer au clavier et avec un lecteur d'écran (Must)

En tant que **joueur qui n'utilise pas la souris ou l'écran**, je veux **tout faire au clavier et entendre ce qui change**, afin de **jouer comme les autres**.

- Chaque action se fait au clavier et l'élément actif est toujours visible.
- Les changements importants sont annoncés, sans rafale : le minuteur seulement à 30, 10 et 5 s.
- Aucune information n'est donnée par la couleur seule.
- Les contrastes sont d'au moins 4,5 et les zones à toucher font au moins 44 px.

À vérifier par l'audit RGAA de 5 écrans.

## Hôte

### US12 : créer une partie (Must)

En tant qu'**hôte**, je veux **créer une partie et la régler**, afin d'**inviter mes amis à jouer comme on aime**.

- Je choisis le nom (3 à 40 caractères), l'accès public ou privé, le mode Juge ou Collectif, le contenu, la fin (1 à 50 manches ou points) et 3 à 8 joueurs.
- Le contenu Hard oblige à accepter un avertissement 18+.
- Je reçois un code à 6 caractères et un lien à copier. Moi seul les vois.

Tests : LOB-01, LOB-02, LOB-06.

### US13 : lancer la partie (Must)

En tant qu'**hôte**, je veux **lancer la partie quand le groupe est prêt**, afin de **ne laisser personne derrière**.

- Le bouton est actif à partir de 3 joueurs, tous prêts.
- Seul l'hôte peut lancer (403 `NOT_HOST`), même en appelant directement l'API.
- Les réglages ne changent plus après la création.

Tests : LOB-10 à LOB-12, ABS-02, ABS-04, ABS-05.

### US14 : exclure un joueur (Could)

En tant qu'**hôte**, je veux **exclure un joueur qui gêne la partie**, afin de **protéger le groupe**.

- Le joueur exclu quitte la partie et ne peut pas y revenir, même avec le code.
- Seul l'hôte peut exclure.

Rien n'est prévu dans la base ni dans l'API.

### US15 : proposer une revanche (Should)

En tant que **joueur d'une partie finie**, je veux **relancer une partie avec le même groupe**, afin d'**enchaîner sans tout recréer**.

- Une nouvelle partie est créée avec les mêmes réglages.
- Tout joueur de la partie finie peut la proposer, et il en devient l'hôte. La réserver à l'hôte bloquerait le groupe s'il est parti.
- Les joueurs de la partie finie sont invités à la rejoindre, sans code, même si la partie est privée.
- Une seule revanche par partie (409 `REMATCH_EXISTS`), sauf si elle a été abandonnée.

Fait côté API (`POST /api/rooms/{roomId}/rematch`, `revancheId` dans `GET /state`), bouton à faire. **Demandé par le sujet (B4).**

Tests : REV-01 à REV-08.

## Équipe du studio

### US16 : traiter les signalements sans code (Must)

En tant que **modérateur**, je veux **traiter les signalements dans un formulaire**, afin de **ne plus ouvrir la base de données**.

- La liste montre les cartes signalées, les plus signalées d'abord. Leur texte ne s'affiche qu'après un choix.
- Je décide de masquer ou de garder la carte, et la date est enregistrée.
- L'outil demande un mot de passe et passe par l'API, jamais par la base.
- Un appel sans clé ou mal signé est refusé (401) et journalisé.

Tests : WH-04 à WH-06 (PR 19), NC-02 et NC-05 (n8n).

### US17 : masquer une carte (Should)

En tant que **modérateur**, je veux **qu'une carte choquante ne soit plus tirée**, afin de **protéger les joueurs**.

- À 3 signalements, la carte est masquée automatiquement et je reçois un e-mail.
- Une carte masquée n'est plus piochée dans la partie en cours. *Fait (PR 19).*
- Elle n'est plus tirée dans les parties suivantes. **Pas respecté, voir « Points à trancher ».**
- Elle reste dans l'historique des parties.

Tests : WH-06 (PR 19), NC-01 (n8n).

### US18 : suivre l'activité du jeu (Could)

En tant que **membre du studio**, je veux **recevoir les chiffres de la semaine**, afin de **suivre l'activité sans écrire de SQL**.

- Un e-mail part chaque lundi à 9 h : parties, manches, durée moyenne, nouveaux joueurs.
- Aucun e-mail si la semaine est vide.
- Aucun pseudo n'est gardé dans les statistiques.

Tests : NC-06. NC-07 (envoi réel un lundi) n'est pas encore fait.

## Ce qui a changé depuis la version d'Axel

| Story | Avant | Maintenant | Pourquoi |
|---|---|---|---|
| US01 | Pseudo de 2 à 20 caractères | 3 à 20 | Contrat d'API et base |
| US05 | Points, argent, joueurs éliminés | Points | Enchères et élimination retirées (SKO-18) |
| US06 | Must | Could | Enchères en bonus (SKO-18) |
| US07 | Retour possible pendant 60 s | Retour possible toute la partie | Comportement réel : 60 s est le délai avant d'être « Absent » |
| US08 | Must | Won't | Plus de joueur éliminé (SKO-18) |
| US09 | Should, +1 | Must, +1 ou +2 en Éclair | Le bonus de rapidité est imposé par l'angle B |
| US10 | Carte ou réponse | Carte | Seule la route des cartes existe |
| US13 | À partir de 3 joueurs | À partir de 3 joueurs, tous prêts | Machine à états |
| US14 | Should | Could | Absente du CDC et de l'API |
| US15 | Could | Should | Priorité du CDC |
| US18 | Tableau filtrable, cartes gagnantes | E-mail hebdomadaire | Automatisation 2 du CDC |

## Points à trancher

1. **US17 : une carte masquée revient à la partie suivante.** Chaque partie reçoit une copie du paquet (`carte_secours` copiée dans `carte`). Masquer change seulement la copie de cette partie. Il faudrait aussi désactiver la carte dans le paquet. Pour la même raison, les 3 signalements doivent venir de la même partie.
2. **US23, US24 et US15 sont demandés par le sujet (B4) mais pas codés** (l'avatar d'US25 est fait côté API). Le CDC les classe en Should. À placer dans le planning avant le 19 janvier.
3. **US07 : le CDC (2.5) prévoit de remplacer un juge déconnecté.** Dans le code, la manche attend la fin des 45 s, puis elle est annulée. Garder ce choix ou le corriger.
4. **Les priorités de US09, US14 et US15 ont changé.** À valider par Alexandre et Aatish.
