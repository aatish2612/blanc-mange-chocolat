# Mini-application de preuve : liste de tâches

Le sujet (B3) demande une seconde application de moins de 300 lignes, construite uniquement avec nos frameworks. Elle prouve qu'ils sont génériques : les fichiers de `frameworks/` utilisés ici sont exactement ceux du jeu, sans aucune modification.

## Lancer

Depuis la racine du dépôt, avec le même `.env` que le jeu (`cp .env.example .env` si besoin) :

```bash
docker compose -f docker-compose.demo.yml up --build
```

Puis ouvrir http://localhost:8081 (autre port : `DEMO_PORT=8082` devant la commande). La base et le port sont séparés de ceux du jeu : les deux peuvent tourner en même temps.

Arrêter : `docker compose -f docker-compose.demo.yml down` (ajouter `-v` pour effacer aussi les tâches).

## Compter les lignes

```bash
cat demo-app/api/* demo-app/front/* | wc -l
```

Le compte comprend tout le code de l'application : PHP, SQL, HTML, SCSS et JS, commentaires inclus. Ce README et la configuration Docker (`docker-compose.demo.yml`, `docker/nginx/demo.conf`) n'y sont pas.

## Ce qui vient des frameworks

| Framework | Utilisé ici |
|---|---|
| PHP | `Kernel`, `Router` (groupe, `{id:int}`, 404, 405), `Container`, `Validator`, `Database`, `JsonBodyMiddleware`, `ErrorHandler` |
| JS | composants, props vérifiées, DOM virtuel, store, routeur, client HTTP, `announce()`, `focusElement()` |
| SASS | thème recoloré par `$palette-overrides`, conteneur, pile, bouton, champ, case à cocher, liste, notification |

## Limites

Pas de comptes : toute personne qui ouvre la page voit et modifie la même liste. C'est voulu pour rester court, et le port n'est ouvert que sur la machine locale.
