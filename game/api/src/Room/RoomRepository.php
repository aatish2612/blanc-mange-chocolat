<?php

declare(strict_types=1);

namespace Game\Room;

use Framework\Database\Database;
use Game\Webhook\Evenements;

/**
 * Accès aux tables room et participation (patron Repository). Uniquement du SQL :
 * les règles (qui peut rejoindre, quand la room est prête…) sont dans LobbyService.
 *
 * « Participation active » = ligne de participation dont parti_a est NULL :
 * le joueur est encore dans la room.
 */
final class RoomRepository
{
    /** Un joueur est « connecté » s'il a interrogé l'état de la room il y a moins de 60 s. */
    public const PRESENCE_SECONDS = 60;

    /** Statuts dans lesquels une room retient ses joueurs (ils ne peuvent pas en rejoindre une autre). */
    private const ACTIVE = "('attente', 'prete', 'en_cours')";

    public function __construct(
        private readonly Database $db,
        private readonly Evenements $evenements,
    ) {
    }

    /**
     * Verrouille la ligne du joueur jusqu'à la fin de la transaction. Deux requêtes du
     * même joueur (double clic, deux onglets) passent alors l'une après l'autre :
     * il ne peut pas se retrouver dans deux rooms à la fois.
     */
    public function lockPlayer(int $joueurId): void
    {
        $this->db->fetchOne('SELECT id FROM joueur WHERE id = :id FOR UPDATE', ['id' => $joueurId]);
    }

    /**
     * Verrouille la room (SELECT … FOR UPDATE) : jusqu'à la fin de la transaction, toute
     * autre requête qui veut la modifier attend. C'est ce qui empêche deux joueurs de
     * prendre la dernière place en même temps.
     */
    public function lock(int $roomId): ?array
    {
        // Image simple : FOR UPDATE pose un cadenas sur la ligne. Une deuxième requête qui
        // veut la même ligne attend que la première ait fini (COMMIT ou ROLLBACK), puis relit
        // la ligne À JOUR. Sans cadenas, les deux liraient « 1 place libre » et entreraient.
        return $this->db->fetchOne('SELECT * FROM room WHERE id = :id FOR UPDATE', ['id' => $roomId]);
    }

    public function lockByCode(string $code): ?array
    {
        return $this->db->fetchOne('SELECT * FROM room WHERE code = :code FOR UPDATE', ['code' => $code]);
    }

    public function find(int $roomId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM room WHERE id = :id', ['id' => $roomId]);
    }

    /** Room active du joueur, s'il en a une. */
    public function activeRoomOf(int $joueurId): ?int
    {
        $row = $this->db->fetchOne(
            'SELECT r.id FROM participation p JOIN room r ON r.id = p.room_id
             WHERE p.joueur_id = :id AND p.parti_a IS NULL AND r.statut IN ' . self::ACTIVE . ' LIMIT 1',
            ['id' => $joueurId],
        );

        return $row === null ? null : (int) $row['id'];
    }

