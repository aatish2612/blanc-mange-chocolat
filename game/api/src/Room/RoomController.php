<?php

declare(strict_types=1);

namespace Game\Room;

use Framework\Auth\AuthMiddleware;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;
use Game\Chat\MessageRepository;
use Game\Journal\JournalActions;
use Game\Partie\MoteurPartie;
use Game\Partie\PartieVue;

/**
 * Routes du lobby et de la salle d'attente (SKO-30), conformes à docs/openapi.yaml :
 *
 *   GET  /api/rooms                  lister les rooms publiques     200
 *   POST /api/rooms                  créer une room                 201 RoomDetail
 *   POST /api/rooms/join             rejoindre avec un code         200 RoomDetail
 *   POST /api/rooms/{id}/join        rejoindre une room publique    200 RoomDetail
 *   GET  /api/rooms/{id}             détail (membres seulement)     200 RoomDetail
 *   PUT  /api/rooms/{id}/ready       prêt / pas prêt                200 RoomDetail
 *   POST /api/rooms/{id}/start       lancer (hôte)                  200 GameState
 *   POST /api/rooms/{id}/leave       quitter                        204
 *   GET  /api/rooms/{id}/state       interrogation courte           200 GameState ou { changed: false }
 *   POST /api/rooms/{id}/rematch     proposer une revanche          201 RoomDetail, ou 200 si renvoi
 *
 * Toute action refusée (403, 409, 422) est enregistrée dans journal_action.
 */
final class RoomController
{
    public function __construct(
        private readonly LobbyService $lobby,
        private readonly RoomRepository $rooms,
        private readonly Validator $validator,
        private readonly JournalActions $journal,
        private readonly MoteurPartie $moteur,
        private readonly PartieVue $vue,
        private readonly MessageRepository $messages,
    ) {
    }

    public function index(Request $request): Response
    {
        $q = $request->query;
        // Les paramètres d'URL arrivent toujours en texte : on convertit les nombres avant de valider.
        if (isset($q['placesLibres']) && ctype_digit($q['placesLibres'])) {
            $q['placesLibres'] = (int) $q['placesLibres'];
        }
        $filters = $this->validator->validate($q, [
            'mode' => 'in:juge,collectif',
            'contenu' => 'in:classique,hard',
            'placesLibres' => 'integer|between:1,7',
        ]);

        return Response::json([
            'items' => array_map(self::summary(...), $this->rooms->lobby($filters)),
            'joueursEnLigne' => $this->rooms->onlinePlayers(),
        ]);
    }

    public function create(Request $request): Response
    {
        $body = self::body($request);
        // La base refuse un nom de moins de 3 caractères une fois les espaces retirés :
        // on retire les espaces AVANT de valider, sinon « "  a  " » passerait ici et casserait là-bas.
        if (is_string($body['nom'] ?? null)) {
            $body['nom'] = trim($body['nom']);
        }

        $data = $this->validator->validate($body, [
            'nom' => 'required|string|between:3,40',
            'visibilite' => 'required|in:publique,privee',
            'mode' => 'required|in:juge,collectif',
            'contenu' => 'required|in:classique,hard',
            'finType' => 'required|in:manches,points',
            'finValeur' => 'required|integer|between:1,50',
            'maxJoueurs' => 'required|integer|between:3,8',
            'avertissementHardAccepte' => 'boolean',
        ]);
        if ($data['contenu'] === 'hard' && ($data['avertissementHardAccepte'] ?? false) !== true) {
            throw new HttpException(422, 'VALIDATION_FAILED', 'Certaines données sont invalides', [
                'fields' => ['avertissementHardAccepte' => ['doit être accepté pour le contenu hard (18+)']],
            ]);
        }
        unset($data['avertissementHardAccepte']);

        $joueurId = self::userId($request);
        $roomId = $this->guarded($request, 'room.create', null, fn () => $this->lobby->create($joueurId, $data));

        return Response::json($this->detail($roomId, $joueurId), 201);
    }

    public function joinByCode(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['code' => 'required|string|between:6,6']);
        $joueurId = self::userId($request);
        // Le code est en majuscules en base ; on accepte qu'il soit tapé en minuscules.
        $code = strtoupper($data['code']);

        $roomId = $this->guarded($request, 'room.join_code', null, fn () => $this->lobby->joinByCode($joueurId, $code));

