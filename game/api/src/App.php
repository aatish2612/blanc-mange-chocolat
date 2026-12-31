<?php

declare(strict_types=1);

namespace Game;

use Framework\Auth\AuthMiddleware;
use Framework\Auth\DatabaseTokenStore;
use Framework\Auth\TokenStore;
use Framework\Auth\UserStore;
use Framework\Container\Container;
use Framework\Database\Database;
use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Middleware\CorsMiddleware;
use Framework\Middleware\FileRateLimitStore;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Middleware\RateLimitMiddleware;
use Framework\Middleware\RateLimitStore;
use Framework\Routing\Router;
use Framework\Webhook\SignedRequestMiddleware;
use Framework\Webhook\StreamWebhookTransport;
use Framework\Webhook\WebhookDispatcher;
use Framework\Webhook\WebhookTransport;
use Game\Classement\ClassementController;
use Game\Compte\CompteController;
use Game\Compte\JoueurRepository;
use Game\Chat\ChatController;
use Game\Partie\PartieController;
use Game\Room\RoomController;
use Game\Journal\JournalActions;
use Game\Moderation\ModerationController;
use PDOException;
use RuntimeException;

/**
 * Assemble l'application : services, routes et middlewares.
 *
 * Séparé de public/index.php pour que les tests construisent EXACTEMENT la même
 * application, en remplaçant seulement la base ou le stockage du débit :
 *
 *   $container = App::container(debug: false);
 *   $container->instance(Database::class, $baseDeTest);
 *   $kernel = App::kernel($container);
 *   $response = $kernel->handle(new Request('GET', '/api/me', ...));
 */
final class App
{
    /** Essais de connexion par IP et par minute : freine la recherche d'un mot de passe par force brute. */
    public const LOGIN_LIMIT = 10;

    /** Créations de comptes (et d'invités) par IP et par heure : freine la création de comptes en masse. */
    public const SIGNUP_LIMIT = 20;

    /** Messages de chat par joueur et par tranche de 10 secondes : laisse discuter, bloque l'inondation. */
    public const CHAT_LIMIT = 5;

    /** Essais de code d'invitation par IP et par minute : rend impossible de deviner un code au hasard. */
    public const JOIN_CODE_LIMIT = 10;

    /** Début des noms d'en-têtes des requêtes signées (contrat webhooks, section 4.1). */
    public const WEBHOOK_HEADER_PREFIX = 'X-BMC';

    public static function container(bool $debug): Container
    {
        $container = new Container();
        $container->instance(ErrorHandler::class, new ErrorHandler($debug));
        $container->set(Database::class, fn () => Database::fromEnvironment());
        $container->bind(RateLimitStore::class, FileRateLimitStore::class);

        // 300 requêtes par minute et par IP : l'interrogation courte (1 par seconde) reste largement en dessous.
        $container->set(RateLimitMiddleware::class, fn (Container $c) => new RateLimitMiddleware(
            $c->get(RateLimitStore::class),
            limit: 300,
            windowSeconds: 60,
        ));
        $container->set(CorsMiddleware::class, fn () => new CorsMiddleware(
            array_filter(array_map('trim', explode(',', (string) getenv('CORS_ALLOWED_ORIGINS')))),
        ));

        // Comptes : le framework fournit l'authentification, le jeu fournit la table.
        $container->bind(UserStore::class, JoueurRepository::class);
        $container->set(TokenStore::class, fn (Container $c) => new DatabaseTokenStore(
            $c->get(Database::class),
            table: 'session',
            columns: ['token_hash' => 'jeton_hash', 'user_id' => 'joueur_id', 'expires_at' => 'expire_a'],
        ));

        // Webhooks vers n8n (SKO-37, docs/contrat-webhooks.md). Le préfixe « X-BMC » donne
        // les en-têtes X-BMC-Timestamp, X-BMC-Signature… fixés par le contrat.
        $container->bind(WebhookTransport::class, StreamWebhookTransport::class);
        $container->set(WebhookDispatcher::class, fn (Container $c) => new WebhookDispatcher(
            $c->get(Database::class),
            $c->get(WebhookTransport::class),
            url: (string) getenv('WEBHOOK_URL'),
            secret: (string) getenv('WEBHOOK_SECRET'),
            headerPrefix: self::WEBHOOK_HEADER_PREFIX,
        ));
        // Routes /api/admin/* : clé dédiée + signature, deux secrets distincts de celui des webhooks.
        $container->set(SignedRequestMiddleware::class, fn (Container $c) => new SignedRequestMiddleware(
            key: (string) getenv('ADMIN_API_KEY'),
            secret: (string) getenv('ADMIN_SIGNING_SECRET'),
            headerPrefix: self::WEBHOOK_HEADER_PREFIX,
            // Chaque appel admin refusé est journalisé (jamais la clé ni la signature).
            onRefused: fn (Request $r, string $code) => $c->get(JournalActions::class)
                ->refuse(null, null, 'admin ' . $r->method . ' ' . $r->path, $code, $r->ip),
        ));

        return $container;
    }

