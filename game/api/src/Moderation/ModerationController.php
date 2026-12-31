<?php

declare(strict_types=1);

namespace Game\Moderation;

use Framework\Auth\AuthMiddleware;
use Framework\Database\Database;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;
use Game\Webhook\Evenements;
use PDOException;

/**
 * Signalement et modération des cartes (SKO-37, docs/openapi.yaml « Modération »).
 *
 * - report()   : un joueur signale une carte de sa partie → webhook « carte.signalee ».
 * - reports()  : l'outil no code liste les cartes signalées (route admin).
 * - moderate() : l'outil no code masque ou garde une carte (route admin).
 *
 * Les routes admin sont protégées par SignedRequestMiddleware (clé + signature, voir App.php) :
 * ce contrôleur ne vérifie donc plus rien sur l'appelant.
 */
final class ModerationController
{
    private const MOTIFS = 'haineux,sexuel,violent,personne_reelle,autre';
    private const STATUTS = 'ouvert,traite,rejete';

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly Evenements $evenements,
        private readonly CarteRepository $cartes,
    ) {
    }

    /** POST /api/cards/{cardId}/reports : signaler une carte. */
    public function report(Request $request): Response
    {
        $joueurId = (int) $request->attribute(AuthMiddleware::USER_ID);
        $carteId = (int) $request->param('cardId');
        $data = $this->validator->validate(self::body($request), ['motif' => 'required|string|in:' . self::MOTIFS]);

        // Tout dans une transaction : le signalement et l'événement sont écrits ensemble, ou pas du tout.
        $this->db->transaction(function (Database $db) use ($joueurId, $carteId, $data): void {
            $carte = $this->cartes->find($carteId)
                ?? throw new HttpException(404, 'NOT_FOUND', 'Carte introuvable');

            // On ne peut signaler qu'une carte d'une partie à laquelle on a participé :
            // sinon n'importe qui pourrait faire masquer les cartes des autres parties.
            $membre = $db->fetchOne(
                'SELECT 1 FROM participation WHERE room_id = :room AND joueur_id = :joueur',
                ['room' => $carte->roomId, 'joueur' => $joueurId],
            );
            if ($membre === null) {
                throw new HttpException(403, 'NOT_MEMBER', 'Cette carte appartient à une partie dont vous n\'êtes pas membre');
            }

            try {
                $signalement = $db->fetchOne(
                    'INSERT INTO signalement (auteur_id, carte_id, motif) VALUES (:auteur, :carte, :motif) RETURNING id',
                    ['auteur' => $joueurId, 'carte' => $carteId, 'motif' => $data['motif']],
                );
            } catch (PDOException $e) {
                // 23505 = violation d'unicité : ce joueur a déjà signalé cette carte.
                if ($e->getCode() === '23505') {
                    throw new HttpException(409, 'ALREADY_REPORTED', 'Vous avez déjà signalé cette carte');
                }
                throw $e;
            }

            $this->evenements->carteSignalee((int) $signalement['id']);
        });

        return Response::json(['carte_id' => $carteId, 'motif' => $data['motif']], 201);
    }

    /** GET /api/admin/reports?statut=ouvert : cartes signalées, avec le nombre de signalements. */
    public function reports(Request $request): Response
    {
        $filtre = $this->validator->validate(
            ['statut' => $request->query['statut'] ?? 'ouvert'],
            ['statut' => 'required|string|in:' . self::STATUTS],
        );

        // Ici, et seulement ici, on renvoie le texte de la carte : c'est l'outil du modérateur.
        $lignes = $this->db->fetchAll(
            'SELECT c.id, c.texte, count(*) AS nb
             FROM signalement s JOIN carte c ON c.id = s.carte_id
             WHERE s.statut = :statut
             GROUP BY c.id, c.texte
             ORDER BY nb DESC, c.id',
            ['statut' => $filtre['statut']],
        );

        return Response::json(['items' => array_map(static fn (array $l) => [
            'carte' => ['id' => (int) $l['id'], 'texte' => $l['texte']],
            'signalements' => (int) $l['nb'],
            'statut' => $filtre['statut'],
        ], $lignes)]);
    }

    /**
     * PUT /api/admin/cards/{cardId}/moderation : {"decision": "masquer" | "rejeter"}.
     * - masquer : la carte n'est plus utilisée (active = false), ses signalements passent à « traite » ;
     * - rejeter : la carte reste, ses signalements passent à « rejete ».
     * Idempotent : refaire la même décision ne change rien (signalements_traites vaut alors 0).
     */
    public function moderate(Request $request): Response
    {
        $carteId = (int) $request->param('cardId');
        $data = $this->validator->validate(self::body($request), ['decision' => 'required|string|in:masquer,rejeter']);

        $traites = $this->db->transaction(function (Database $db) use ($carteId, $data): int {
            if ($db->fetchOne('SELECT 1 FROM carte WHERE id = :id FOR UPDATE', ['id' => $carteId]) === null) {
                throw new HttpException(404, 'NOT_FOUND', 'Carte introuvable');
            }
            if ($data['decision'] === 'masquer') {
                // 1. On note la carte (couleur + texte) comme retirée : les prochaines parties
                //    la recevront déjà masquée (voir PartieRepository::preparerCartes).
                $db->execute(
                    'INSERT INTO carte_retiree (couleur, texte)
                     SELECT couleur, texte FROM carte WHERE id = :id
                     ON CONFLICT DO NOTHING',
                    ['id' => $carteId],
                );
                // 2. On masque toutes les copies déjà distribuées, pas seulement celle signalée :
                //    une partie en cours dans une autre room ne doit plus la tirer non plus.
                $db->execute(
                    'UPDATE carte c SET active = false
                     FROM carte signalee
                     WHERE signalee.id = :id AND c.couleur = signalee.couleur AND lower(c.texte) = lower(signalee.texte)',
                    ['id' => $carteId],
                );
            }

            return $db->execute(
                "UPDATE signalement SET statut = :statut, traite_a = now() WHERE carte_id = :id AND statut = 'ouvert'",
                ['statut' => $data['decision'] === 'masquer' ? 'traite' : 'rejete', 'id' => $carteId],
            );
        });

        return Response::json(['carte_id' => $carteId, 'decision' => $data['decision'], 'signalements_traites' => $traites]);
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        return (array) $request->attribute(JsonBodyMiddleware::ATTRIBUTE, []);
    }
}
