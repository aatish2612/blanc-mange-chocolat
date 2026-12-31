# Dictionnaire des données (SKO-22)

Pour chaque champ : son type, s'il peut être vide, sa valeur par défaut, ce que la base refuse et ce que PHP vérifie avant.
Complète `docs/modele-donnees.md` (MCD, MLD, choix de conception). État du schéma : migrations 0001 à 0008. En cas d'écart, c'est le SQL qui fait foi.

## Comment lire les tableaux

- **Vide ?** : « non » = `NOT NULL`, la base refuse une ligne sans cette valeur.
- **Défaut** : valeur mise par la base si on n'en donne pas. « — » = aucune.
- **Règles de la base** : dernier filet de sécurité, vrai même si le code PHP a un bug.
- **Validation PHP** : premier filet, avec un message clair pour le joueur (422 = donnée invalide, 409 = action impossible maintenant, 403 = pas le droit). « serveur » = la valeur est écrite par le code, le client ne peut pas l'envoyer. « moteur » = écrit ou vérifié par le moteur de partie (`game/api/src/Partie/`, SKO-31).
- **PK** = clé primaire, **FK** = clé étrangère. `CASCADE` = si la ligne visée est supprimée, celle-ci l'est aussi.

Types utilisés :

| Type | Pourquoi |
|---|---|
| `BIGINT` identité | Numéro créé par la base (`GENERATED ALWAYS`) : le code ne peut pas en choisir un lui-même par erreur |
| `VARCHAR(n)` + `CHECK (… IN …)` | Liste fermée. Préféré à `ENUM` : retirer une valeur d'un `ENUM` PostgreSQL oblige à recréer le type |
| `TIMESTAMPTZ` | Un instant précis, sans ambiguïté de fuseau horaire |
| `SMALLINT` | Petits nombres bornés (points, trous, joueurs) |

`now()` est l'heure de début de la transaction. `clock_timestamp()` est l'heure réelle, utilisée quand l'ordre d'arrivée compte (poses et votes).

## Comptes

### joueur

