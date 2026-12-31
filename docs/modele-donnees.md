# Modèle de données (SKO-22)

Version Markdown du MCD/MLD d'Axel (v2 du 17 déc. 2026), avec les corrections de la relecture du 18 déc. et la décision sur les types de manches (SKO-18, validée le 18 déc.).
Le schéma exécutable est dans `game/api/database/migrations/` : en cas d'écart, c'est le SQL qui fait foi.
Le détail de chaque champ (type, contraintes, défaut, validation) est dans `docs/dictionnaire-donnees.md`.

SGBD : PostgreSQL 18. 14 tables, plus deux vues (`classement`, `participation_jouee`) et la table technique `schema_migrations`.

## MCD

```mermaid
erDiagram
    JOUEUR ||--o{ SESSION : "se connecte"
    JOUEUR ||--o{ PARTICIPATION : "participe"
    ROOM ||--|{ PARTICIPATION : "réunit"
    ROOM ||--o{ CARTE : "génère"
    ROOM ||--o{ MANCHE : "contient"
    CARTE ||--o| MANCHE : "carte noire de"
    PARTICIPATION ||--o{ MANCHE : "juge"
    PARTICIPATION ||--o{ MAIN_CARTE : "détient"
    CARTE ||--o| MAIN_CARTE : "distribuée"
    MANCHE ||--o{ REPONSE : "reçoit"
    PARTICIPATION ||--o{ REPONSE : "pose"
    REPONSE ||--|{ REPONSE_CARTE : "se compose de"
    MAIN_CARTE ||--o| REPONSE_CARTE : "jouée dans"
    REPONSE ||--o{ VOTE : "reçoit"
    PARTICIPATION ||--o{ VOTE : "vote"
    PARTICIPATION ||--o{ SCORE : "marque"
    MANCHE ||--o{ SCORE : "attribue"
    JOUEUR ||--o{ SIGNALEMENT : "signale"
    CARTE ||--o{ SIGNALEMENT : "visée par"
    REPONSE ||--o{ SIGNALEMENT : "visée par"
    JOUEUR |o--o{ JOURNAL_ACTION : "auteur"
    ROOM |o--o{ JOURNAL_ACTION : "concerne"
```

`CARTE_SECOURS` est indépendante : ses lignes sont copiées dans `CARTE` au lancement d'une partie si l'IA ne répond pas.

## MLD

Clé primaire en **gras**, clés étrangères précédées de `#`.

