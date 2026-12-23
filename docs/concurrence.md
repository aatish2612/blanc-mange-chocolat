# Stratégie de gestion des actions concurrentes

- Ticket : SKO-23 (jalon J2, partie A3 du sujet)
- Date : 21 décembre 2026
- Code décrit : branches `feat/sko-29-api-comptes`, `feat/sko-30-api-lobby`, `feat/sko-31-moteur-partie`
- Fichiers clés : `game/api/src/Room/RoomRepository.php` (verrou), `game/api/src/Room/LobbyService.php` (lobby),
  `game/api/src/Partie/MoteurPartie.php` (partie et minuteurs), `game/api/src/Partie/PartieRepository.php` (heure)

## 1. Le problème

Dans *Blanc Mangé Chocolat*, plusieurs joueurs agissent **en même temps sur la même partie**. C'est voulu par l'angle B :
tout le monde pose sa carte pendant les mêmes 60 secondes, et tous les navigateurs interrogent le serveur chaque seconde.

Chaque requête HTTP est traitée par un processus PHP séparé, avec sa propre connexion à PostgreSQL. Sans précaution, deux
processus peuvent lire le même état, décider chacun de leur côté, puis écrire : c'est une **situation de compétition**
(*race condition*). Exemples concrets :

| Situation | Ce qui casserait sans protection |
|---|---|
| Il reste 2 places, 6 joueurs cliquent « Rejoindre » en même temps | Les 6 lisent « 6 joueurs sur 8 » et entrent tous : 12 joueurs pour 8 places |
| Les 3 derniers joueurs posent leur carte à la même milliseconde | Chacun croit ne pas être le dernier : la manche ne passe jamais au vote, ou y passe trois fois |
| Le minuteur de 60 s expire et 6 navigateurs interrogent le serveur | La manche « avance » 6 fois : on saute le vote et le résultat |
| Un joueur pose à 59,9 s, le minuteur expire à 60 s | La carte est acceptée alors que la manche est déjà au vote |
| Le réseau est lent, le navigateur renvoie la même pose | Le joueur pose deux propositions et joue 2 cartes de trop |

## 2. Décision : transaction + verrou pessimiste sur la room

Le sujet propose deux familles de solutions : « transaction et verrouillage, ou numéro de version ». **Nous avons choisi la
première** : chaque action qui modifie une partie se déroule dans une transaction qui commence par verrouiller la ligne de
la room.

```sql
BEGIN;
SELECT * FROM room WHERE id = :id FOR UPDATE;   -- RoomRepository::lock()
-- vérifications (membre ? bonne étape ? minuteur ?) puis écritures
UPDATE room SET version = version + 1 WHERE id = :id;   -- RoomRepository::bump()
COMMIT;                                         -- le verrou est relâché ici
```

`SELECT … FOR UPDATE` pose un **verrou exclusif sur la ligne** : tant que la transaction n'est pas terminée, toute autre
transaction qui demande le même verrou **attend**. Les actions sur une même room passent donc **l'une après l'autre**, et
chacune voit l'état laissé par la précédente. Les rooms différentes ne se gênent pas : le verrou porte sur une seule ligne.

Actions protégées par ce verrou : rejoindre (par l'id ou par le code), se dire prêt, lancer, quitter
(`LobbyService`), poser, voter, faire avancer les minuteurs (`MoteurPartie`).

### Pourquoi pas le verrou optimiste (numéro de version) ?

Avec un verrou optimiste, on ne bloque personne : on écrit `UPDATE … WHERE version = :version_lue`, et si zéro ligne
est modifiée, quelqu'un est passé avant, on répond 409 et le client doit réessayer.

| Critère | Verrou pessimiste (retenu) | Verrou optimiste |
|---|---|---|
| Conflits dans notre jeu | Fréquents **par conception** (pose simultanée, minuteurs, interrogations chaque seconde) | Adapté quand les conflits sont rares |
| Conséquence d'un conflit | La seconde requête attend quelques millisecondes puis s'exécute normalement | La seconde requête est refusée (409) alors qu'elle était légitime : le client doit la renvoyer |
| Code côté client | Rien de spécial | Boucle « relire, renvoyer » sur chaque action |
| Coût | Attente courte (transactions de quelques ms) ; risque d'interblocage à surveiller | Aucun blocage, mais des renvois |

Exemple décisif : 6 joueurs posent dans la même seconde. En optimiste, 5 d'entre eux recevraient un 409 « version
dépassée » pour une pose parfaitement valide, et devraient renvoyer. En pessimiste, les 6 poses sont simplement rangées en
file et toutes acceptées.

**Risque d'interblocage (*deadlock*)** : il apparaît si deux transactions prennent deux verrous dans un ordre différent.
Dans le code actuel, l'ordre est toujours le même : la ligne du joueur (`lockPlayer`, pour l'empêcher d'être dans deux
rooms à la fois) **puis** la room, ou la room seule. Il n'y a donc pas de cycle possible. Cette règle d'ordre est à
respecter dans toute nouvelle action.

