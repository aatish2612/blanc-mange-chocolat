<?php

declare(strict_types=1);

namespace Framework\Webhook;

use Framework\Database\Database;
use InvalidArgumentException;

/**
 * « Boîte d'envoi » des webhooks (patron « Transactional Outbox »).
 *
 * Problème : si on appelait le service externe directement pendant une requête,
 * une panne ou une lenteur de ce service ferait échouer ou ralentir l'action de
 * l'utilisateur. Solution : l'action écrit seulement une ligne dans une table
 * (dans la même transaction que le reste), et un programme à part
 * (WebhookDispatcher) envoie ces lignes plus tard, avec des réessais.
 *
 * Table attendue (le nom est libre, les colonnes sont fixes) :
 *   id BIGINT identité, cle VARCHAR UNIQUE, type VARCHAR, corps TEXT,
 *   statut ('attente' | 'livre' | 'echec'), tentatives SMALLINT,
 *   prochain_essai_a TIMESTAMPTZ, derniere_erreur VARCHAR, cree_a, livre_a.
 */
final class WebhookOutbox
{
    public function __construct(
        private readonly Database $db,
        private readonly string $table = 'webhook_envoi',
    ) {
        // Le nom de table est inséré dans le SQL (il ne peut pas être un paramètre préparé) :
        // on n'accepte donc qu'un identifiant simple.
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Nom de table invalide : {$table}");
        }
    }

    /**
     * Ajoute un événement à envoyer.
     *
     * @param string               $type type de l'événement (ex. « commande.payee »)
     * @param array<string, mixed> $data contenu propre à ce type (« donnees » dans l'enveloppe)
     * @param string               $key  clé unique de l'événement : un 2e ajout avec la même clé
     *                                   est ignoré (ex. « commande.payee:42 »). Évite les doublons
     *                                   si le code qui publie est appelé deux fois.
     * @return bool true si l'événement a été ajouté, false s'il existait déjà
     */
    public function add(string $type, array $data, string $key, ?\DateTimeImmutable $occurredAt = null): bool
    {
        // Enveloppe commune à tous les événements (docs/contrat-webhooks.md, section 3.1).
        // Le corps est encodé UNE fois ici et ne changera plus : chaque réessai envoie
        // exactement les mêmes octets, avec le même identifiant.
        $body = json_encode([
            'id' => self::uuid(),
            'type' => $type,
            'cree_a' => ($occurredAt ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'version' => 1,
            'donnees' => (object) $data, // (object) : un tableau vide devient {} et non []
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        // ON CONFLICT DO NOTHING : si la clé existe déjà, PostgreSQL n'insère rien et ne
        // lève pas d'erreur. execute() renvoie alors 0 ligne touchée.
        return $this->db->execute(
            "INSERT INTO {$this->table} (cle, type, corps) VALUES (:cle, :type, :corps) ON CONFLICT (cle) DO NOTHING",
            ['cle' => $key, 'type' => $type, 'corps' => $body],
        ) === 1;
    }

    /** UUID version 4 (aléatoire) : 16 octets aléatoires, dont quelques bits imposés par la norme. */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40); // version 4
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80); // variante RFC 4122

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
