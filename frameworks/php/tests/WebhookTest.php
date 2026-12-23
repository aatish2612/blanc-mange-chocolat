<?php

declare(strict_types=1);

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Webhook\Signature;
use Framework\Webhook\SignedRequestMiddleware;
use Framework\Webhook\WebhookDispatcher;

/** Signature HMAC et middleware des routes signées (SKO-37). Sans base de données. */

const WH_SECRET = 'secret-de-test-ne-pas-utiliser';
const WH_KEY = 'cle-admin-de-test';
const WH_NOW = 1797854400; // 21 décembre 2026, 12:00:00 UTC

/** Requête signée comme le ferait n8n (docs/contrat-webhooks.md, section 6.3). */
$signed = static function (string $method, string $path, string $query = '', string $body = '', array $override = []): Request {
    $message = $method . '.' . $path . ($query !== '' ? "?{$query}" : '') . '.' . $body;
    $headers = [
        'x-admin-key' => WH_KEY,
        'x-test-timestamp' => (string) WH_NOW,
        'x-test-signature' => Signature::sign(WH_SECRET, WH_NOW, $message),
        ...$override,
    ];
    parse_str($query, $q);

    return new Request($method, $path, $q, array_filter($headers, static fn ($v) => $v !== null), $body, queryString: $query);
};

/** Passe la requête dans le middleware ; renvoie 200 si elle arrive au « contrôleur », sinon l'erreur. */
$through = static function (Request $request, ?array &$refused = null): HttpException|int {
    $refused = [];
    $middleware = new SignedRequestMiddleware(
        WH_KEY,
        WH_SECRET,
        headerPrefix: 'X-Test',
        onRefused: function (Request $r, string $code) use (&$refused): void { $refused[] = $code; },
        clock: fn () => WH_NOW,
    );
    try {
        return $middleware->process($request, fn () => Response::json(['ok' => true]))->status;
    } catch (HttpException $e) {
        return $e;
    }
};