- joueur (**id**, type_compte, pseudo, avatar, mot_de_passe_hash, cree_a, supprime_a)
- session (**jeton_hash**, #joueur_id, expire_a, cree_a)
- room (**id**, code, nom, visibilite, mode, contenu, fin_type, fin_valeur, statut, max_joueurs, version, cree_a, terminee_a, sous_effectif_depuis, #revanche_de)
- participation (**id**, #room_id, #joueur_id, est_hote, est_prete, rejoint_a, parti_a, echeance_reconnexion_a, vu_a)
- carte (**id**, #room_id, couleur, texte, nb_trous, active)
- carte_secours (**id**, couleur, texte, nb_trous, contenu)
- manche (**id**, #room_id, numero, type, statut, est_departage, #carte_noire_id, #juge_id, echeance_a, version, cree_a)
- main_carte (**id**, #participation_id, #carte_id, recue_a)
- reponse (**id**, #manche_id, #participation_id, recue_a)
- reponse_carte (**#reponse_id, position**, #main_carte_id)
- vote (**#manche_id, #votant_id**, #reponse_id, recu_a)
- score (**id**, #participation_id, #manche_id, motif, points)
- signalement (**id**, #auteur_id, #carte_id, #reponse_id, motif, statut, cree_a, traite_a)
- journal_action (**id**, #joueur_id, #room_id, action, motif, ip_anonymisee, cree_a)

## Ce qui a changé depuis la v2

| Point de la relecture | Dans le schéma |
|---|---|
| 1. Critère de fin | `room.fin_type` (manches ou points), `room.fin_valeur` (1 à 50), `manche.est_departage` |
| 2. Juge en Collectif | `manche.juge_id` obligatoire dans les deux modes |
| 3. Sessions | table `session`, une ligne par appareil, `expire_a` obligatoire ; `jeton_hash` retiré de `joueur` |
| 4. Cartes de secours | table `carte_secours` |
| 5. Mode de contenu | `room.contenu` (classique ou hard) |
| 6. Vote pour soi | interdit (vérifié par le service PHP, voir plus bas) |
| 7. Statuts de manche | pose, vote, resultat, terminee, annulee (comme la v2, sans `enchere`) |
| 8. Un vote par manche | `vote.manche_id` + clé primaire (manche_id, votant_id), sans trigger |
| Relecture croisée avec l'OpenAPI (PR #8, Aatish), migration 0006 | `joueur.email` supprimé (le jeu ne s'en sert pas, minimisation RGPD) ; pseudo de 3 à 20 caractères ; motif de signalement `personne_reelle` ajouté (CDC 4.3) |
| Suppression du compte (SKO-40), migration 0010 | `joueur.supprime_a` : le compte est anonymisé au lieu d'être effacé (pseudo « Joueur supprimé », plus de mot de passe ni de session). Le pseudo n'est unique que parmi les comptes actifs. Avant, le DELETE cassait les parties des autres et échouait si le joueur avait été juge |
| API du lobby (SKO-30), migration 0007 | `participation.vu_a` : heure du dernier appel à `GET /api/rooms/{id}/state`, pour afficher un joueur « connecté » (moins de 60 s, OpenAPI `participants[].connecte`) |
| 9. SKO-18 | retirés : `transaction_argent`, `lot_enchere`, `mise`, `eliminee_manche_id`, `main_carte.origine`, rôle spectateur. `manche.type` : classique, eliminatoire, eclair. `score.motif` gagne `pire_carte` (-1) |

Autres choix faits en écrivant le SQL :

- **`room.vainqueur_id` supprimé.** Le vainqueur se déduit des scores (vue `classement`, rang 1). Le stocker créerait une donnée qui peut contredire les scores. La vue gère aussi la victoire partagée après deux départages annulés : plusieurs participants au rang 1.
- **`room.terminee_a` ajouté** : renseignée si et seulement si la partie est terminée ou abandonnée (CHECK). Utile pour l'historique.
- **`room.revanche_de` ajouté** (SKO-43, migration 0016) : la revanche est une nouvelle room qui pointe vers la partie terminée. Remettre l'ancienne à zéro aurait effacé ses scores de l'historique.
- **`participation.est_prete` ajouté** : la machine à états passe en `prete` quand tous les joueurs sont prêts, il faut donc le stocker par joueur.
- **`session.jeton_hash` est la clé primaire** : il est déjà unique et de taille fixe, un `id` en plus ne servirait à rien.
- **Code de room en clair** : l'hôte doit pouvoir repartager le lien d'invitation (question ouverte dans CLAUDE.md 7.1). Ce n'est pas un mot de passe, et une room privée n'est simplement pas listée dans le salon.

## Contraintes : ce que la base garantit seule

- **CHECK** sur toutes les listes fermées (statuts, types, motifs) et les bornes (3 à 8 joueurs, 1 à 3 trous, barème des points : victoire +1, bonus +1 ou +2, pire carte -1).
- **Cohérences dans une ligne** : un compte a un mot de passe, un invité n'en a pas ; une carte noire a 1 à 3 trous, une blanche aucun ; un signalement vise une carte ou une réponse, jamais les deux ; l'IP du journal est déjà tronquée (/24 ou /48).
- **Unicités** : pseudo sans tenir compte de la casse (c'est l'identifiant de connexion), une réponse par joueur et par manche, une carte de la main jouée une seule fois, un vote par votant et par manche, une carte noire par manche.
- **Index uniques partiels** : un seul hôte par room, une seule manche en cours par room, une seule revanche non abandonnée par partie.
- **« Même room » par clés étrangères composées.** `manche (carte_noire_id, room_id)` référence `carte (id, room_id)`, et `manche (juge_id, room_id)` référence `participation (id, room_id)`. La base refuse donc un juge ou une carte noire d'une autre partie, sans trigger. Même principe pour `vote (reponse_id, manche_id)` vers `reponse (id, manche_id)`.

Piège rencontré : un CHECK qui vaut NULL est considéré comme respecté. `nb_trous BETWEEN 1 AND 3` laissait passer une carte noire sans trou. D'où le `nb_trous IS NOT NULL` explicite.

## Ce que vérifie le service PHP (dans la transaction)

Ces règles dépendent de plusieurs lignes ou de l'heure, un CHECK ne peut pas les exprimer :

- la carte posée est dans la main du joueur (`main_carte.participation_id`) et appartient à la même room ;
- autant de cartes que de trous ;
- en mode Juge, le juge ne pose pas et lui seul vote ; personne ne vote pour sa propre réponse ;
- action dans le bon statut et avant `echeance_a` (sinon 409) ;
- total d'un joueur jamais négatif : pas de ligne `pire_carte` si son total est à 0 ;
- en manche de départage, seuls les ex æquo posent.

Concurrence : chaque action verrouille la **room** (`SELECT … FOR UPDATE`) dans une transaction ; les actions sur une même room passent donc l'une après l'autre. `room.version` n'est pas un verrou optimiste : c'est le compteur de changements lu par l'interrogation courte. Détails et tests : `docs/concurrence.md`.

## 3e forme normale

Chaque attribut dépend de la clé entière et uniquement d'elle. Rien de calculable n'est stocké : totaux, vainqueur, main actuelle (cartes distribuées non jouées), nombre de voix.

Exception documentée : `vote.manche_id` se déduit de `reponse_id`. Cette redondance est contrôlée par la clé étrangère composée, donc elle ne peut pas devenir incohérente. Elle permet de garantir « un vote par manche » par une simple clé primaire, au lieu d'un trigger.

## Lancer et vérifier

```bash
docker compose up -d                          # la base, puis les migrations, puis l'API
docker compose run --rm migrate seed          # cartes de secours + 60 joueurs et 1 000 parties (~30 s)
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -X -q -o /dev/null -v ON_ERROR_STOP=1' \
  < game/api/database/tests/contraintes.sql   # 22 écritures interdites, toutes refusées
```
| Avatar (SKO-41), migration 0013 | `joueur.avatar` : numéro d'une image du front (0 à 5), au hasard par défaut. Aucune image n'est stockée en base |

Une nouvelle migration = un nouveau fichier `NNNN_description.sql`. Ne jamais modifier une migration déjà fusionnée : elle a peut-être déjà été appliquée ailleurs. La commande CLI du framework PHP remplacera le script `docker/db/migrate.sh` en relisant les mêmes fichiers et la même table `schema_migrations`.

## Points encore ouverts 

- **Bonus de rapidité en manche de départage** : la machine à états dit qu'« une manche de départage suffit », mais c'est faux si le bonus s'applique (le gagnant +1 et le plus rapide +1 peuvent rester à égalité). Le seed ne donne pas de bonus en départage. À reporter dans `docs/machine-etats.md`.
- **Ordre des types de manches** : qui choisit le type de chaque manche (hasard, rotation, hôte) n'est pas décidé. Le seed tire au hasard.
- **Chat de partie** (Should) : table `message` (migration 0012), effacée après 30 jours. L'auteur est relié à `participation (room_id, joueur_id)` : la base refuse un message venant de quelqu'un qui n'a jamais rejoint la room.
- **Délai sous 3 joueurs** (60 ou 120 s, SKO-25) : pas stocké, c'est une constante du serveur.