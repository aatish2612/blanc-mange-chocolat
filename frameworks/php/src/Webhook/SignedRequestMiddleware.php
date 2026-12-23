<?php

declare(strict_types=1);

namespace Framework\Webhook;

use Closure;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\Middleware;

/**
 * Protège des routes réservées à un outil interne (ex. une plateforme no code).
 * Deux contrôles cumulés :
 *
 * 1. Une clé dédiée dans un en-tête (X-Admin-Key) : elle n'ouvre que les routes
 *    protégées par ce middleware, et ne correspond à aucun utilisateur.
 * 2. Une signature HMAC de la requête : on ne peut ni la modifier ni la rejouer
 *    plus de $tolerance secondes après son envoi. Message signé :
 *      horodatage.MÉTHODE.chemin?requête.corps
 *    La méthode et le chemin sont signés : une signature valable pour
 *    « PUT /…/318/… » ne peut pas servir pour une autre ressource.
 *
 * Erreurs (format unique du framework, toutes en 401) :
 * UNAUTHENTICATED (clé), STALE_REQUEST (horodatage), INVALID_SIGNATURE (signature).
 */
final class SignedRequestMiddleware implements Middleware
{
    /**
     * @param Closure(Request, string): void|null $onRefused appelé à chaque refus avec le code
     *        d'erreur (pour journaliser l'appel refusé, sans jamais écrire la clé ni la signature)
     * @param Closure(): int|null $clock heure actuelle, remplaçable dans les tests
     */
    public function __construct(
        private readonly string $key,
        private readonly string $secret,
        private readonly string $headerPrefix = 'X-Webhook',
        private readonly string $keyHeader = 'X-Admin-Key',
        private readonly int $tolerance = 300,
        private readonly ?Closure $onRefused = null,
        private readonly ?Closure $clock = null,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $now = $this->clock !== null ? ($this->clock)() : time();

        // 1. La clé, vérifiée d'abord : c'est le contrôle le moins coûteux.
        //    Clé ou secret non configurés (variables .env vides) → tout est refusé.
        $key = $request->header($this->keyHeader);
        if ($this->key === '' || $this->secret === '' || $key === null || !hash_equals($this->key, $key)) {
            $this->refuse($request, new HttpException(401, 'UNAUTHENTICATED', 'Clé d\'administration absente ou invalide'));
        }

        // 2. La signature, calculée sur les octets exacts reçus.
        $path = $request->path . ($request->queryString !== '' ? '?' . $request->queryString : '');
        $message = $request->method . '.' . $path . '.' . $request->body;
        $reason = Signature::check(
            $this->secret,
            $request->header("{$this->headerPrefix}-Timestamp"),
            $request->header("{$this->headerPrefix}-Signature"),
            $message,
            $now,
            $this->tolerance,
        );

        if ($reason === Signature::STALE) {
            // L'heure du serveur aide à repérer une horloge déréglée d'un côté ou de l'autre.
            $this->refuse($request, new HttpException(401, 'STALE_REQUEST', 'Horodatage absent ou hors de la fenêtre autorisée', [
                'heure_serveur' => $now,
                'tolerance' => $this->tolerance,
            ]));
        }
        if ($reason !== null) {
            $this->refuse($request, new HttpException(401, 'INVALID_SIGNATURE', 'Signature de la requête invalide', ['raison' => $reason]));
        }

        return $next($request);
    }

    private function refuse(Request $request, HttpException $error): never
    {
        if ($this->onRefused !== null) {
            ($this->onRefused)($request, $error->errorCode);
        }
        throw $error;
    }
}
