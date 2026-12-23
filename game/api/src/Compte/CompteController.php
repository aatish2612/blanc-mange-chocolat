<?php

declare(strict_types=1);

namespace Game\Compte;

use Framework\Auth\Authenticator;
use Framework\Auth\AuthMiddleware;
use Framework\Auth\IdentifierTakenException;
use Framework\Auth\TokenService;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;
use Game\Webhook\Evenements;

/**
 * Routes des comptes (SKO-29), conformes à docs/openapi.yaml :
 *
 *   POST   /api/auth/register   créer un compte        201 Session
 *   POST   /api/auth/login      se connecter           200 Session
 *   POST   /api/auth/guest      jouer en invité        201 Session
 *   POST   /api/auth/logout     se déconnecter         204
 *   GET    /api/me              mon profil             200 Profile
 *   PATCH  /api/me              changer de pseudo      200 Profile
 *   DELETE /api/me              supprimer mon compte   204
 *
 * Le contrôleur reste mince : il valide l'entrée, appelle le framework (Authenticator,
 * TokenService) ou le Repository, puis met en forme la réponse. Aucun SQL ici.
 */
final class CompteController
{
    /**
     * Règles du pseudo, lues de gauche à droite :
     * obligatoire | texte | entre 3 et 20 caractères | seulement lettres, chiffres, « _ » et « - ».
     * Même règle que le schéma Pseudo de l'OpenAPI et que le CHECK de la base (0006) :
     * la base est le dernier filet de sécurité, mais c'est ici qu'on renvoie un message clair (422).
     */
    private const PSEUDO = 'required|string|between:3,20|regex:/^[A-Za-z0-9_-]+$/';

    // Le conteneur (Container) lit ce constructeur et fournit tout seul chaque objet demandé :
    // c'est l'« autowiring ». Le contrôleur ne fait jamais « new » lui-même.
    public function __construct(
        private readonly Authenticator $auth,
        private readonly TokenService $tokens,
        private readonly JoueurRepository $joueurs,
        private readonly Validator $validator,
        private readonly Evenements $evenements,
    ) {
    }

    public function register(Request $request): Response
    {
        // 1. Vérifier les données reçues. En cas d'erreur, validate() lance une 422 et on s'arrête là.
        //    $data ne contient QUE les champs listés : un champ en trop envoyé par un tricheur est jeté.
        $data = $this->validator->validate(self::body($request), [
            'pseudo' => self::PSEUDO,
            // Longueur du mot de passe vérifiée par l'Authenticator (8 caractères à 72 octets).
            'password' => 'required|string',
        ]);

        // 2. Créer le compte. L'Authenticator (framework) hache le mot de passe avec bcrypt :
        //    la base ne contient jamais le mot de passe lui-même, seulement son « empreinte ».
        $id = (int) $this->auth->register($data['pseudo'], $data['password']);
        // Prévenir n8n qu'un joueur est arrivé (webhook « joueur.inscrit », SKO-37).
        $this->evenements->joueurInscrit($id);

        // 3. Le joueur est connecté tout de suite : on lui donne un jeton (201 = « créé »).
        return $this->session($id, 201);
    }

    public function login(Request $request): Response
    {
        // Volontairement pas de règle de format sur le pseudo : un pseudo mal formé ne
        // doit pas répondre autre chose qu'un pseudo inconnu (401 dans les deux cas).
        $data = $this->validator->validate(self::body($request), [
            'pseudo' => 'required|string|max:100',
            'password' => 'required|string',
        ]);

        // Si le pseudo n'existe pas OU si le mot de passe est faux, login() lance la MÊME
        // erreur 401. Un pirate ne peut donc pas tester des pseudos pour savoir lesquels existent.
        $result = $this->auth->login($data['pseudo'], $data['password']);

        return $this->sessionResponse((int) $result['user_id'], $result['token'], $result['expires_at'], 200);
    }

    public function guest(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['pseudo' => self::PSEUDO]);

        // Un invité n'a pas de mot de passe : il garde son jeton tant qu'il est valable (8 h).
        try {
            $id = $this->joueurs->createGuest($data['pseudo']);
        } catch (IdentifierTakenException) {
            throw self::pseudoTaken();
        }
        $this->evenements->joueurInscrit($id);

        return $this->session($id, 201);
    }

    public function logout(Request $request): Response
    {
        // AuthMiddleware a déjà vérifié le jeton et l'a rangé dans la requête.
        $this->auth->logout($request->attribute(AuthMiddleware::TOKEN));

        // 204 = « c'est fait, rien à renvoyer » : pas de corps dans la réponse.
        return new Response(204, '');
    }

    public function me(Request $request): Response
    {
        return Response::json($this->profile(self::userId($request)));
    }

    public function update(Request $request): Response
    {
        $id = self::userId($request);
        $data = $this->validator->validate(self::body($request), ['pseudo' => self::PSEUDO]);

        try {
            $this->joueurs->rename($id, $data['pseudo']);
        } catch (IdentifierTakenException) {
            throw self::pseudoTaken();
        }

        return Response::json($this->profile($id));
    }

    public function delete(Request $request): Response
    {
        $id = self::userId($request);

        // Supprimer un joueur au milieu d'une room casserait la partie des autres :
        // il doit d'abord la quitter (POST /api/rooms/{id}/leave).
        if ($this->joueurs->isInActiveRoom($id)) {
            throw new HttpException(409, 'IN_GAME', 'Quittez d\'abord votre room avant de supprimer votre compte');
        }

        // Les sessions sont supprimées avec le joueur (ON DELETE CASCADE) : le jeton devient invalide.
        $this->joueurs->delete($id);

        return new Response(204, '');
    }

    /** Ouvre une session pour un joueur qui vient d'être créé. */
    private function session(int $id, int $status): Response
    {
        $issued = $this->tokens->issue($id);

        return $this->sessionResponse($id, $issued['token'], $issued['expires_at'], $status);
    }

    /** Schéma Session de l'OpenAPI. Le jeton en clair n'apparaît qu'ici, une seule fois. */
    private function sessionResponse(int $id, string $token, int $expiresAt, int $status): Response
    {
        return Response::json([
            'token' => $token,
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt),
            'joueur' => $this->joueurs->find($id),
        ], $status);
    }

    /** Schéma Profile de l'OpenAPI. */
    private function profile(int $id): array
    {
        // Le joueur peut avoir été supprimé entre-temps : la session est alors invalide.
        $joueur = $this->joueurs->find($id)
            ?? throw new HttpException(401, 'UNAUTHENTICATED', 'Session expirée ou invalide');

        return [...$joueur, 'stats' => $this->joueurs->stats($id)];
    }

    private static function body(Request $request): array
    {
        return $request->attribute(JsonBodyMiddleware::ATTRIBUTE, []);
    }

    private static function userId(Request $request): int
    {
        return (int) $request->attribute(AuthMiddleware::USER_ID);
    }

    private static function pseudoTaken(): HttpException
    {
        // Même code et même message que l'Authenticator, pour que le front n'ait qu'un cas à gérer.
        return new HttpException(409, 'IDENTIFIER_TAKEN', 'Cet identifiant est déjà utilisé');
    }
}
