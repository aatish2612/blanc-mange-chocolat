# Journal IA : constructeur de requêtes, Repository et hydratation (30 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : terminer la couche d'accès aux données du framework PHP (SKO-49, sujet B2).

## Prompt (résumé)

Avancer sans attendre sur ce qui manque pour le 10 janvier : constructeur de requêtes générique, testé, utilisé par une partie du jeu.

## Résultat

- Framework : `QueryBuilder`, `Repository`, `Hydrator`, 12 tests (`QueryBuilderTest.php`).
- Jeu : la liste du salon (`RoomRepository::lobby`) utilise le constructeur pour ses filtres facultatifs ; le signalement d'une carte lit un objet `Carte` avec `CarteRepository`.

## Corrections apportées pendant la session

- Relecture avant les tests : un paramètre nommé `p2` dans `whereRaw()` aurait pu être écrasé par un nom automatique. Ces noms sont maintenant refusés.

## Analyse critique

- **À savoir expliquer** : pourquoi un nom de colonne ne peut pas être un paramètre préparé ; pourquoi `= NULL` ne trouve rien ; ce que fait la Reflection dans `Hydrator`.
- **Limites voulues** : pas de jointure ni d'agrégation. Les requêtes complexes restent en SQL.
- `selectRaw()` et `whereRaw()` restent dangereux si on y met une donnée reçue : la règle est écrite dans leur commentaire, le code ne peut pas la vérifier.
- Les autres Repository du jeu ne sont pas convertis : ils marchent et sont testés, les réécrire n'apporterait rien.