### Et `room.version` alors ?

`room.version` existe bien, mais **ce n'est pas un verrou optimiste** : c'est un **compteur de changements** pour la
synchronisation (ADR-0001). Il augmente à chaque modification (`bump()`), et le navigateur envoie la dernière version
qu'il connaît : `GET /api/rooms/{id}/state?since=12`. Si rien n'a changé, la réponse fait quelques octets
(`{"changed": false, …}`) au lieu de l'état complet (mesure de sobriété, test LOB-16).

> **Écart à corriger** : trois documents décrivent encore un verrou optimiste qui n'est pas codé :
> le commentaire de `room.version` dans la migration `0002` (« UPDATE … WHERE version = :version »), la phrase
> « Ce numéro sert aussi à gérer les actions concurrentes » de l'ADR-0001, et la ligne 5 de la section 5 du
> `CLAUDE.md` (« transaction + numéro de version »). `docs/modele-donnees.md` est corrigé dans cette PR. La migration
> 0002 étant déjà fusionnée, on ne la modifie pas ; l'ADR-0001 et le `CLAUDE.md` sont à mettre à jour.

## 3. Les réponses 409 : « ton action arrive trop tard ou au mauvais moment »

Puisque les requêtes passent l'une après l'autre, la seconde voit un état qui a changé. Le serveur, qui est l'arbitre,
lui répond alors **409 Conflict** avec un code précis (format d'erreur unique `{code, message, details}`) :

| Code | Quand |
|---|---|
| `ROOM_FULL` | La room a atteint `max_joueurs` pendant que la demande attendait |
| `ROOM_STARTED` | La partie a été lancée entre-temps |
| `ALREADY_IN_ROOM` | Le joueur est déjà dans une autre room (double clic, deux onglets) |
| `WRONG_PHASE` | Action à la mauvaise étape (voter pendant la pose…) |
| `TIME_UP` | L'étape est finie à cause du minuteur |
| `ALREADY_ANSWERED` / `ALREADY_VOTED` | Le joueur a déjà posé / voté **autre chose** pour cette manche |
| `IN_GAME` | Suppression du compte demandée pendant une partie |

Chaque refus 403, 409 ou 422 est aussi **journalisé** dans `journal_action` (`JournalActions::guard`), après
l'annulation de la transaction : sinon le journal serait annulé avec elle.

### Schéma : la dernière place disputée

```mermaid
sequenceDiagram
    autonumber
    participant E as Navigateur d'Eve
    participant F as Navigateur de Fred
    participant PA as PHP (requête d'Eve)
    participant PB as PHP (requête de Fred)
    participant DB as PostgreSQL

    Note over DB: room 42 : 7 joueurs sur 8
    E->>PA: POST /api/rooms/42/join
    F->>PB: POST /api/rooms/42/join
    PA->>DB: BEGIN puis SELECT … FROM room WHERE id = 42 FOR UPDATE
    DB-->>PA: verrou accordé
    PB->>DB: BEGIN puis SELECT … FROM room WHERE id = 42 FOR UPDATE
    Note over PB,DB: Fred attend : le verrou est pris
    PA->>DB: compte les joueurs : 7 inférieur à 8, INSERT participation, version + 1
    PA->>DB: COMMIT (verrou relâché)
    PA-->>E: 200 OK
    DB-->>PB: verrou accordé, Fred lit l'état APRÈS Eve
    PB->>DB: compte les joueurs : 8 = 8
    PB->>DB: ROLLBACK, puis INSERT journal_action (IP anonymisée)
    PB-->>F: 409 ROOM_FULL
```

## 4. Les minuteurs : une échéance en base, avancée « à la prochaine requête »

PHP ne tourne que pendant une requête : il n'existe aucun processus qui « se réveille » à la fin des 60 secondes. Plutôt
que d'ajouter une tâche planifiée (cron, file de messages), le moteur fonctionne ainsi :

1. À la création d'une étape, le serveur stocke sa **date limite** : `manche.echeance_a = clock_timestamp() + 60 s`.
2. À **chaque requête** sur la room (l'interrogation `GET /state` de chaque navigateur, chaque seconde, et le début de
   chaque pose ou vote), `MoteurPartie::avancer()` vérifie si l'échéance est dépassée.
3. Le **premier** qui passe après l'échéance fait avancer la partie pour tout le monde (pose → vote → résultat → manche
   suivante). C'est l'**avancement paresseux** (*lazy*).