Un invité (pseudo seul) ou un compte (pseudo et mot de passe).

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| type_compte | VARCHAR(6) | non | `invite` | `invite` ou `compte` | serveur, selon la route appelée |
| pseudo | VARCHAR(20) | non | — | `^[A-Za-z0-9_-]{3,20}$` ; unique sans tenir compte de la casse | obligatoire, texte, 3 à 20 caractères, mêmes caractères autorisés ; déjà pris : 409 |
| mot_de_passe_hash | VARCHAR(255) | oui | — | rempli si et seulement si `type_compte = compte` | mot de passe de 8 caractères minimum et 72 octets maximum, haché avant l'écriture, jamais renvoyé |
| avatar | SMALLINT | non | au hasard, 0 à 5 | ≥ 0 | nombre entier de 0 à 5 (numéro de l'image dans le front) |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |

### session

Une ligne par appareil connecté.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| jeton_hash | CHAR(64) | non | — | PK ; 64 caractères hexadécimaux | serveur : SHA-256 du jeton, le jeton en clair n'est jamais stocké |
| joueur_id | BIGINT | non | — | FK `joueur`, CASCADE | serveur |
| expire_a | TIMESTAMPTZ | non | — | après `cree_a` | serveur : 8 h après la connexion ; jeton expiré : 401 |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |

## Parties et joueurs

### room

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| code | CHAR(6) | non | — | unique ; `^[A-Z0-9]{6}$` | serveur : tiré au hasard ; à la saisie, 6 caractères, minuscules acceptées |
| nom | VARCHAR(40) | non | — | 3 à 40 caractères, espaces du début et de la fin non comptés | obligatoire, espaces retirés puis 3 à 40 caractères |
| visibilite | VARCHAR(8) | non | `publique` | `publique`, `privee` | obligatoire, même liste |
| mode | VARCHAR(9) | non | `collectif` | `juge`, `collectif` | obligatoire, même liste |
| contenu | VARCHAR(9) | non | `classique` | `classique`, `hard` | obligatoire, même liste ; `hard` exige `avertissementHardAccepte = true` |
| fin_type | VARCHAR(7) | non | `manches` | `manches`, `points` | obligatoire, même liste (champ `finType`) |
| fin_valeur | SMALLINT | non | 10 | 1 à 50 | obligatoire, entier de 1 à 50 (champ `finValeur`) |
| statut | VARCHAR(10) | non | `attente` | `attente`, `prete`, `en_cours`, `terminee`, `abandonnee` | serveur : transitions de `docs/machine-etats.md` |
| max_joueurs | SMALLINT | non | 8 | 3 à 8 | obligatoire, entier de 3 à 8 (champ `maxJoueurs`) |
| version | INTEGER | non | 1 | au moins 1 | serveur : +1 à chaque changement, lue par l'interrogation courte (`?since=`) |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |
| terminee_a | TIMESTAMPTZ | oui | — | remplie si et seulement si `statut` vaut `terminee` ou `abandonnee` ; pas avant `cree_a` | serveur |
| sous_effectif_depuis | TIMESTAMPTZ | oui | — | | moteur : heure du passage sous 3 joueurs connectés, vide si l'effectif suffit ; après 120 s, la partie est abandonnée |
| revanche_de | BIGINT | oui | — | FK vers `room` (SET NULL) ; une seule revanche non abandonnée par partie (index unique partiel) | serveur : partie terminée dont cette room est la revanche |

### participation

Un joueur dans une room.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK ; unique avec `room_id` (cible des FK composées) | serveur |
| room_id | BIGINT | non | — | FK `room`, CASCADE ; unique avec `joueur_id` | room existante et ouverte, place libre |
| joueur_id | BIGINT | non | — | FK `joueur`, CASCADE | serveur : lu dans le jeton, jamais dans le corps de la requête |
| est_hote | BOOLEAN | non | `false` | un seul hôte par room (index unique partiel) | serveur |
| est_prete | BOOLEAN | non | `false` | | obligatoire, vrai ou faux (champ `pret`) |
| rejoint_a | TIMESTAMPTZ | non | `now()` | | serveur |
| parti_a | TIMESTAMPTZ | oui | — | pas avant `rejoint_a` | serveur ; vide = toujours dans la room |
| echeance_reconnexion_a | TIMESTAMPTZ | oui | — | | aucun code ne l'écrit pour l'instant : la présence se déduit de `vu_a` |
| vu_a | TIMESTAMPTZ | non | `now()` | | serveur : dernier appel à `/state` ; « connecté » = moins de 60 s |

## Cartes

### carte

Cartes d'une partie.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK ; unique avec `room_id` (cible des FK composées) | serveur |
| room_id | BIGINT | non | — | FK `room`, CASCADE | serveur |
| couleur | VARCHAR(7) | non | — | `noire`, `blanche` | moteur : copiée depuis `carte_secours` au lancement |
| texte | VARCHAR(200) | non | — | pas vide ; unique par room et couleur, sans tenir compte de la casse | serveur |
| nb_trous | SMALLINT | oui | — | noire : 1 à 3 obligatoire ; blanche : toujours vide | serveur |
| active | BOOLEAN | non | `true` | | moteur : une carte à `false` n'est plus distribuée ; la route de modération reste à écrire (SKO-37) |

### carte_secours

Cartes préenregistrées, copiées dans `carte` au lancement de chaque partie. Quand l'IA sera branchée (SKO-34), elles ne serviront plus que de secours. Remplie par le seed 001, jamais par un joueur : pas de validation PHP.

| Champ | Type | Vide ? | Défaut | Règles de la base |
|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK |
| couleur | VARCHAR(7) | non | — | `noire`, `blanche` |
| texte | VARCHAR(200) | non | — | pas vide ; unique par couleur, sans tenir compte de la casse |
| nb_trous | SMALLINT | oui | — | noire : 1 à 3 obligatoire ; blanche : toujours vide |
| contenu | VARCHAR(9) | non | `classique` | `classique`, `hard` |

### main_carte

Cartes blanches distribuées. La main actuelle = celles qui ne sont pas encore dans `reponse_carte`.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| participation_id | BIGINT | non | — | FK `participation`, CASCADE | moteur : main complétée à 7 cartes |
| carte_id | BIGINT | non | — | FK `carte`, CASCADE ; unique (une carte est distribuée une seule fois) | moteur |
| recue_a | TIMESTAMPTZ | non | `now()` | | serveur |

## Déroulement d'une manche

### manche

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| room_id | BIGINT | non | — | FK `room`, CASCADE ; une seule manche en cours par room (index unique partiel) | serveur |
| numero | SMALLINT | non | — | au moins 1 ; unique dans la room | moteur |
| type | VARCHAR(12) | non | `classique` | `classique`, `eliminatoire`, `eclair` | moteur |
| statut | VARCHAR(8) | non | `pose` | `pose`, `vote`, `resultat`, `terminee`, `annulee` | moteur : action à la mauvaise étape : 409 `WRONG_PHASE` |
| est_departage | BOOLEAN | non | `false` | si vrai, `type` doit être `classique` | moteur |
| carte_noire_id | BIGINT | non | — | FK composée (carte, room) : carte de la même room ; unique | moteur |
| juge_id | BIGINT | non | — | FK composée (participation, room) : juge de la même room | moteur |
| echeance_a | TIMESTAMPTZ | oui | — | | moteur : date limite de l'étape ; action trop tardive : 409 `TIME_UP` ; vide quand la manche est finie |
| version | INTEGER | non | 1 | au moins 1 | moteur : +1 à chaque changement d'étape |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |

### reponse

La proposition d'un joueur pour une manche.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK ; unique avec `manche_id` (cible de la FK de `vote`) | serveur |
| manche_id | BIGINT | non | — | FK `manche`, CASCADE ; unique avec `participation_id` : une proposition par joueur | moteur : étape `pose` ; même proposition renvoyée : 200 sans effet ; proposition différente : 409 `ALREADY_ANSWERED` |
| participation_id | BIGINT | non | — | FK `participation`, CASCADE | moteur : en mode Juge, le juge ne pose pas (403 `JUDGE_CANNOT_ANSWER`) ; en départage, seuls les ex æquo posent (403 `NOT_IN_TIEBREAK`) |
| recue_a | TIMESTAMPTZ | non | `clock_timestamp()` | | serveur : sert au bonus de rapidité, l'heure du client est ignorée |

### reponse_carte

Les cartes d'une proposition, dans l'ordre des trous.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| reponse_id | BIGINT | non | — | PK avec `position` ; FK `reponse`, CASCADE | serveur |
| position | SMALLINT | non | — | PK avec `reponse_id` ; 1 à 3 | moteur : autant de cartes que de trous (422 `WRONG_CARD_COUNT`) |
| main_carte_id | BIGINT | non | — | FK `main_carte`, CASCADE ; unique : une carte est jouée une seule fois | moteur : carte présente dans la main du joueur et citée une seule fois (422 `CARD_NOT_IN_HAND`) |

### vote

En mode Juge, le choix du juge est son vote.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| manche_id | BIGINT | non | — | PK avec `votant_id` : un vote par manche ; FK composée (reponse, manche) | moteur : étape `vote` ; même vote renvoyé : 200 sans effet ; vote différent : 409 `ALREADY_VOTED` |
| votant_id | BIGINT | non | — | PK avec `manche_id` ; FK `participation`, CASCADE | moteur : en mode Juge, seul le juge vote (403 `NOT_JUDGE`) |
| reponse_id | BIGINT | non | — | FK composée (reponse, manche), CASCADE : la proposition est bien celle de cette manche | moteur : entier obligatoire (champ `propositionId`) ; proposition de cette manche (422 `UNKNOWN_PROPOSITION`) ; pas la sienne (422 `OWN_PROPOSITION`) |
| recu_a | TIMESTAMPTZ | non | `clock_timestamp()` | | serveur |

### score

Une ligne par gain ou perte de points. Le total n'est pas stocké : la vue `classement` le calcule.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| participation_id | BIGINT | non | — | FK `participation`, CASCADE ; unique avec `manche_id` et `motif` | moteur |
| manche_id | BIGINT | non | — | FK `manche`, CASCADE | moteur |
| motif | VARCHAR(14) | non | — | `victoire`, `bonus_rapidite`, `pire_carte` | moteur |
| points | SMALLINT | non | — | victoire : 1 ; bonus : 1 ou 2 ; pire carte : -1 | moteur : pas de -1 si le total est déjà à 0 |

## Chat

### message

Les messages du chat de partie (migration 0012, SKO-42). Gardés 30 jours.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| room_id | BIGINT | non | — | FK composée `(room_id, auteur_id)` vers `participation`, `CASCADE` : l'auteur a forcément rejoint la room | membre présent, sinon 403 |
| auteur_id | BIGINT | non | — | même FK composée | serveur : joueur connecté |
| texte | VARCHAR(280) | non | — | pas vide | 1 à 280 caractères après nettoyage des espaces, au moins un caractère visible |
| cree_a | TIMESTAMPTZ | non | `clock_timestamp()` | | serveur |

## Modération et sécurité

### signalement

La table existe, les routes de l'API ne sont pas encore écrites : la dernière colonne donne le contrat prévu.

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| auteur_id | BIGINT | non | — | FK `joueur`, CASCADE ; un seul signalement par auteur et par cible | serveur : lu dans le jeton |
| carte_id | BIGINT | oui | — | FK `carte`, CASCADE ; une carte ou une réponse, jamais les deux ni aucune | à faire |
| reponse_id | BIGINT | oui | — | FK `reponse`, CASCADE ; même règle | à faire |
| motif | VARCHAR(15) | non | `autre` | `haineux`, `sexuel`, `violent`, `personne_reelle`, `autre` | à faire : même liste |
| statut | VARCHAR(6) | non | `ouvert` | `ouvert`, `traite`, `rejete` | à faire (SKO-37) |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |
| traite_a | TIMESTAMPTZ | oui | — | vide si et seulement si `statut = ouvert` | serveur |

### journal_action

Les actions refusées (tentatives de triche, erreurs d'étape).

| Champ | Type | Vide ? | Défaut | Règles de la base | Validation PHP |
|---|---|---|---|---|---|
| id | BIGINT identité | non | auto | PK | serveur |
| joueur_id | BIGINT | oui | — | FK `joueur`, `SET NULL` : la trace reste, sans le joueur | serveur |
| room_id | BIGINT | oui | — | FK `room`, `SET NULL` | serveur |
| action | VARCHAR(40) | non | — | pas vide | serveur |
| motif | VARCHAR(200) | non | — | | serveur : coupé à 200 caractères |
| ip_anonymisee | INET | non | — | déjà tronquée : /24 en IPv4, /48 en IPv6 | serveur : tronquée avant l'écriture |
| cree_a | TIMESTAMPTZ | non | `now()` | | serveur |

## Vue et table technique

**classement** (vue, calculée à chaque lecture) : `room_id`, `participation_id`, `joueur_id`, `total` (somme des points, 0 si aucun), `rang` (1 = en tête, ex æquo au même rang).

**participation_jouee** (vue, migration 0014) : `participation_id`, `room_id`, `joueur_id`, `terminee_a`. Une ligne par joueur et par partie terminée qu'il a vraiment jouée. Un joueur parti avant la première manche n'y est pas.

**schema_migrations** : `version` (VARCHAR(100), PK, nom du fichier SQL) et `applique_a` (TIMESTAMPTZ, `now()`). Évite d'appliquer deux fois la même migration.

## Limite connue : supprimer un compte qui a été juge

Les FK composées de `manche` (juge et carte noire) n'ont pas de `CASCADE`. Supprimer un `joueur` supprime ses participations, mais si l'une d'elles a été juge, la base refuse toute la suppression (`manche_juge_meme_room`). `DELETE /api/me` échoue donc pour ce joueur. Vérifié sur PostgreSQL 18. La correction naturelle est d'anonymiser le joueur au lieu de supprimer la ligne : l'historique des autres joueurs est conservé.