    public function codeExists(string $code): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM room WHERE code = :code', ['code' => $code]) !== null;
    }

    /** @param array{code: string, nom: string, visibilite: string, mode: string, contenu: string, finType: string, finValeur: int, maxJoueurs: int, revancheDe?: int} $r */
    public function create(array $r): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO room (code, nom, visibilite, mode, contenu, fin_type, fin_valeur, max_joueurs, revanche_de)
             VALUES (:code, :nom, :visibilite, :mode, :contenu, :fin_type, :fin_valeur, :max_joueurs, :revanche_de)
             RETURNING id',
            [
                'code' => $r['code'], 'nom' => $r['nom'], 'visibilite' => $r['visibilite'], 'mode' => $r['mode'],
                'contenu' => $r['contenu'], 'fin_type' => $r['finType'], 'fin_valeur' => $r['finValeur'],
                'max_joueurs' => $r['maxJoueurs'], 'revanche_de' => $r['revancheDe'] ?? null,
            ],
        )['id'];
    }

    /** Revanche de cette partie, ou null. Une revanche abandonnée ne compte pas (voir migration 0016). */
    public function rematchOf(int $roomId): ?int
    {
        $row = $this->db->fetchOne(
            "SELECT id FROM room WHERE revanche_de = :id AND statut <> 'abandonnee'",
            ['id' => $roomId],
        );

        return $row === null ? null : (int) $row['id'];
    }

    /**
     * Ajoute le joueur, ou le fait revenir s'il était parti (une seule ligne par joueur
     * et par room, contrainte participation_unique).
     */
    public function join(int $roomId, int $joueurId, bool $host): void
    {
        $this->db->execute(
            'INSERT INTO participation (room_id, joueur_id, est_hote) VALUES (:room, :joueur, :hote)
             ON CONFLICT (room_id, joueur_id) DO UPDATE
             SET parti_a = NULL, rejoint_a = now(), est_prete = false, est_hote = EXCLUDED.est_hote, vu_a = now()',
            ['room' => $roomId, 'joueur' => $joueurId, 'hote' => $host ? 'true' : 'false'],
        );
    }

    /** Participation active du joueur dans cette room, ou null s'il n'en est pas membre. */
    public function membership(int $roomId, int $joueurId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM participation WHERE room_id = :room AND joueur_id = :joueur AND parti_a IS NULL',
            ['room' => $roomId, 'joueur' => $joueurId],
        );
    }

    /**
     * Joueurs présents, dans l'ordre d'arrivée, avec leur score et leur présence.
     *
     * @return list<array{joueur_id: int, pseudo: string, avatar: int, est_hote: bool, est_prete: bool, connecte: bool, score: int}>
     */
    public function participants(int $roomId): array
    {
        return $this->db->fetchAll(
            'SELECT p.joueur_id, j.pseudo, j.avatar, p.est_hote, p.est_prete,
                    p.vu_a > now() - make_interval(secs => :presence) AS connecte,
                    COALESCE((SELECT sum(s.points) FROM score s WHERE s.participation_id = p.id), 0) AS score
             FROM participation p JOIN joueur j ON j.id = p.joueur_id
             WHERE p.room_id = :room AND p.parti_a IS NULL
             ORDER BY p.rejoint_a, p.id',
            ['room' => $roomId, 'presence' => self::PRESENCE_SECONDS],
        );
    }

    public function setReady(int $roomId, int $joueurId, bool $ready): void
    {
        $this->db->execute(
            'UPDATE participation SET est_prete = :pret WHERE room_id = :room AND joueur_id = :joueur AND parti_a IS NULL',
            ['pret' => $ready ? 'true' : 'false', 'room' => $roomId, 'joueur' => $joueurId],
        );
    }

    public function leave(int $roomId, int $joueurId): void
    {
        // On garde la ligne (parti_a renseigné) : ses points restent au classement.
        $this->db->execute(
            'UPDATE participation SET parti_a = now(), est_hote = false, est_prete = false
             WHERE room_id = :room AND joueur_id = :joueur AND parti_a IS NULL',
            ['room' => $roomId, 'joueur' => $joueurId],
        );
    }

    /** Donne le rôle d'hôte au joueur arrivé le plus tôt parmi ceux qui restent. */
    public function promoteOldest(int $roomId): void
    {
        $this->db->execute(
            'UPDATE participation SET est_hote = true WHERE id = (
                SELECT id FROM participation WHERE room_id = :room AND parti_a IS NULL
                ORDER BY rejoint_a, id LIMIT 1)',
            ['room' => $roomId],
        );
    }

    /**
     * Donne le rôle d'hôte à un autre joueur. Deux requêtes, dans cet ordre : l'index unique
     * participation_un_hote refuserait deux hôtes, même un instant.
     */
    public function setHost(int $roomId, int $joueurId): void
    {
        $this->db->execute('UPDATE participation SET est_hote = false WHERE room_id = :room AND est_hote', ['room' => $roomId]);
        $this->db->execute(
            'UPDATE participation SET est_hote = true WHERE room_id = :room AND joueur_id = :joueur AND parti_a IS NULL',
            ['room' => $roomId, 'joueur' => $joueurId],
        );
    }

    /** Change le statut et augmente la version : les navigateurs verront le changement. */
    public function update(int $roomId, string $statut): void
    {
        // version = version + 1 : c'est le « numéro de version » de l'ADR-0001. Le navigateur
        // envoie la dernière version qu'il connaît (?since=…) ; si elle est la même, le serveur
        // répond juste « rien n'a changé » au lieu de renvoyer tout l'état.
        $this->db->execute(
            "UPDATE room SET statut = :statut, version = version + 1,
                    terminee_a = CASE WHEN :final THEN now() ELSE NULL END
             WHERE id = :id",
            ['statut' => $statut, 'final' => in_array($statut, ['terminee', 'abandonnee'], true) ? 'true' : 'false', 'id' => $roomId],
        );

        // Fin de partie (normale ou abandon) : on prévient n8n (webhook « partie.terminee », SKO-37).
        // Toutes les fins passent par cette méthode, d'où l'appel ici et pas dans chaque contrôleur.
        if (in_array($statut, ['terminee', 'abandonnee'], true)) {
            $this->evenements->partieTerminee($roomId);
        }

        // Revanche abandonnée : l'écran de fin de la partie d'origine doit l'apprendre pour
        // reproposer le bouton. Sans nouvelle version, /state y répondrait « rien n'a changé ».
        if ($statut === 'abandonnee') {
            $this->db->execute(
                'UPDATE room SET version = version + 1 WHERE id = (SELECT revanche_de FROM room WHERE id = :id)',
                ['id' => $roomId],
            );
        }
    }

    /** Augmente la version sans changer le statut : un joueur a posé, voté, une étape a changé… */
    public function bump(int $roomId): void
    {
        $this->db->execute('UPDATE room SET version = version + 1 WHERE id = :id', ['id' => $roomId]);
    }

    /** Présence : le joueur vient d'interroger l'état de la room. Ne change pas la version. */
    public function touch(int $roomId, int $joueurId): void
    {
        $this->db->execute(
            'UPDATE participation SET vu_a = now() WHERE room_id = :room AND joueur_id = :joueur AND parti_a IS NULL',
            ['room' => $roomId, 'joueur' => $joueurId],
        );
    }

    /**
     * Rooms publiques en attente de joueurs, les plus récentes d'abord.
     *
     * @param array{mode?: string, contenu?: string, placesLibres?: int} $filters
     */
    public function lobby(array $filters): array
    {
        // Filtres facultatifs : « :mode IS NULL OR … » garde une seule requête préparée,
        // sans assembler de SQL à la main.
        return $this->db->fetchAll(
            "SELECT r.*, (SELECT count(*) FROM participation p WHERE p.room_id = r.id AND p.parti_a IS NULL) AS joueurs
             FROM room r
             WHERE r.visibilite = 'publique' AND r.statut IN ('attente', 'prete')
               AND (CAST(:mode AS TEXT) IS NULL OR r.mode = :mode2)
               AND (CAST(:contenu AS TEXT) IS NULL OR r.contenu = :contenu2)
               AND r.max_joueurs - (SELECT count(*) FROM participation p WHERE p.room_id = r.id AND p.parti_a IS NULL)
                   >= :places
             ORDER BY r.cree_a DESC, r.id DESC
             LIMIT 50",
            [
                'mode' => $filters['mode'] ?? null, 'mode2' => $filters['mode'] ?? null,
                'contenu' => $filters['contenu'] ?? null, 'contenu2' => $filters['contenu'] ?? null,
                'places' => $filters['placesLibres'] ?? 1,
            ],
        );
    }

    /** Nombre de joueurs ayant une session ouverte (indicateur du lobby). */
    public function onlinePlayers(): int
    {
        return (int) $this->db->fetchOne('SELECT count(DISTINCT joueur_id) AS n FROM session WHERE expire_a > now()')['n'];
    }
}
