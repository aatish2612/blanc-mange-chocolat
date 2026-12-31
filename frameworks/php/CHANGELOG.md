# Changelog — framework PHP

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), versions [SemVer](https://semver.org/lang/fr/).

## [Non publié]

### Ajouté
- Accès aux données : constructeur de requêtes (`QueryBuilder`, `Database::table()`), `Repository` et hydratation des objets (`Hydrator`).
- Chaîne de middlewares (`Middleware`, `Pipeline`) au niveau du Kernel, des groupes et des routes.
- Middlewares CORS, corps JSON (415 si mauvais Content-Type), limitation du débit (429 + `Retry-After`).
- Conteneur d'injection de dépendances avec autowiring par Reflection ; contrôleurs `[Classe::class, 'méthode']`.
- Validateur à 13 règles, extensible.
- `ErrorHandler` : gestion centralisée des exceptions, conversion des avertissements PHP.
- Authentification : `PasswordHasher`, `TokenService`, `DatabaseTokenStore`, `Authenticator`, `AuthMiddleware`.
- Attributs et IP sur `Request`.
- Test de généricité.

### Modifié
- Exemples des commentaires et des tests rendus neutres (plus aucun terme de l'application).

## Socle initial (branche feat/php-router-database, pas encore taggé)

### Ajouté
- Request/Response, routeur (paramètres typés, groupes, 404, 405), Kernel, accès PDO, 25 tests.
