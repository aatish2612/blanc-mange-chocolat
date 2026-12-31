# Architecture du framework PHP (SKO-27)

Deux schémas demandés par le sujet (A2) : le trajet d'une requête et le diagramme de classes. Le code est dans `frameworks/php/src/`.
Les choix du conteneur et de l'authentification sont expliqués dans les ADR 0003 et 0004.

## 1. Cycle de vie d'une requête

Exemple : `PATCH /api/me` avec un jeton valide.

```mermaid
sequenceDiagram
    autonumber
    actor Client as Navigateur
    participant Index as index.php
    participant Kernel
    participant MW as Middlewares globaux
    participant Router
    participant Auth as AuthMiddleware
    participant Ctrl as Contrôleur

    Client->>Index: requête HTTP
    Note over Index: assemble le conteneur, les routes et le Kernel
    Index->>Index: Request::fromGlobals()
    Index->>Kernel: handle(Request)
    Kernel->>MW: Pipeline : CORS, débit, corps JSON
    MW->>Router: dispatch(Request)
    Note over Router: cherche la route, convertit les paramètres
    Router->>Auth: Pipeline de la route
    Note over Auth: jeton valide : ajoute l'id utilisateur à la requête
    Auth->>Ctrl: méthode(Request)
    Note over Ctrl: valide l'entrée, appelle les services
    Ctrl-->>Auth: Response JSON
    Auth-->>Router: Response
    Router-->>MW: Response
    Note over MW: au retour : en-têtes X-RateLimit et CORS
    MW-->>Kernel: Response
    Kernel-->>Index: Response
    Index-->>Client: send() : statut, en-têtes, JSON
```

La réponse repasse par les mêmes middlewares, dans l'ordre inverse. C'est ce qui permet à CORS, premier à l'aller et dernier au retour, d'ajouter ses en-têtes à toutes les réponses.

### Où une requête peut s'arrêter

Chaque étape peut lancer une `HttpException`. L'`ErrorHandler` la transforme en JSON au format unique (`code`, `message`, `details`).

```mermaid
flowchart TD
    A[Requête] --> B{Pré-vérification CORS ?}
    B -- oui --> B1[204, réponse immédiate]
    B -- non --> C{Débit dépassé ?}
    C -- oui --> C1[429 TOO_MANY_REQUESTS]
    C -- non --> D{Corps JSON correct ?}
    D -- mauvais type --> D1[415 UNSUPPORTED_MEDIA_TYPE]
    D -- illisible --> D2[400 INVALID_JSON]
    D -- oui --> E{Route trouvée ?}
    E -- chemin inconnu --> E1[404 NOT_FOUND]
    E -- mauvaise méthode --> E2[405 METHOD_NOT_ALLOWED]
    E -- oui --> F{Jeton valide ?<br/>routes protégées}
    F -- non --> F1[401 UNAUTHENTICATED]
    F -- oui --> G[Contrôleur]
    G -- entrée invalide --> G1[422 VALIDATION_FAILED]
    G -- bug ou panne --> G2[500 INTERNAL_ERROR<br/>détail dans le journal du serveur]
    G -- succès --> H[200, 201 ou 204]
```

À retenir :

- Le corps JSON est vérifié **avant** le routeur : un corps illisible sur une adresse inconnue donne 400, pas 404.
- Le jeton est vérifié **après** le routeur, car il dépend de la route : une adresse inconnue donne 404 même sans jeton.
- Le Kernel attrape aussi ce qui n'est pas prévu. Le client ne voit jamais le message d'une exception interne, qui pourrait contenir une requête SQL.

## 2. Diagramme de classes

26 types : 22 classes et 4 interfaces (`Middleware`, `RateLimitStore`, `TokenStore`, `UserStore`). Le sujet en demande au moins 15. Seules les méthodes publiques utiles à la lecture sont montrées.

