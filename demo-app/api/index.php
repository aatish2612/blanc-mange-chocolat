<?php

declare(strict_types=1);

// Point d'entrée unique de l'API : on assemble les briques du framework, puis on répond.

use Demo\TacheController;
use Framework\Container\Container;
use Framework\Database\Database;
use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Framework\Kernel;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Routing\Router;

require __DIR__ . '/../../frameworks/php/autoload.php';
require __DIR__ . '/TacheController.php';

(new ErrorHandler())->register(); // même une erreur fatale de PHP donne une réponse JSON

// Le conteneur construit TacheController tout seul : il lit son constructeur et voit
// qu'il faut une Database et un Validator. Seule Database a besoin d'une recette.
$container = new Container();
$container->set(Database::class, fn () => Database::fromEnvironment());

$router = new Router($container);
$router->group('/api/taches', function (Router $r): void {
    $r->get('', [TacheController::class, 'lister']);
    $r->post('', [TacheController::class, 'creer']);
    $r->patch('/{id:int}', [TacheController::class, 'cocher']);
    $r->delete('/{id:int}', [TacheController::class, 'supprimer']);
});

$kernel = new Kernel($router, middleware: [JsonBodyMiddleware::class], container: $container);
$kernel->handle(Request::fromGlobals())->send();