Détails qui comptent :

- **Une seule horloge, celle de PostgreSQL.** Toutes les échéances sont calculées et comparées avec `clock_timestamp()`,
  jamais avec l'heure de PHP ni celle du navigateur. Le client ne fait qu'afficher le compte à rebours à partir de
  `phaseEndsAt` et `serverTime` (ADR-0001).
- **`clock_timestamp()` et non `now()`** : `now()` est figé au début de la transaction. Une transaction qui a attendu le
  verrou 200 ms aurait une heure « en retard » et pourrait accepter une pose arrivée après l'échéance.
- **Lecture rapide sans verrou d'abord** (`PartieRepository::aFaireAvancer`) : dans presque tous les cas, il n'y a rien à
  faire, et on évite que 8 navigateurs fassent la queue derrière le verrou chaque seconde. S'il y a quelque chose à faire,
  on prend le verrou **et on revérifie** : l'état a pu changer entre la lecture et le verrou.
- **La pose rattrape d'abord les minuteurs** (`preparerAction`) : une pose reçue après l'échéance voit la manche déjà
  passée au vote et reçoit `409 TIME_UP`. Aucune réponse n'est acceptée après la fin de la manche (exigence de l'angle B).
- **Horodatage serveur** : `reponse.recue_a` et `vote.recu_a` valent `clock_timestamp()` à la réception. C'est ce qui
  départage le bonus de rapidité.
- **Limite** : si plus personne n'interroge, la partie reste figée… mais personne ne la regarde. Dès qu'un joueur revient,
  la boucle `avancerVerrouille` rattrape les étapes en retard (10 au maximum par appel, garde-fou `ETAPES_MAX`).

### Schéma : l'échéance d'un minuteur

```mermaid
sequenceDiagram
    autonumber
    participant A as Navigateur d'Alex
    participant B as Navigateur d'Axel
    participant PA as PHP (requête d'Alex)
    participant PB as PHP (requête d'Axel)
    participant DB as PostgreSQL

    Note over DB: manche 3 en « pose », echeance_a = 20:00:00
    Note over A,B: 20:00:00,2 : les deux navigateurs interrogent
    A->>PA: GET /api/rooms/42/state?since=57
    B->>PB: POST /api/rooms/42/rounds/3/answers (pose tardive)
    PA->>DB: lecture rapide : echeance_a ≤ clock_timestamp() ? oui
    PA->>DB: BEGIN puis SELECT … FROM room FOR UPDATE
    PB->>DB: BEGIN puis SELECT … FROM room FOR UPDATE
    Note over PB,DB: Axel attend le verrou
    PA->>DB: revérifie : toujours échue → statut = vote, nouvelle échéance +45 s, version 58
    PA->>DB: COMMIT
    PA-->>A: 200 état complet (version 58, phase vote)
    DB-->>PB: verrou accordé
    PB->>DB: rattrape les minuteurs : rien d'échu (le vote finit à 20:00:45)
    PB->>DB: la manche est au vote, pas en pose
    PB->>DB: ROLLBACK, puis INSERT journal_action
    PB-->>B: 409 TIME_UP
```

## 5. Idempotence : une action envoyée deux fois ne s'applique qu'une fois

Sur un réseau lent (« 3G lente »), le navigateur peut renvoyer une requête dont il n'a pas reçu la réponse. Le serveur
reconnaît le renvoi :

| Action | Renvoi identique | Renvoi différent | Filet de sécurité en base |
|---|---|---|---|
| Poser (`MoteurPartie::poser`) | 200 avec la proposition déjà enregistrée (201 la première fois) | 409 `ALREADY_ANSWERED` | `UNIQUE (manche_id, participation_id)` sur `reponse` ; `UNIQUE (main_carte_id)` sur `reponse_carte` |
| Voter (`MoteurPartie::voter`) | 200 avec le vote déjà enregistré | 409 `ALREADY_VOTED` | Clé primaire `(manche_id, votant_id)` sur `vote` |
| Rejoindre une room | 200 sans doublon | — | `UNIQUE (room_id, joueur_id)` sur `participation` |
| S'inscrire | — | 409 `IDENTIFIER_TAKEN` | Index unique `lower(pseudo)` |

