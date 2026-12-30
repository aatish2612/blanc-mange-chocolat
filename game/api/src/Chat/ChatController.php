<?php

declare(strict_types=1);

namespace Game\Chat;

use Framework\Auth\AuthMiddleware;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;
use Game\Journal\JournalActions;
use Game\Partie\MoteurPartie;

/**
 * Routes du chat de partie, conformes à docs/openapi.yaml :
 *
 *   GET  /api/rooms/{id}/messages?after=42   messages suivants     200
 *   POST /api/rooms/{id}/messages            envoyer               201
 *
 * Le navigateur sait qu'il y a du nouveau grâce à dernierMessageId, dans GET /state.
 * Toute action refusée (403, 422) est journalisée, sans le texte du message.
 */
final class ChatController
{
    public function __construct(
        private readonly ChatService $chat,
        private readonly Validator $validator,
        private readonly JournalActions $journal,
    ) {
    }

    public function index(Request $request): Response
    {
        $q = $request->query;
        // Les paramètres d'URL arrivent en texte : conversion avant validation, comme pour ?since.
        if (isset($q['after']) && ctype_digit($q['after'])) {
            $q['after'] = (int) $q['after'];
        }
        $after = $this->validator->validate($q, ['after' => 'integer|min:0'])['after'] ?? null;

        [$joueurId, $roomId] = self::ids($request);
        $messages = $this->journal->guard($joueurId, $roomId, 'chat.read', $request->ip,
            fn () => $this->chat->read($joueurId, $roomId, $after));

        return Response::json(['items' => array_map(self::message(...), $messages)]);
    }

    public function create(Request $request): Response
    {
        $texte = $request->attribute(JsonBodyMiddleware::ATTRIBUTE, [])['texte'] ?? null;

        [$joueurId, $roomId] = self::ids($request);
        $message = $this->journal->guard($joueurId, $roomId, 'chat.send', $request->ip,
            fn () => $this->chat->send($joueurId, $roomId, $texte));

        return Response::json(self::message($message), 201);
    }

    /** Schéma ChatMessage. */
    private static function message(array $m): array
    {
        return [
            'id' => (int) $m['id'],
            'auteur' => ['id' => (int) $m['auteur_id'], 'pseudo' => $m['pseudo'], 'avatar' => (int) $m['avatar']],
            'texte' => $m['texte'],
            'creeAt' => MoteurPartie::iso($m['cree_a']),
        ];
    }

    /** @return array{0: int, 1: int} joueur connecté, room demandée */
    private static function ids(Request $request): array
    {
        return [(int) $request->attribute(AuthMiddleware::USER_ID), (int) $request->param('roomId')];
    }
}