```mermaid
---
config:
  look: classic
  theme: neutral
---
classDiagram
    direction LR

    class Kernel {
        +handle(Request) Response
    }
    class Request {
        +string method
        +string path
        +fromGlobals()$ Request
        +header(name) string
        +json() array
        +withParams(params) Request
        +withAttribute(name, value) Request
    }
    class Response {
        +int status
        +string body
        +json(data, status)$ Response
        +error(status, code, message, details)$ Response
        +withHeader(name, value) Response
        +send() void
    }
    class HttpException {
        +int status
        +string errorCode
        +toResponse() Response
    }
    class ErrorHandler {
        +toResponse(Throwable) Response
        +register() void
    }

    class Router {
        +get(pattern, handler) Route
        +group(prefix, define, middleware) void
        +dispatch(Request) Response
    }
    class Route {
        +string method
        +string pattern
        +middleware(middlewares) Route
        +match(path) array
    }

    class Container {
        +set(id, factory) void
        +bind(abstract, concrete) void
        +get(id) mixed
        +build(class) object
    }
    class ContainerException

    class Middleware {
        <<interface>>
        +process(Request, next) Response
    }
    class Pipeline {
        +handle(Request) Response
    }
    class CorsMiddleware
    class JsonBodyMiddleware
    class RateLimitMiddleware
    class RateLimitStore {
        <<interface>>
        +hit(key, windowSeconds, now) array
    }
    class FileRateLimitStore

    class AuthMiddleware
    class Authenticator {
        +register(identifier, password, extra) int
        +login(identifier, password) array
        +logout(token) void
    }
    class PasswordHasher {
        +hash(password) string
        +verify(password, hash) bool
    }
    class TokenService {
        +issue(userId) array
        +resolve(token) int
        +revoke(token) void
    }
    class TokenStore {
        <<interface>>
        +save(tokenHash, userId, expiresAt) void
        +find(tokenHash, now) int
        +delete(tokenHash) void
    }
    class DatabaseTokenStore
    class UserStore {
        <<interface>>
        +findByIdentifier(identifier) array
        +create(identifier, passwordHash, extra) int
    }
    class IdentifierTakenException

    class Validator {
        +validate(data, schema) array
        +extend(name, rule) void
    }
    class Database {
        +fromEnvironment()$ Database
        +fetchAll(sql, params) array
        +execute(sql, params) int
        +transaction(work) mixed
        +table(table) QueryBuilder
    }
    class QueryBuilder {
        +where(column, operator, value) QueryBuilder
        +orderBy(column, direction) QueryBuilder
        +get() array
        +insert(values) array
        +update(values) int
    }
    class Repository {
        <<abstract>>
        +find(id) object
        +findBy(criteria) array
        #table()* string
        #entity()* string
    }
    class Hydrator {
        +hydrate(class, row)$ object
    }

    Middleware <|.. CorsMiddleware
    Middleware <|.. JsonBodyMiddleware
    Middleware <|.. RateLimitMiddleware
    Middleware <|.. AuthMiddleware
    RateLimitStore <|.. FileRateLimitStore
    TokenStore <|.. DatabaseTokenStore

    Kernel --> Router
    Kernel --> ErrorHandler
    Kernel --> "0..1" Container
    Kernel o-- "*" Middleware
    Kernel ..> Pipeline : crée
    Router *-- "*" Route
    Router --> "0..1" Container
    Router ..> Pipeline : crée
    Router ..> HttpException : 404 ou 405
    Pipeline o-- "*" Middleware
    Pipeline --> "0..1" ErrorHandler
    Middleware ..> Request
    Middleware ..> Response
    ErrorHandler ..> HttpException
    ErrorHandler ..> Response : crée
    HttpException ..> Response : crée
    Container ..> ContainerException : lance

    RateLimitMiddleware --> RateLimitStore
    AuthMiddleware --> TokenService
    Authenticator --> UserStore
    Authenticator --> PasswordHasher
    Authenticator --> TokenService
    TokenService --> TokenStore
    DatabaseTokenStore --> Database
    Database ..> QueryBuilder : crée
    QueryBuilder --> Database
    Repository --> Database
    Repository ..> Hydrator
    UserStore ..> IdentifierTakenException : lance
    Validator ..> HttpException : 422
```

### Lire les flèches

| Flèche | Nom UML | Sens ici |
|---|---|---|
| pointillés, triangle vide | réalisation | la classe **implémente** l'interface |
| trait plein, flèche | association | l'objet **garde** l'autre dans une propriété |
| losange plein | composition | le `Router` crée ses `Route` et les possède |
| losange vide | agrégation | la `Pipeline` utilise des middlewares qu'on lui donne |
| pointillés, flèche | dépendance | simple usage ponctuel : créer, lancer, recevoir en paramètre |

`HttpException` et `IdentifierTakenException` étendent `RuntimeException` ; `ContainerException` étend `LogicException` (erreur de programmation, pas d'exécution). Ces deux classes viennent de PHP et ne sont pas dessinées.

`UserStore` n'a **aucune** implémentation dans le framework, et c'est voulu : c'est l'application qui la fournit, avec sa propre table. Le framework ne dépend donc jamais de l'application.

## 3. Patrons de conception

| Patron | Où | Ce qu'il apporte |
|---|---|---|
| Front Controller | `Kernel` | une seule porte d'entrée : sécurité et erreurs traitées au même endroit |
| Chaîne de responsabilité | `Middleware`, `Pipeline` | ajouter un contrôle sans toucher aux contrôleurs |
| Injection de dépendances | `Container` | les classes demandent leurs dépendances, on peut les remplacer dans les tests |
| Stratégie | `RateLimitStore`, `TokenStore` | changer de stockage sans changer le code qui l'utilise |
| Builder | `QueryBuilder` | une requête à filtres facultatifs se construit étape par étape |
| Repository | `Repository` | le reste du code demande des objets, sans écrire de SQL |
| Façade | `Authenticator` | une interface simple devant trois objets |

SOLID, l'exemple le plus parlant : `TokenService` dépend de l'interface `TokenStore`, pas de `DatabaseTokenStore` (principe D, inversion des dépendances).

## 4. Ce qui manque encore

- Le sujet (B1) demande un « usage justifié d'interfaces, de classes abstraites et de traits ». Le framework a 4 interfaces, mais aucune classe abstraite ni aucun trait pour l'instant.
- Restent aussi à écrire : lecture du `.env`, query builder, Repository et hydratation, commandes CLI. Le diagramme sera à compléter à ce moment-là.
