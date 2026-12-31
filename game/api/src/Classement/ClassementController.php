<?php

declare(strict_types=1);

namespace Game\Classement;

use Framework\Auth\AuthMiddleware;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Validation\Validator;

/**
 * Parties passées, conformes à docs/openapi.yaml :
 *
 *   GET /api/me/history?page=1    mes parties terminées    200 (SKO-44)
 *   GET /api/leaderboard?page=1   classement général       200 (SKO-45)
 *
 * Lecture seule : aucune transaction ni verrou nécessaire.
 */
final class ClassementController
{
    /** Lignes par page. Fixé par le serveur : un client ne peut pas demander toute la base d'un coup. */
    public const PAR_PAGE = 20;

    public function __construct(
        private readonly ClassementRepository $classement,
        private readonly Validator $validator,
    ) {
    }

    public function history(Request $request): Response
    {
        $page = $this->page($request);
        // Le joueur vient du jeton, jamais de l'URL : impossible de lire l'historique d'un autre.
        $joueurId = (int) $request->attribute(AuthMiddleware::USER_ID);

        $parties = $this->classement->parties($joueurId, self::PAR_PAGE, self::decalage($page));
        $classements = $this->classement->classements(array_map('intval', array_column($parties, 'room_id')));

        return Response::json([
            'items' => array_map(
                static fn (array $p) => self::entree($p, $classements[(int) $p['room_id']], $joueurId),
                $parties,
            ),
            'page' => $page,
            'total' => $this->classement->compterParties($joueurId),
        ]);
    }

    public function leaderboard(Request $request): Response
    {
        $page = $this->page($request);

        return Response::json([
            'items' => array_map(static fn (array $l) => [
                'rang' => (int) $l['rang'],
                'joueur' => ['id' => (int) $l['joueur_id'], 'pseudo' => $l['pseudo']],
                'victoires' => (int) $l['victoires'],
                'parties' => (int) $l['parties'],
                'points' => (int) $l['points'],
            ], $this->classement->general(self::PAR_PAGE, self::decalage($page))),
            'page' => $page,
            'total' => $this->classement->compterClasses(),
        ]);
    }

    /**
     * Schéma HistoryEntry de l'OpenAPI. Le vainqueur est au rang 1 du classement ;
     * plusieurs rangs 1 = victoire partagée.
     */
    private static function entree(array $partie, array $lignes, int $joueurId): array
    {
        // Ma ligne dans le classement. Elle existe toujours : la partie vient de MON historique.
        $moi = array_values(array_filter($lignes, static fn (array $l) => (int) $l['joueur_id'] === $joueurId))[0];

        return [
            'roomId' => (int) $partie['room_id'],
            'nom' => $partie['nom'],
            'termineeAt' => $partie['terminee_le'],
            'mode' => $partie['mode'],
            'rang' => (int) $moi['rang'],
            'score' => (int) $moi['total'],
            'joueurs' => count($lignes),
            'classement' => array_map(static fn (array $l) => [
                'rang' => (int) $l['rang'],
                'joueur' => ['id' => (int) $l['joueur_id'], 'pseudo' => $l['pseudo']],
                'score' => (int) $l['total'],
            ], $lignes),
        ];
    }

    /** Numéro de page demandé (1 par défaut), 422 s'il n'est pas un entier entre 1 et 100 000. */
    private function page(Request $request): int
    {
        $q = $request->query;
        // Un paramètre d'URL arrive en texte : on le convertit avant de valider (« abc » reste du texte → 422).
        if (isset($q['page']) && ctype_digit($q['page'])) {
            $q['page'] = (int) $q['page'];
        }
        // Le maximum évite qu'un nombre énorme fasse déborder le calcul de l'OFFSET.
        $data = $this->validator->validate($q, ['page' => 'integer|between:1,100000']);

        // « ?page= » (vide) compte comme absent pour le validateur : page 1 aussi.
        return is_int($data['page'] ?? null) ? $data['page'] : 1;
    }

    private static function decalage(int $page): int
    {
        return ($page - 1) * self::PAR_PAGE;
    }
}
