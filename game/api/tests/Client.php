<?php

declare(strict_types=1);

use Framework\Database\Database;
use Framework\Http\Request;
use Framework\Middleware\RateLimitStore;
use Game\App;

/** Limitation du débit en mémoire : chaque test repart de zéro, sans fichier sur le disque. */
final class MemoryRateLimitStore implements RateLimitStore
{
    /** @var array<string, array{count: int, reset_at: int}> */
    private array $hits = [];

    public function hit(string $key, int $windowSeconds, int $now): array
    {
        $hit = $this->hits[$key] ?? null;
        if ($hit === null || $hit['reset_at'] <= $now) {
            $hit = ['count' => 0, 'reset_at' => $now + $windowSeconds];
        }
        $hit['count']++;

        return $this->hits[$key] = $hit;
    }
}

/**
 * Petit client HTTP de test : envoie une requête à l'application complète
 * (middlewares, routeur, contrôleurs, vraie base) sans passer par le réseau.
 */
final class Client
{
    private readonly \Framework\Kernel $kernel;

    public function __construct(public readonly Database $db)
    {
        // run.php vide joueur et room avant chaque test, mais pas la boîte d'envoi des webhooks
        // (aucune clé étrangère ne la relie à ces tables) : on la vide ici (SKO-37).
        $db->execute('TRUNCATE webhook_envoi RESTART IDENTITY');
        $container = App::container(debug: true);
        $container->instance(Database::class, $db);
        $container->instance(RateLimitStore::class, new MemoryRateLimitStore());
        $this->kernel = App::kernel($container);
    }

    /**
     * @param array<string, mixed>|null $json corps envoyé en application/json
     * @return array{status: int, body: mixed, headers: array<string, string>}
     */
    /**
     * @param array<string, string> $headers en-têtes en plus (noms en minuscules), ex. pour les routes admin signées
     * @param string|null           $body    corps brut, à la place de $json (pour signer les octets exacts)
     */
    public function send(string $method, string $uri, ?array $json = null, ?string $token = null, string $ip = '203.0.113.10', array $headers = [], ?string $body = null): array
    {
        if ($json !== null || $body !== null) {
            $headers['content-type'] = 'application/json';
        }
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }

        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $response = $this->kernel->handle(new Request(
            method: $method,
            path: (string) parse_url($uri, PHP_URL_PATH),
            query: array_map('strval', $query),
            headers: $headers,
            body: $body ?? ($json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR)),
            ip: $ip,
            queryString: (string) parse_url($uri, PHP_URL_QUERY),
        ));

        return [
            'status' => $response->status,
            'body' => $response->body === '' ? null : json_decode($response->body, true),
            'headers' => $response->headers,
        ];
    }

    /** Crée un compte et renvoie [jeton, id]. */
    public function register(string $pseudo, string $password = 'motdepasse-solide'): array
    {
        $r = $this->send('POST', '/api/auth/register', ['pseudo' => $pseudo, 'password' => $password]);
        assertSame(201, $r['status'], "inscription de {$pseudo} : " . json_encode($r['body']));

        return [$r['body']['token'], $r['body']['joueur']['id']];
    }

    /**
     * Crée une room avec des réglages valides (modifiables par $overrides) et renvoie son RoomDetail.
     *
     * @param array<string, mixed> $overrides
     */
    public function createRoom(string $token, array $overrides = []): array
    {
        $r = $this->send('POST', '/api/rooms', [
            'nom' => 'Soirée test',
            'visibilite' => 'publique',
            'mode' => 'juge',
            'contenu' => 'classique',
            'finType' => 'manches',
            'finValeur' => 5,
            'maxJoueurs' => 6,
            ...$overrides,
        ], $token);
        assertSame(201, $r['status'], 'création de room : ' . json_encode($r['body']));

        return $r['body'];
    }
}
