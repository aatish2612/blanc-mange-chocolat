# Journal IA — Historique et classement général, côté serveur (30 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : coder `GET /api/me/history` (SKO-44) et `GET /api/leaderboard` (SKO-45), déjà écrits dans le contrat OpenAPI.

## Prompt (résumé)

Avancer sans attendre sur la partie serveur des deux tickets. Le front n'est pas touché.

## Résultat

- Migration 0014 (vue `participation_jouee`), `Classement/ClassementRepository` (SQL), `Classement/ClassementController` (2 routes), 12 tests (`ClassementTest.php`).
- Contrat complété : chaque partie de l'historique contient son classement complet (le ticket demande les joueurs et le vainqueur), réponse 422 si la page est invalide.

## Corrections apportées pendant la session

- Un joueur qui quittait la salle d'attente avant le lancement gardait une ligne `participation` : la partie jouée sans lui comptait dans ses statistiques. La vue `participation_jouee` corrige aussi `GET /api/me`.
- HIS-06 a trouvé une erreur 500 avec `?page=` (vide) : traité comme la page 1.

## Analyse critique

- **À savoir expliquer** : pourquoi une vue ; pourquoi `>` et pas `>=` sur l'heure de départ ; le problème N+1 ; pourquoi l'ORDER BY finit par un identifiant ; `RANK()` et les ex æquo.
- **Choix faits sans décision d'équipe** : 20 lignes par page, invités classés, comptes supprimés retirés du classement général, parties abandonnées ignorées.
- **Limites** : le classement est recalculé à chaque lecture (environ 13 ms pour 1 000 parties, mesuré sur les données de démo). L'écran de fin de partie peut encore montrer, avec 0 point, un joueur parti avant le lancement.
