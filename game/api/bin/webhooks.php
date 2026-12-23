<?php

declare(strict_types=1);

/**
 * Programme d'envoi des webhooks vers n8n (SKO-37).
 *
 *   docker compose exec api php game/api/bin/webhooks.php           # un seul passage
 *   docker compose exec api php game/api/bin/webhooks.php --boucle  # tourne en continu
 *
 * À chaque passage, il prend les événements en attente dans la table webhook_envoi,
 * les signe, les envoie, puis note le résultat (livré, à réessayer, échec).
 * Le service Docker « webhooks » le lance en continu (docker-compose.yml).
 */

use Framework\Webhook\WebhookDispatcher;
use Game\App;

require __DIR__ . '/../autoload.php';

$dispatcher = App::container(debug: false)->get(WebhookDispatcher::class);
$boucle = in_array('--boucle', $argv, true);

if (!$dispatcher->isConfigured()) {
    echo 'WEBHOOK_URL ou WEBHOOK_SECRET vide dans .env : aucun webhook ne sera envoyé.' . PHP_EOL;
    if (!$boucle) {
        exit(0);
    }
}

do {
    $stats = $dispatcher->run();
    if (array_sum($stats) > 0) {
        echo date('c') . " livrés {$stats['livre']}, à réessayer {$stats['reessai']}, en échec {$stats['echec']}" . PHP_EOL;
    }
    // Une pause de 2 s entre deux passages : assez court pour la démo, presque rien pour la machine.
    if ($boucle) {
        sleep(2);
    }
} while ($boucle);
