# Blanc Mangé Chocolat

Projet semestriel PS1 3A (Decode) : jeu de cartes d'humour multijoueur, construit sur trois frameworks maison (PHP API, JavaScript, SASS).

## Lancer le projet

Prérequis : Docker et Docker Compose.

```bash
cp .env.example .env        # puis changer au moins DB_PASSWORD
docker compose up --build
```

| Service | Adresse | Rôle |
|---|---|---|
| front | http://localhost:8080 | fichiers statiques du jeu (nginx) |
| api | http://localhost:8000 | API PHP 8.4 (serveur intégré de PHP) |
| db | 127.0.0.1:5432 | PostgreSQL 18 |

Vérification rapide : `curl http://localhost:8000/api/health` doit renvoyer `{"status":"ok", ...}`.

Au démarrage, le service `migrate` applique les migrations SQL (`game/api/database/migrations/`) avant de lancer l'API.
Le jeu de cartes de secours est chargé à chaque lancement (il faut des cartes pour jouer).
Données de démonstration (60 joueurs, 1 000 parties terminées, environ 30 s) : `docker compose run --rm migrate seed`.
Modèle de données : `docs/modele-donnees.md`.

Outils internes no code (n8n, modération, fausse boîte mail) : `docker compose --profile n8n up --build`, après avoir rempli les secrets de `.env`. Voir `docs/no-code.md`.

Tests :

```bash
docker compose exec api php frameworks/php/tests/run.php   # framework PHP
docker compose exec api php game/api/tests/run.php         # API du jeu, sur une base séparée <DB_NAME>_test
```

Stratégie, campagnes et cahiers de tests : `docs/tests/strategie-tests.md`.

Les tests de l'API du jeu créent et vident leur propre base (`bmc_test` par défaut) : la base de développement n'est jamais touchée.

Front (Node.js 20 ou plus, sans rien installer) :

```bash
(cd frameworks/js && node --test "tests/*.test.js")   # framework JS
(cd game/front && node --test "tests/*.test.js")      # front du jeu
```

Styles : le service `styles` compile `game/front/styles/jeu.scss` à chaque enregistrement. En cas d'erreur SASS : `docker compose logs styles`.

Pour jouer à plusieurs sur le même ordinateur : un onglet neuf par joueur (chaque onglet a sa propre session ; ne pas dupliquer un onglet, le navigateur copierait aussi sa session).

Arrêter : `docker compose down`. Effacer aussi la base : `docker compose down -v` (supprime le volume, donc toutes les données).

## Arborescence

```
frameworks/php   framework API (aucune notion du jeu)
frameworks/js    framework front (aucune notion du jeu)
frameworks/sass  framework de styles (aucune notion du jeu)
game/api         application PHP du jeu
game/front       application JS du jeu
no-code/n8n      workflows n8n et leur import (outils internes)
demo-app/        mini-application qui prouve la généricité des frameworks
docs/adr         décisions d'architecture
docs/ai-journal  journal des sessions IA
docker/          images et configuration de l'environnement de développement
```

## Règles de contribution

Voir `CLAUDE.md` (stack imposée, workflow Git, décisions de l'équipe). En bref : une branche par tâche, Conventional Commits, PR relue par un autre membre, aucun secret dans le dépôt.