    public static function kernel(Container $container): Kernel
    {
        $router = new Router($container);
        // Compteur des requêtes par IP, partagé par toutes les limites ci-dessous
        // (chaque limite a son propre nom : « login », « signup »… donc ses propres compteurs).
        $limits = $container->get(RateLimitStore::class);

        $router->group('/api', function (Router $r) use ($container, $limits): void {
            $r->get('/health', fn () => self::health($container->get(Database::class)));

            // Routes publiques : pas de jeton demandé.
            // [CompteController::class, 'register'] = « appelle la méthode register de CompteController ».
            // ->middleware(...) ajoute un contrôle qui passe AVANT le contrôleur (ici : la limite de débit).
            // Sans limite, un robot pourrait essayer des milliers de mots de passe par minute.
            $signup = new RateLimitMiddleware($limits, limit: self::SIGNUP_LIMIT, windowSeconds: 3600, name: 'signup');
            $r->post('/auth/register', [CompteController::class, 'register'])->middleware($signup);
            $r->post('/auth/guest', [CompteController::class, 'guest'])->middleware($signup);
            $r->post('/auth/login', [CompteController::class, 'login'])
                ->middleware(new RateLimitMiddleware($limits, limit: self::LOGIN_LIMIT, windowSeconds: 60, name: 'login'));

            // Routes de l'outil no code (n8n) : PAS de jeton de joueur, mais une clé dédiée
            // et une signature HMAC vérifiées par SignedRequestMiddleware (SKO-37).
            $r->group('/admin', function (Router $r): void {
                $r->get('/reports', [ModerationController::class, 'reports']);
                $r->put('/cards/{cardId:int}/moderation', [ModerationController::class, 'moderate']);
            }, middleware: [SignedRequestMiddleware::class]);

            // Routes protégées : AuthMiddleware lit l'en-tête « Authorization: Bearer <jeton> »,
            // renvoie 401 si le jeton est absent, inconnu ou expiré, sinon range l'id du joueur
            // dans la requête pour le contrôleur.
            $r->group('', function (Router $r) use ($limits): void {
                $r->post('/auth/logout', [CompteController::class, 'logout']);
                $r->get('/me', [CompteController::class, 'me']);
                $r->patch('/me', [CompteController::class, 'update']);
                $r->delete('/me', [CompteController::class, 'delete']);

                // Historique (SKO-44) et classement général (SKO-45).
                $r->get('/me/history', [ClassementController::class, 'history']);
                $r->get('/leaderboard', [ClassementController::class, 'leaderboard']);

                // Signaler une carte (SKO-37) : déclenche le webhook « carte.signalee ».
                $r->post('/cards/{cardId:int}/reports', [ModerationController::class, 'report']);

                // Lobby et salle d'attente (SKO-30).
                $r->get('/rooms', [RoomController::class, 'index']);
                $r->post('/rooms', [RoomController::class, 'create']);
                $r->post('/rooms/join', [RoomController::class, 'joinByCode'])
                    ->middleware(new RateLimitMiddleware($limits, limit: self::JOIN_CODE_LIMIT, windowSeconds: 60, name: 'join-code'));
                $r->post('/rooms/{roomId:int}/join', [RoomController::class, 'joinPublic']);
                $r->get('/rooms/{roomId:int}', [RoomController::class, 'show']);
                $r->put('/rooms/{roomId:int}/ready', [RoomController::class, 'ready']);
                $r->post('/rooms/{roomId:int}/start', [RoomController::class, 'start']);
                $r->post('/rooms/{roomId:int}/leave', [RoomController::class, 'leave']);
                $r->get('/rooms/{roomId:int}/state', [RoomController::class, 'poll']);
                $r->post('/rooms/{roomId:int}/rematch', [RoomController::class, 'rematch']); // revanche (SKO-43)

                // Partie (SKO-31).
                $r->get('/rooms/{roomId:int}/hand', [PartieController::class, 'hand']);
                $r->post('/rooms/{roomId:int}/rounds/{roundId:int}/answers', [PartieController::class, 'answer']);
                $r->post('/rooms/{roomId:int}/rounds/{roundId:int}/votes', [PartieController::class, 'vote']);

                // Chat de partie. Limite comptée par JOUEUR (keyAttribute) et pas par IP : des amis
                // sur le même Wi-Fi partagent la même IP et se bloqueraient entre eux.
                $r->get('/rooms/{roomId:int}/messages', [ChatController::class, 'index']);
                $r->post('/rooms/{roomId:int}/messages', [ChatController::class, 'create'])
                    ->middleware(new RateLimitMiddleware($limits, limit: self::CHAT_LIMIT, windowSeconds: 10, name: 'chat', keyAttribute: AuthMiddleware::USER_ID));
            }, middleware: [AuthMiddleware::class]);
        });

        // Ordre des middlewares globaux : CORS d'abord, pour que même un 429 ou un 415
        // porte les en-têtes CORS et reste lisible par le front.
        return new Kernel($router, middleware: [
            CorsMiddleware::class,
            RateLimitMiddleware::class,
            JsonBodyMiddleware::class,
        ], container: $container, errors: $container->get(ErrorHandler::class));
    }

    /** Vérifie que l'API répond et qu'elle joint la base. */
    private static function health(Database $db): Response
    {
        try {
            $version = $db->fetchOne('SHOW server_version')['server_version'] ?? null;
        } catch (PDOException|RuntimeException) {
            // Ne jamais renvoyer le message brut : il peut contenir l'hôte ou l'utilisateur.
            return Response::error(503, 'DB_UNAVAILABLE', 'Base de données injoignable');
        }

        return Response::json(['status' => 'ok', 'php' => PHP_VERSION, 'postgres' => $version]);
    }
}
