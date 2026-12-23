<?php

declare(strict_types=1);

namespace Framework\Webhook;

/**
 * Envoi HTTP d'un webhook. Une interface plutôt qu'une classe : les tests
 * branchent un faux transport qui n'utilise pas le réseau.
 */
interface WebhookTransport
{
    /**
     * Envoie une requête POST et renvoie le code HTTP de la réponse.
     *
     * @param array<string, string> $headers
     * @return int code HTTP, ou 0 si la réponse n'est jamais arrivée (réseau, délai dépassé)
     */
    public function post(string $url, array $headers, string $body, int $timeoutSeconds): int;
}