        return Response::json($this->detail($roomId, $joueurId));
    }

    public function joinPublic(Request $request): Response
    {
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.join', $roomId, fn () => $this->lobby->joinPublic($joueurId, $roomId));

        return Response::json($this->detail($roomId, $joueurId));
    }

    public function show(Request $request): Response
    {
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.show', $roomId, fn () => $this->lobby->view($joueurId, $roomId));

        return Response::json($this->detail($roomId, $joueurId));
    }

    public function ready(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['pret' => 'required|boolean']);
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.ready', $roomId, fn () => $this->lobby->setReady($joueurId, $roomId, $data['pret']));

        return Response::json($this->detail($roomId, $joueurId));
    }

    public function start(Request $request): Response
    {
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.start', $roomId, fn () => $this->lobby->start($joueurId, $roomId));

        return Response::json($this->state($roomId, $joueurId));
    }

    public function leave(Request $request): Response
    {
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.leave', $roomId, fn () => $this->lobby->leave($joueurId, $roomId));

        return new Response(204, '');
    }

    /** Revanche (SKO-43) : renvoie la NOUVELLE room, pas celle de l'URL (qui est terminée). */
    public function rematch(Request $request): Response
    {
        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        [$revancheId, $cree] = $this->guarded($request, 'room.rematch', $roomId, fn () => $this->lobby->rematch($joueurId, $roomId));

        return Response::json($this->detail($revancheId, $joueurId), $cree ? 201 : 200);
    }

    /**
     * Interrogation courte (ADR-0001). Si le navigateur a déjà la version actuelle
     * (?since=<version>), réponse minimale : quelques octets au lieu de l'état complet.
     */
    public function poll(Request $request): Response
    {
        $q = $request->query;
        if (isset($q['since']) && ctype_digit($q['since'])) {
            $q['since'] = (int) $q['since'];
        }
        $since = $this->validator->validate($q, ['since' => 'integer|min:0'])['since'] ?? null;

        $joueurId = self::userId($request);
        $roomId = self::roomId($request);
        $this->guarded($request, 'room.state', $roomId, fn () => $this->lobby->view($joueurId, $roomId, touch: true));
        // Salle d'attente : un joueur a pu devenir absent depuis le dernier appel (voir LobbyService).
        $this->lobby->refreshPresence($roomId);

        // Minuteurs : si une échéance est dépassée, c'est cette interrogation qui fait avancer
        // la partie (voir MoteurPartie). Puis on relit la room, dont la version a pu changer.
        $this->moteur->avancer($roomId);
        $room = $this->rooms->find($roomId);

        // Le navigateur a déjà la dernière version : réponse de quelques octets (sobriété).
        if ($since !== null && $since === (int) $room['version']) {
            return Response::json([
                'changed' => false,
                'version' => (int) $room['version'],
                'serverTime' => self::now(),
                // Un message de chat ne change pas la version : sinon chaque « lol » ferait
                // renvoyer tout l'état de la partie à tous les joueurs. Ce numéro suffit au
                // navigateur pour savoir s'il doit appeler GET /messages.
                'dernierMessageId' => $this->messages->lastId($roomId),
            ]);
        }

        return Response::json($this->state($roomId, $joueurId));
    }

    /** Exécute une action du lobby ; un refus est journalisé (JournalActions::guard). */
    private function guarded(Request $request, string $action, ?int $roomId, callable $work): mixed
    {
        return $this->journal->guard(self::userId($request), $roomId, $action, $request->ip, $work);
    }

    /** Schéma GameState, vu par le joueur $joueurId (manche et résultats : PartieVue, SKO-31). */
    private function state(int $roomId, int $joueurId): array
    {
        [$room, $detail] = $this->load($roomId, $joueurId);
        $state = [
            'changed' => true,
            'version' => (int) $room['version'],
            'serverTime' => self::now(),
            'dernierMessageId' => $this->messages->lastId($roomId),
            'room' => $detail,
            'round' => $this->vue->manche($room, $joueurId),
            'dernierResultat' => $this->vue->dernierResultat($room),
        ];
        $classement = $this->vue->classementFinal($room);
        if ($classement !== null) {
            $state['classementFinal'] = $classement;
            // C'est ainsi que les autres joueurs apprennent qu'une revanche les attend : ils
            // interrogent encore /state sur l'écran de fin. null = personne n'en a proposé.
            $state['revancheId'] = $this->rooms->rematchOf($roomId);
        }

        return $state;
    }

    /** Schéma RoomDetail, vu par le joueur $viewerId (le code n'est donné qu'à l'hôte). */
    private function detail(int $roomId, int $viewerId): array
    {
        return $this->load($roomId, $viewerId)[1];
    }

    /** @return array{0: array, 1: array} la ligne room lue en base et son RoomDetail */
    private function load(int $roomId, int $viewerId): array
    {
        $room = $this->rooms->find($roomId);
        $players = $this->rooms->participants($roomId);
        $host = array_values(array_filter($players, static fn ($p) => $p['est_hote']))[0] ?? null;

        $detail = [
            ...self::summary([...$room, 'joueurs' => count($players)]),
            'visibilite' => $room['visibilite'],
            'hoteId' => $host === null ? null : (int) $host['joueur_id'],
            'participants' => array_map(static fn ($p) => [
                'joueur' => ['id' => (int) $p['joueur_id'], 'pseudo' => $p['pseudo'], 'avatar' => (int) $p['avatar']],
                'pret' => $p['est_prete'],
                'connecte' => $p['connecte'],
                'score' => (int) $p['score'],
            ], $players),
        ];
        // Le code d'invitation n'est montré qu'à l'hôte : c'est lui qui le partage.
        // Un joueur qui a seulement rejoint ne peut pas le diffuser depuis l'API.
        if ($host !== null && (int) $host['joueur_id'] === $viewerId) {
            $detail['codeInvitation'] = $room['code'];
        }

        return [$room, $detail];
    }

    /** Schéma RoomSummary (une ligne du lobby). */
    private static function summary(array $room): array
    {
        return [
            'id' => (int) $room['id'],
            'nom' => $room['nom'],
            'mode' => $room['mode'],
            'contenu' => $room['contenu'],
            'finType' => $room['fin_type'],
            'finValeur' => (int) $room['fin_valeur'],
            'joueurs' => (int) $room['joueurs'],
            'maxJoueurs' => (int) $room['max_joueurs'],
            'statut' => $room['statut'],
        ];
    }

    /** Heure du serveur en UTC, à la milliseconde : le navigateur s'en sert pour corriger son horloge. */
    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function body(Request $request): array
    {
        return $request->attribute(JsonBodyMiddleware::ATTRIBUTE, []);
    }

    private static function userId(Request $request): int
    {
        return (int) $request->attribute(AuthMiddleware::USER_ID);
    }

    private static function roomId(Request $request): int
    {
        return (int) $request->param('roomId');
    }
}
