<?php

declare(strict_types=1);

namespace Framework\Webhook;

use Framework\Database\Database;
use InvalidArgumentException;

/**
 * Vide la boîte d'envoi (WebhookOutbox) : signe et envoie chaque événement en attente.
 *
 * Règles (docs/contrat-webhooks.md, section 4.3) :
 * - réponse 2xx → livré ;
 * - pas de réponse, délai dépassé, 408, 429 ou 5xx → nouvel essai plus tard
 *   (+1 min, +5 min, +30 min, +2 h), 5 tentatives au total ;
 * - autre 4xx (mauvais secret, mauvaise URL…) → échec tout de suite : réessayer
 *   ne changerait rien, c'est la configuration qu'il faut corriger.
 *
 * Chaque tentative garde le même corps (donc le même identifiant d'événement)
 * mais reçoit un NOUVEL horodatage et une NOUVELLE signature : sinon les réessais
 * après 5 minutes seraient refusés par la fenêtre anti-rejeu du destinataire.
 */
final class WebhookDispatcher
{
    /** Attente avant chaque nouvel essai, en secondes (après les tentatives 1, 2, 3 et 4). */
    public const RETRY_DELAYS = [60, 300, 1800, 7200];

    public function __construct(
        private readonly Database $db,
        private readonly WebhookTransport $transport,
        private readonly string $url,
        private readonly string $secret,
        private readonly string $headerPrefix = 'X-Webhook',
        private readonly string $table = 'webhook_envoi',
        private readonly int $timeoutSeconds = 5,
    ) {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Nom de table invalide : {$table}");
        }
    }

    /** Sans URL ni secret, rien n'est envoyé (développement sans outil externe). */
    public function isConfigured(): bool
    {
        return $this->url !== '' && $this->secret !== '';
    }

    /**
     * Envoie au plus $limit événements dont l'heure d'essai est passée.
     *
     * @return array{livre: int, reessai: int, echec: int}
     */
    public function run(int $limit = 20): array
    {
        $stats = ['livre' => 0, 'reessai' => 0, 'echec' => 0];
        if (!$this->isConfigured()) {
            return $stats;
        }

        for ($i = 0; $i < $limit; $i++) {
            // Un événement par transaction. FOR UPDATE SKIP LOCKED : si deux programmes
            // d'envoi tournent en même temps, chacun prend une ligne différente au lieu
            // d'envoyer deux fois la même.
            $result = $this->db->transaction(function (Database $db): ?string {
                $row = $db->fetchOne(
                    "SELECT id, type, corps, tentatives FROM {$this->table}
                     WHERE statut = 'attente' AND prochain_essai_a <= now()
                     ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED",
                );

                return $row === null ? null : $this->deliver($db, $row);
            });

            if ($result === null) {
                break; // plus rien à envoyer pour l'instant
            }
            $stats[$result]++;
        }

        return $stats;
    }

    /**
     * Une tentative d'envoi, puis mise à jour de la ligne.
     *
     * @param array{id: int|string, type: string, corps: string, tentatives: int|string} $row
     * @return 'livre'|'reessai'|'echec'
     */
    private function deliver(Database $db, array $row): string
    {
        $attempt = (int) $row['tentatives'] + 1;
        $timestamp = time();
        $event = json_decode($row['corps'], true, 64, JSON_THROW_ON_ERROR);

        $status = $this->transport->post($this->url, [
            'Content-Type' => 'application/json',
            'User-Agent' => 'Webhooks/1',
            "{$this->headerPrefix}-Event" => $row['type'],
            "{$this->headerPrefix}-Event-Id" => (string) $event['id'],
            "{$this->headerPrefix}-Timestamp" => (string) $timestamp,
            "{$this->headerPrefix}-Attempt" => (string) $attempt,
            // La signature porte sur les octets EXACTS du corps envoyé.
            "{$this->headerPrefix}-Signature" => Signature::sign($this->secret, $timestamp, $row['corps']),
        ], $row['corps'], $this->timeoutSeconds);

        $outcome = match (true) {
            $status >= 200 && $status < 300 => 'livre',
            self::isRetryable($status) && $attempt <= count(self::RETRY_DELAYS) => 'reessai',
            default => 'echec',
        };

        $db->execute(
            "UPDATE {$this->table}
             SET tentatives = :tentatives,
                 statut = :statut,
                 prochain_essai_a = now() + make_interval(secs => CAST(:delai AS integer)),
                 livre_a = CASE WHEN :livre THEN now() ELSE NULL END,
                 derniere_erreur = :erreur
             WHERE id = :id",
            [
                'tentatives' => $attempt,
                'statut' => $outcome === 'reessai' ? 'attente' : $outcome,
                'livre' => $outcome === 'livre' ? 'true' : 'false',
                'delai' => $outcome === 'reessai' ? self::RETRY_DELAYS[$attempt - 1] : 0,
                'erreur' => $outcome === 'livre' ? null : ($status === 0 ? 'pas de réponse' : "HTTP {$status}"),
                'id' => $row['id'],
            ],
        );

        return $outcome;
    }

    /** Erreurs passagères qui méritent un nouvel essai (0 = pas de réponse du tout). */
    public static function isRetryable(int $status): bool
    {
        return $status === 0 || $status === 408 || $status === 429 || $status >= 500;
    }
}
