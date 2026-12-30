<?php

declare(strict_types=1);

namespace Game\Chat;

use Framework\Database\Database;
use Framework\Http\HttpException;
use Game\Room\LobbyService;
use Game\Room\RoomRepository;

/**
 * Règles du chat de partie : réservé aux joueurs présents dans la room, messages de
 * 1 à 280 caractères, effacés après 30 jours. La limite de débit est posée sur la route (App.php).
 */
final class ChatService
{
    public const MAX_LENGTH = 280;

    public function __construct(
        private readonly Database $db,
        private readonly MessageRepository $messages,
        private readonly RoomRepository $rooms,
        private readonly LobbyService $lobby,
    ) {
    }

    /** Enregistre un message et le renvoie tel qu'il est stocké. */
    public function send(int $joueurId, int $roomId, mixed $texte): array
    {
        $propre = self::clean($texte);

        // PHP n'a pas de tâche de fond : comme pour les minuteurs, le ménage se fait au passage.
        // En attendant qu'il passe, la lecture ignore déjà les messages de plus de 30 jours.
        $this->messages->purge();

        $id = $this->db->transaction(function () use ($joueurId, $roomId, $propre): int {
            // Verrou sur la room : les envois passent un par un, donc les numéros deviennent
            // visibles dans l'ordre. Sans lui, le n° 8 pourrait apparaître avant le n° 7 : un
            // navigateur qui demande ensuite « après le 8 » ne verrait jamais le 7.
            $this->rooms->lock($roomId);
            $this->lobby->view($joueurId, $roomId); // 404 room inconnue, 403 non-membre

            return $this->messages->add($roomId, $joueurId, $propre);
        });

        return $this->messages->ofRoom($roomId, $id - 1)[0];
    }

    /** @return list<array> messages visibles par ce joueur (voir MessageRepository::ofRoom) */
    public function read(int $joueurId, int $roomId, ?int $after): array
    {
        $this->lobby->view($joueurId, $roomId);

        return $this->messages->ofRoom($roomId, $after);
    }

    /** Nettoie les espaces, puis refuse un message vide ou trop long (422 INVALID_MESSAGE). */
    private static function clean(mixed $texte): string
    {
        if (!is_string($texte)) {
            throw self::invalid('Le message doit être un texte');
        }

        // Retours à la ligne, tabulations, caractères de contrôle et suites d'espaces → un seul
        // espace : personne ne peut pousser les messages des autres hors de l'écran.
        // \p{Z} = tous les espaces Unicode (trim() seul ignore l'espace insécable), \p{Cc} = contrôle.
        $propre = trim((string) preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $texte));

        // Un message fait seulement de caractères invisibles (« espace de largeur nulle ») paraît
        // vide à l'écran : il faut au moins un caractère visible (\p{C} = invisibles).
        if (preg_match('/[^\p{Z}\p{C}]/u', $propre) !== 1) {
            throw self::invalid('Le message est vide');
        }
        // mb_strlen compte les caractères ; strlen compterait les octets (« é » en vaut 2).
        if (mb_strlen($propre) > self::MAX_LENGTH) {
            throw self::invalid('Le message dépasse ' . self::MAX_LENGTH . ' caractères');
        }

        return $propre;
    }

    /** Le texte refusé n'est pas repris dans l'erreur : elle est journalisée, et il peut être personnel. */
    private static function invalid(string $message): HttpException
    {
        return new HttpException(422, 'INVALID_MESSAGE', $message);
    }
}
