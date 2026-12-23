<?php

declare(strict_types=1);

namespace Framework\Webhook;

/**
 * Transport HTTP avec les « flux » natifs de PHP (file_get_contents + contexte HTTP).
 * Aucune extension ni bibliothèque à installer, contrairement à cURL.
 */
final class StreamWebhookTransport implements WebhookTransport
{
    public function post(string $url, array $headers, string $body, int $timeoutSeconds): int
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $lines),
            'content' => $body,
            'timeout' => $timeoutSeconds,
            // Sans cette option, PHP considère un 4xx ou un 5xx comme une erreur et ne
            // donne pas le code : on veut le code pour décider s'il faut réessayer.
            'ignore_errors' => true,
            // Pas de redirection : un webhook signé ne doit pas partir ailleurs.
            'follow_location' => 0,
        ]]);

        // @ : en cas d'échec réseau, PHP émet un avertissement ; on le remplace par « 0 ».
        $result = @file_get_contents($url, false, $context);
        if ($result === false) {
            return 0;
        }

        // Première ligne des en-têtes de réponse : « HTTP/1.1 200 OK ».
        // PHP ≥ 8.4 fournit une fonction ; avant, une variable « magique » locale.
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($responseHeaders[0] ?? ''), $m) !== 1) {
            return 0;
        }

        return (int) $m[1];
    }
}
