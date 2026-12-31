<?php

declare(strict_types=1);

namespace Game\Classement;

use Framework\Database\Database;

/**
 * Lecture des parties terminées : historique d'un joueur (SKO-44) et classement général (SKO-45).
 *
 * Rien n'est stocké en plus : tout est recalculé depuis les scores à chaque lecture. Le classement
 * est donc à jour dès qu'une partie se termine, sans compteur à maintenir.
 *
 * Pagination : LIMIT = combien de lignes, OFFSET = combien en sauter. L'ORDER BY finit toujours
 * par un identifiant unique : sans lui, deux lignes à égalité pourraient changer d'ordre entre
 * deux requêtes, et un joueur apparaître sur deux pages ou sur aucune.
 */
final class ClassementRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Nombre de parties terminées jouées par ce joueur (toutes pages confondues). */
    public function compterParties(int $joueurId): int
    {
        return (int) $this->db->fetchOne(
            'SELECT count(*) AS n FROM participation_jouee WHERE joueur_id = :joueur',
            ['joueur' => $joueurId],
        )['n'];
    }

    /**
     * Une page des parties du joueur, de la plus récente à la plus ancienne.
     *
     * @return list<array{room_id: int, nom: string, mode: string, terminee_le: string}>
     */
    public function parties(int $joueurId, int $limite, int $decalage): array
    {
        return $this->db->fetchAll(
            "SELECT r.id AS room_id, r.nom, r.mode,
                    to_char(r.terminee_a AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS terminee_le
             FROM participation_jouee pj JOIN room r ON r.id = pj.room_id
             WHERE pj.joueur_id = :joueur
             ORDER BY r.terminee_a DESC, r.id DESC
             LIMIT :limite OFFSET :decalage",
            ['joueur' => $joueurId, 'limite' => $limite, 'decalage' => $decalage],
        );
    }

    /**
     * Classements de plusieurs parties en UNE requête. Une requête par partie affichée
     * donnerait 20 allers-retours pour une page de 20 (problème « N+1 »).
     *
     * @param list<int> $roomIds
     * @return array<int, list<array{room_id: int, rang: int, joueur_id: int, pseudo: string, total: int}>> room => lignes
     */
    public function classements(array $roomIds): array
    {
        if ($roomIds === []) {
            return []; // « IN () » est une erreur de syntaxe SQL.
        }

        // Un paramètre nommé par partie (:r0, :r1…) : les valeurs restent hors du texte SQL.
        $params = [];
        foreach ($roomIds as $i => $id) {
            $params["r{$i}"] = $id;
        }
        $liste = ':' . implode(', :', array_keys($params));

        $lignes = $this->db->fetchAll(
            "SELECT c.room_id, c.rang, c.joueur_id, j.pseudo, c.total
             FROM classement c
             JOIN participation_jouee pj ON pj.participation_id = c.participation_id
             JOIN joueur j ON j.id = c.joueur_id
             WHERE c.room_id IN ({$liste})
             ORDER BY c.room_id, c.rang, j.pseudo, j.id",
            $params,
        );

        $parRoom = [];
        foreach ($lignes as $ligne) {
            $parRoom[(int) $ligne['room_id']][] = $ligne;
        }

        return $parRoom;
    }

    /** Nombre de joueurs classés (toutes pages confondues). */
    public function compterClasses(): int
    {
        return (int) $this->db->fetchOne(
            'SELECT count(DISTINCT pj.joueur_id) AS n
             FROM participation_jouee pj JOIN joueur j ON j.id = pj.joueur_id
             WHERE j.supprime_a IS NULL',
        )['n'];
    }

    /**
     * Une page du classement général : victoires, puis points. Même nombre des deux = même rang.
     *
     * Les comptes supprimés n'y sont pas : leurs lignes « Joueur supprimé » n'apprennent rien
     * à personne. Ils restent en revanche dans l'historique des parties des autres.
     *
     * @return list<array{rang: int, joueur_id: int, pseudo: string, victoires: int, parties: int, points: int}>
     */
    public function general(int $limite, int $decalage): array
    {
        // 1. bilan : une ligne par joueur. FILTER ne compte que les parties finies au rang 1
        //    (victoires partagées comprises, comme dans le profil).
        // 2. RANK() donne les rangs, sur tous les joueurs ; LIMIT ne coupe la page qu'ensuite.
        return $this->db->fetchAll(
            'WITH bilan AS (
                 SELECT pj.joueur_id,
                        count(*) FILTER (WHERE c.rang = 1) AS victoires,
                        count(*) AS parties,
                        sum(c.total) AS points
                 FROM participation_jouee pj
                 JOIN classement c ON c.participation_id = pj.participation_id
                 GROUP BY pj.joueur_id
             )
             SELECT RANK() OVER (ORDER BY b.victoires DESC, b.points DESC) AS rang,
                    b.joueur_id, j.pseudo, b.victoires, b.parties, b.points
             FROM bilan b JOIN joueur j ON j.id = b.joueur_id
             WHERE j.supprime_a IS NULL
             ORDER BY rang, lower(j.pseudo), j.id
             LIMIT :limite OFFSET :decalage',
            ['limite' => $limite, 'decalage' => $decalage],
        );
    }
}