Le contrôle se fait **sous le verrou de la room** : deux renvois simultanés passent l'un après l'autre, et le second voit
le premier. Les contraintes d'unicité de la base sont une seconde ligne de défense si un jour une action oubliait le verrou.

Côté client, le client HTTP du framework JS ne rejoue **pas** les `POST` par défaut (seuls les `GET` sont retentés) :
l'idempotence du serveur couvre le cas où l'utilisateur ou le réseau renvoie quand même.

## 6. Limitation du débit

Un client qui envoie trop de requêtes reçoit `429 TOO_MANY_REQUESTS` avec l'en-tête `Retry-After`
(`RateLimitMiddleware` du framework PHP, réglé dans `game/api/src/App.php`) :

| Portée | Limite | Pourquoi |
|---|---|---|
| Toutes les routes, par IP | 300 requêtes / minute | L'interrogation chaque seconde (60/min) reste loin en dessous |
| Connexion | 10 / minute / IP | Freine la force brute sur les mots de passe |
| Inscription et invité | 20 / heure / IP | Freine la création de comptes en masse |
| Code d'invitation | 10 / minute / IP | Rend impossible de deviner un code de 6 caractères au hasard |

Les compteurs sont des fichiers protégés par `flock` (verrou de fichier) : deux requêtes simultanées ne perdent pas un
incrément. C'est la même idée que le verrou de la room, appliquée au disque.

## 7. Preuves : les tests

Tests d'intégration contre une vraie base PostgreSQL (`docker compose exec api php game/api/tests/run.php`), 61 tests
verts le 21 décembre 2026 (PHP 8.3, PostgreSQL 16 et 18).

| Test | Ce qu'il prouve |
|---|---|
| **LOB-19** (ajouté par SKO-23) | 6 vrais processus PHP demandent les 2 dernières places **en même temps** : les 6 sont vus bloqués sur le verrou dans `pg_stat_activity`, puis exactement 2 entrent et 4 reçoivent `409 ROOM_FULL` ; jamais plus de 4 joueurs |
| **PAR-16** | Une pose venant d'un second processus **attend** le verrou de la room ; pendant l'attente, le minuteur expire ; la pose voit l'échéance passée et reçoit `409 TIME_UP`, rien n'est enregistré |
| **PAR-15** | Plusieurs interrogations après l'échéance ne font avancer la manche **qu'une fois** |
| **PAR-04** | Pose expirée → vote ; pose en retard → `409 TIME_UP` ; manche sans proposition → annulée |
| **PAR-14** | `room.version` augmente à chaque changement ; non-membre 403 |
| **LOB-09** | Room complète → `409 ROOM_FULL` ; rejoindre deux fois → 200 sans doublon (idempotence) |
| **LOB-16** | Réponse minimale quand la version n'a pas changé |
| **CPT-20** | Deux inscriptions simultanées du même pseudo : l'index unique n'en laisse passer qu'une |
| **CPT-10, LOB-07** | Limites de débit de la connexion et du code d'invitation (429) |

**Contre-épreuve faite le 21 décembre** : en retirant `FOR UPDATE` de `RoomRepository::lock()`, LOB-19 et PAR-16
échouent (plus de 2 joueurs entrent ; la pose tardive est acceptée en 201). Les tests détectent donc bien l'absence du
verrou.

> **Non couvert** : pas encore de test de deux **votes** simultanés ni de deux **poses** simultanées des derniers joueurs
> (passage au vote déclenché une seule fois). Le mécanisme est le même que LOB-19, le test serait à ajouter.

## 8. Ce que je dois savoir expliquer à l'oral

1. Pourquoi deux requêtes PHP peuvent se marcher dessus (un processus et une connexion par requête).
2. Ce que fait `SELECT … FOR UPDATE` et quand le verrou est relâché (au `COMMIT` ou au `ROLLBACK`).
3. Pourquoi pessimiste plutôt qu'optimiste **dans ce jeu** (conflits fréquents par conception).
4. La différence entre le verrou et `room.version` (compteur pour la synchro, pas un verrou).
5. Comment un minuteur expire sans tâche planifiée, et pourquoi `clock_timestamp()` plutôt que `now()`.
6. Comment le serveur reconnaît un renvoi (idempotence) et le rôle des contraintes d'unicité.