return [
    'signature : vecteur du contrat (identique en PHP, Node.js et openssl)' => function () {
        assertSame(
            'v1=4912b3f2f257c345bc78f3171918c222fef698c1277e81730a9baa0ed5bb1daf',
            Signature::sign(WH_SECRET, WH_NOW, 'GET./api/admin/reports?statut=ouvert.'),
        );
    },

    'signature : bonne → null ; corps modifié, mauvais secret → invalide' => function () {
        $sig = Signature::sign(WH_SECRET, WH_NOW, 'message');
        assertSame(null, Signature::check(WH_SECRET, (string) WH_NOW, $sig, 'message', WH_NOW));
        assertSame(Signature::INVALID, Signature::check(WH_SECRET, (string) WH_NOW, $sig, 'messagE', WH_NOW));
        assertSame(Signature::INVALID, Signature::check('autre-secret', (string) WH_NOW, $sig, 'message', WH_NOW));
    },

    'signature : horodatage trop vieux, du futur, absent ou non numérique → refus' => function () {
        $old = WH_NOW - 301;
        assertSame(Signature::STALE, Signature::check(WH_SECRET, (string) $old, Signature::sign(WH_SECRET, $old, 'm'), 'm', WH_NOW));
        $future = WH_NOW + 301;
        assertSame(Signature::STALE, Signature::check(WH_SECRET, (string) $future, Signature::sign(WH_SECRET, $future, 'm'), 'm', WH_NOW));
        assertSame(Signature::STALE, Signature::check(WH_SECRET, null, 'v1=x', 'm', WH_NOW));
        assertSame(Signature::STALE, Signature::check(WH_SECRET, '12a', 'v1=x', 'm', WH_NOW));
        // 299 s : encore dans la fenêtre.
        $ok = WH_NOW - 299;
        assertSame(null, Signature::check(WH_SECRET, (string) $ok, Signature::sign(WH_SECRET, $ok, 'm'), 'm', WH_NOW));
    },

    'signature : absente ou mal formée' => function () {
        assertSame(Signature::MISSING, Signature::check(WH_SECRET, (string) WH_NOW, null, 'm', WH_NOW));
        assertSame(Signature::MALFORMED, Signature::check(WH_SECRET, (string) WH_NOW, 'v1=abc', 'm', WH_NOW));
        assertSame(Signature::MALFORMED, Signature::check(WH_SECRET, (string) WH_NOW, 'sha256=' . str_repeat('a', 64), 'm', WH_NOW));
    },

    'middleware : requête correctement signée → passe' => function () use ($signed, $through) {
        assertSame(200, $through($signed('GET', '/api/admin/reports', 'statut=ouvert')));
        assertSame(200, $through($signed('PUT', '/api/admin/x/1', '', '{"decision":"masquer"}')));
    },

    'middleware : clé absente ou fausse → 401 UNAUTHENTICATED, refus journalisé' => function () use ($signed, $through) {
        $e = $through($signed('GET', '/api/admin/reports', override: ['x-admin-key' => 'mauvaise']), $refused);
        assertSame(401, $e->status);
        assertSame('UNAUTHENTICATED', $e->errorCode);
        assertSame(['UNAUTHENTICATED'], $refused);
        assertSame('UNAUTHENTICATED', $through($signed('GET', '/api/admin/reports', override: ['x-admin-key' => null]))->errorCode);
    },

    'middleware : corps, chemin ou requête modifiés après signature → 401 INVALID_SIGNATURE' => function () use ($signed, $through) {
        $original = $signed('PUT', '/api/admin/x/1', '', '{"decision":"masquer"}');
        $autreCorps = new Request('PUT', '/api/admin/x/1', [], $original->headers, '{"decision":"rejeter"}');
        $autreChemin = new Request('PUT', '/api/admin/x/2', [], $original->headers, '{"decision":"masquer"}');
        $autreMethode = new Request('POST', '/api/admin/x/1', [], $original->headers, '{"decision":"masquer"}');
        foreach ([$autreCorps, $autreChemin, $autreMethode] as $request) {
            $e = $through($request);
            assertSame('INVALID_SIGNATURE', $e->errorCode);
            assertSame(['raison' => 'invalide'], $e->details);
        }
        $get = $signed('GET', '/api/admin/reports', 'statut=ouvert');
        $autreRequete = new Request('GET', '/api/admin/reports', ['statut' => 'traite'], $get->headers, queryString: 'statut=traite');
        assertSame('INVALID_SIGNATURE', $through($autreRequete)->errorCode);
    },

    'middleware : vieille requête rejouée → 401 STALE_REQUEST avec l\'heure du serveur' => function () use ($through) {
        $old = WH_NOW - 600;
        $request = new Request('GET', '/api/admin/reports', [], [
            'x-admin-key' => WH_KEY,
            'x-test-timestamp' => (string) $old,
            'x-test-signature' => Signature::sign(WH_SECRET, $old, 'GET./api/admin/reports.'),
        ]);
        $e = $through($request);
        assertSame('STALE_REQUEST', $e->errorCode);
        assertSame(WH_NOW, $e->details['heure_serveur']);
    },

    'middleware : clé ou secret non configurés (.env vide) → tout est refusé' => function () {
        $middleware = new SignedRequestMiddleware('', '', clock: fn () => WH_NOW);
        $e = assertThrows(HttpException::class, fn () => $middleware->process(
            new Request('GET', '/x', [], ['x-admin-key' => '']),
            fn () => Response::json([]),
        ));
        assertSame('UNAUTHENTICATED', $e->errorCode);
    },

    'réessais : seulement sur absence de réponse, 408, 429 et 5xx' => function () {
        foreach ([0, 408, 429, 500, 503] as $status) {
            assertSame(true, WebhookDispatcher::isRetryable($status), "{$status} doit être réessayé");
        }
        foreach ([400, 401, 403, 404, 422] as $status) {
            assertSame(false, WebhookDispatcher::isRetryable($status), "{$status} ne doit pas être réessayé");
        }
    },
];
