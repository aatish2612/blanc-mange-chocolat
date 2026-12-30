<?php

declare(strict_types=1);

namespace Game\Chat;

use Framework\Database\Database;

/** Accès à la table message (patron Repository). Uniquement du SQL : les règles sont dans ChatService. */
final class MessageRepository
{
    /** Durée de conservation des messages, fixée par le cahier des charges (RGPD). */
    public const RETENTION_DAYS = 30;

    /** Nombre maximum de messages par réponse : une longue discussion ne doit pas tout renvoyer d'un coup. */
    public const PAGE_SIZE = 100;

    public function __construct(private readonly Database $db)
    {
    }

    /** Enregistre le message et renvoie son numéro. */
    public function add(int $roomId, int $auteurId, string $texte): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO message (room_id, auteur_id, texte) VALUES (:room, :auteur, :texte) RETURNING id',
            ['room' => $roomId, 'auteur' => $auteurId, 'texte' => $texte],
        )['id'];
    }

    /**
     * Messages de la room, du plus ancien au plus récent.
     * Avec $after : les suivants de ce numéro. Sans $after (ouverture du chat) : les derniers.
     *
     * @return list<array{id: int, auteur_id: int, pseudo: string, avatar: int, texte: string, cree_a: string}>
     */
    public function ofRoom(int $roomId, ?int $after = null): array
    {
        // Pour avoir les DERNIERS messages, on lit à l'envers (DESC) puis on remet à l'endroit.
        // $ordre vaut l'un de ces deux mots écrits ici, jamais une donnée du client : pas d'injection.
        $ordre = $after === null ? 'DESC' : 'ASC';
        $rows = $this->db->fetchAll(
            "SELECT m.id, m.auteur_id, j.pseudo, j.avatar, m.texte, m.cree_a
             FROM message m JOIN joueur j ON j.id = m.auteur_id
             WHERE m.room_id = :room AND m.id > :after
               AND m.cree_a > now() - make_interval(days => :jours)
             ORDER BY m.id {$ordre} LIMIT :limite",
            ['room' => $roomId, 'after' => $after ?? 0, 'jours' => self::RETENTION_DAYS, 'limite' => self::PAGE_SIZE],
        );

        return $after === null ? array_reverse($rows) : $rows;
    }

    /** Numéro du dernier message de la room, 0 s'il n'y en a pas. */
    public function lastId(int $roomId): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COALESCE(max(id), 0) AS id FROM message WHERE room_id = :room',
            ['room' => $roomId],
        )['id'];
    }

    /** Efface les messages trop vieux, de toutes les rooms. */
    public function purge(): void
    {
        $this->db->execute(
            'DELETE FROM message WHERE cree_a <= now() - make_interval(days => :jours)',
            ['jours' => self::RETENTION_DAYS],
        );
    }
}
