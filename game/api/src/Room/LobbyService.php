<?php

declare(strict_types=1);

namespace Game\Room;

use Framework\Database\Database;
use Framework\Http\HttpException;
use Game\Partie\MoteurPartie;

/**
 * Règles du lobby et de la salle d'attente (SKO-30), d'après docs/machine-etats.md :
 *
 *   attente ──(≥ 3 joueurs, tous prêts)──▶ prete ──(l'hôte lance)──▶ en_cours
 *      ▲                                     │
 *      └──(un joueur arrive, part ou n'est plus prêt)
 *
 * Le serveur est l'arbitre : chaque méthode vérifie que l'action est permise
 * et lance une HttpException (403, 404, 409) sinon.
 *
 * Concurrence : chaque action se fait dans une transaction qui commence par
 * verrouiller la room (SELECT … FOR UPDATE). Deux actions sur la même room passent
 * donc l'une après l'autre, et chacune voit l'état laissé par la précédente.
 * Exemple : 7 joueurs sur 8, deux nouveaux cliquent en même temps → le premier
 * entre, le second reçoit ROOM_FULL. Chaque changement augmente room.version,
 * que les navigateurs comparent pendant l'interrogation courte.
 */
final class LobbyService
{
    public const MIN_PLAYERS = 3;

    /** Alphabet du code d'invitation (format imposé par la base : ^[A-Z0-9]{6}$). */
    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public function __construct(
        private readonly Database $db,
        private readonly RoomRepository $rooms,
        private readonly MoteurPartie $moteur,
    ) {
    }

    /**
     * Crée la room, le créateur en devient l'hôte.
     *
     * @param array{nom: string, visibilite: string, mode: string, contenu: string, finType: string, finValeur: int, maxJoueurs: int} $settings
     */
    public function create(int $joueurId, array $settings): int
    {
        // transaction() = « tout ou rien » : si une étape échoue, toutes les précédentes sont
        // annulées. Jamais de room créée sans hôte, par exemple.
        return $this->db->transaction(function () use ($joueurId, $settings): int {
            $this->rooms->lockPlayer($joueurId);
            $this->assertFree($joueurId, null);

            $roomId = $this->rooms->create([...$settings, 'code' => $this->newCode()]);
            $this->rooms->join($roomId, $joueurId, host: true);

            return $roomId;
        });
    }

    /** Rejoindre avec le code d'invitation (rooms publiques et privées). */
    public function joinByCode(int $joueurId, string $code): int
    {
        return $this->db->transaction(function () use ($joueurId, $code): int {
            $this->rooms->lockPlayer($joueurId);
            $room = $this->rooms->lockByCode($code);
            if ($room === null || in_array($room['statut'], ['terminee', 'abandonnee'], true)) {
                throw new HttpException(404, 'INVALID_CODE', 'Aucune room ouverte ne correspond à ce code');
            }

            return $this->enter($room, $joueurId);
        });
    }

    /** Rejoindre depuis le lobby : rooms publiques seulement. */
    public function joinPublic(int $joueurId, int $roomId): int
    {
        return $this->db->transaction(function () use ($joueurId, $roomId): int {
            $this->rooms->lockPlayer($joueurId);
            $room = $this->lockOrFail($roomId);
            if (in_array($room['statut'], ['terminee', 'abandonnee'], true)) {
                throw self::notFound();
            }
            if ($room['visibilite'] !== 'publique' && $this->rooms->membership($roomId, $joueurId) === null
                && !$this->isInvited($room, $joueurId)) {
                throw new HttpException(403, 'PRIVATE_ROOM', 'Cette room est privée : il faut son code d\'invitation');
            }

            return $this->enter($room, $joueurId);
        });
    }

    public function setReady(int $joueurId, int $roomId, bool $ready): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId, $ready): void {
            $room = $this->lockOrFail($roomId);
            $this->assertMember($roomId, $joueurId);
            if (!in_array($room['statut'], ['attente', 'prete'], true)) {
                throw self::wrongPhase('La partie a déjà commencé');
            }

            $this->rooms->setReady($roomId, $joueurId, $ready);
            $this->refreshWaitingStatus($room);
        });
    }

    public function start(int $joueurId, int $roomId): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId): void {
            $room = $this->lockOrFail($roomId);
            $member = $this->assertMember($roomId, $joueurId);
            if (!$member['est_hote']) {
                throw new HttpException(403, 'NOT_HOST', 'Seul l\'hôte peut lancer la partie');
            }
            // On recalcule au lieu de lire room.statut : un joueur a pu fermer son onglet depuis.
            $waiting = in_array($room['statut'], ['attente', 'prete'], true);
            if (!$waiting || ($room['statut'] !== 'prete' && !$this->isReady($roomId))) {
                throw self::wrongPhase('La partie se lance quand au moins ' . self::MIN_PLAYERS . ' joueurs connectés sont prêts');
            }

            // Les absents (aucun signe depuis 60 s) ne bloquent pas le lancement : ils sont
            // retirés maintenant, la partie se joue avec ceux qui sont là. S'ils reviennent,
            // /state leur répond 403 NOT_MEMBER et le front les renvoie au salon.
            foreach ($this->rooms->participants($roomId) as $p) {
                if (!$p['connecte']) {
                    $this->rooms->leave($roomId, (int) $p['joueur_id']);
                }
            }

            // en_cours, cartes, mains et première manche : moteur de partie (SKO-31),
            // dans la même transaction (tout ou rien). Le moteur passe la room à en_cours
            // avec update(), qui augmente aussi room.version : au prochain appel à /state,
            // chaque navigateur voit que la version a changé et affiche la partie.
            $this->moteur->demarrer($room);
        });
    }

    public function leave(int $joueurId, int $roomId): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId): void {
            $room = $this->lockOrFail($roomId);
            $member = $this->assertMember($roomId, $joueurId);

            $this->rooms->leave($roomId, $joueurId);
            if ($member['est_hote']) {
                $this->rooms->promoteOldest($roomId);
            }

            $remaining = count($this->rooms->participants($roomId));
            if ($remaining === 0 && in_array($room['statut'], ['attente', 'prete'], true)) {
                // Room vide : plus personne pour la lancer, elle disparaît du lobby.
                $this->rooms->update($roomId, 'abandonnee');
            } elseif (in_array($room['statut'], ['attente', 'prete'], true)) {
                $this->refreshWaitingStatus($room);
            } else {
                // Partie en cours ou finie : on signale seulement le changement.
                // Le passage à « abandonnee » sous 3 joueurs pendant 120 s : MoteurPartie::avancer().
                // bump() et pas update() : sur une partie finie, update() réécrirait l'heure de fin
                // et renverrait le webhook « partie.terminee » à chaque retour au salon.
                $this->rooms->bump($roomId);
            }
        });
    }

    /**
     * Revanche (SKO-43) : crée une nouvelle room avec les mêmes réglages. Celui qui la propose
     * en devient l'hôte ; les autres la rejoignent par joinPublic(), même si elle est privée.
     *
     * Les autres ne sont pas ajoutés d'office : un joueur ne peut être que dans une room à la
     * fois, et quelqu'un qui a fermé son onglet bloquerait une place pour rien.
     * Tout membre peut proposer, pas seulement l'hôte : s'il est parti, le groupe serait bloqué.
     *
     * @return array{0: int, 1: bool} identifiant de la revanche, et true si elle vient d'être créée
     */
    public function rematch(int $joueurId, int $roomId): array
    {
        return $this->db->transaction(function () use ($joueurId, $roomId): array {
            $this->rooms->lockPlayer($joueurId);
            // Verrou sur la partie finie : si deux joueurs cliquent en même temps, le second
            // attend, puis trouve la revanche du premier au lieu d'en créer une deuxième.
            $room = $this->lockOrFail($roomId);
            $this->assertMember($roomId, $joueurId);
            if ($room['statut'] !== 'terminee') {
                throw self::wrongPhase('La revanche se propose quand la partie est terminée');
            }

            $existing = $this->rooms->rematchOf($roomId);
            if ($existing !== null) {
                // Idempotence : même demande renvoyée (double clic, réseau lent), même réponse.
                if ($this->rooms->membership($existing, $joueurId) !== null) {
                    return [$existing, false];
                }
                // L'identifiant est donné : le front peut enchaîner sur « rejoindre ».
                throw new HttpException(409, 'REMATCH_EXISTS', 'Une revanche a déjà été proposée : rejoignez-la', [
                    'roomId' => $existing,
                ]);
            }
            $this->assertFree($joueurId, null);

            $rematchId = $this->rooms->create([
                'code' => $this->newCode(),
                'nom' => $room['nom'],
                'visibilite' => $room['visibilite'],
                'mode' => $room['mode'],
                'contenu' => $room['contenu'],
                'finType' => $room['fin_type'],
                'finValeur' => (int) $room['fin_valeur'],
                'maxJoueurs' => (int) $room['max_joueurs'],
                'revancheDe' => $roomId,
            ]);
            $this->rooms->join($rematchId, $joueurId, host: true);
            // Nouvelle version de l'ANCIENNE room : les autres, encore sur l'écran de fin,
            // reçoivent revancheId à leur prochaine interrogation.
            $this->rooms->bump($roomId);

            return [$rematchId, true];
        });
    }

    /**
     * Room et participation pour l'affichage, après vérification que le joueur en est membre.
     * Avec $touch, met à jour sa présence (appel de GET /state).
     */
    public function view(int $joueurId, int $roomId, bool $touch = false): array
    {
        $room = $this->rooms->find($roomId) ?? throw self::notFound();
        $this->assertMember($roomId, $joueurId);
        if ($touch) {
            $this->rooms->touch($roomId, $joueurId);
        }

        return $room;
    }

    /**
     * Appelé par chaque interrogation de GET /state en salle d'attente : la présence des
     * joueurs change avec le temps, sans aucune action. Si un joueur est devenu absent
     * (ou revenu), le statut ou l'hôte peuvent changer : on le recalcule ici.
     * La version n'augmente QUE si quelque chose a changé, sinon la réponse minimale
     * { changed: false } ne servirait plus jamais.
     */
    public function refreshPresence(int $roomId): void
    {
        $this->db->transaction(function () use ($roomId): void {
            $room = $this->rooms->lock($roomId);
            if ($room !== null && in_array($room['statut'], ['attente', 'prete'], true)) {
                $this->refreshWaitingStatus($room, onlyIfChanged: true);
            }
        });
    }

    /** Ajoute le joueur à une room déjà verrouillée, après les vérifications communes. */
    private function enter(array $room, int $joueurId): int
    {
        $roomId = (int) $room['id'];

        // Idempotence : un joueur déjà présent qui renvoie la même demande (réseau lent,
        // double clic) n'est pas une erreur, il reçoit simplement la room.
        if ($this->rooms->membership($roomId, $joueurId) !== null) {
            return $roomId;
        }

        // Ordre des vérifications : d'abord le joueur (déjà ailleurs ?), puis la room (lancée ? pleine ?).
        // Le comptage des joueurs est fiable car la room est verrouillée : personne ne peut
        // entrer entre le moment où on compte et le moment où on ajoute le joueur.
        $this->assertFree($joueurId, $roomId);
        if ($room['statut'] === 'en_cours') {
            throw new HttpException(409, 'ROOM_STARTED', 'La partie a déjà commencé');
        }
        if (count($this->rooms->participants($roomId)) >= (int) $room['max_joueurs']) {
            throw new HttpException(409, 'ROOM_FULL', 'La room est complète');
        }

        $this->rooms->join($roomId, $joueurId, host: false);
        // Le nouveau venu n'est pas prêt : une room « prete » repasse « attente ».
        $this->refreshWaitingStatus($room);

        return $roomId;
    }

    /**
     * attente ⇄ prete, et hôte, selon les joueurs CONNECTÉS (signe de vie depuis moins de 60 s,
     * RoomRepository::PRESENCE_SECONDS). Un onglet fermé ne bloque donc plus la salle :
     * - un absent pas prêt n'empêche pas les autres d'être « tous prêts » ;
     * - un hôte absent passe la main au joueur connecté arrivé le plus tôt.
     * Augmente la version, sauf avec $onlyIfChanged quand rien n'a changé.
     */
    private function refreshWaitingStatus(array $room, bool $onlyIfChanged = false): void
    {
        $roomId = (int) $room['id'];
        $players = $this->rooms->participants($roomId);
        $connected = array_values(array_filter($players, static fn ($p) => $p['connecte']));

        $hostChanged = false;
        $host = array_values(array_filter($players, static fn ($p) => $p['est_hote']))[0] ?? null;
        if ($host !== null && !$host['connecte'] && $connected !== []) {
            // participants() est trié par ordre d'arrivée : $connected[0] est le plus ancien.
            $this->rooms->setHost($roomId, (int) $connected[0]['joueur_id']);
            $hostChanged = true;
        }

        $statut = self::readyStatus($connected);
        if (!$onlyIfChanged || $hostChanged || $statut !== $room['statut']) {
            $this->rooms->update($roomId, $statut);
        }
    }

    private function isReady(int $roomId): bool
    {
        $connected = array_filter($this->rooms->participants($roomId), static fn ($p) => $p['connecte']);

        return self::readyStatus($connected) === 'prete';
    }

    /** « prete » si au moins 3 joueurs connectés, tous prêts (= la liste des PAS prêts est vide). */
    private static function readyStatus(array $connected): string
    {
        $allReady = array_filter($connected, static fn ($p) => !$p['est_prete']) === [];

        return count($connected) >= self::MIN_PLAYERS && $allReady ? 'prete' : 'attente';
    }

    /** Invité = la room est la revanche d'une partie dont le joueur est encore membre. */
    private function isInvited(array $room, int $joueurId): bool
    {
        return $room['revanche_de'] !== null
            && $this->rooms->membership((int) $room['revanche_de'], $joueurId) !== null;
    }

    /** Un joueur ne peut être que dans une room active à la fois. */
    private function assertFree(int $joueurId, ?int $exceptRoomId): void
    {
        $current = $this->rooms->activeRoomOf($joueurId);
        if ($current !== null && $current !== $exceptRoomId) {
            throw new HttpException(409, 'ALREADY_IN_ROOM', 'Vous êtes déjà dans une room : quittez-la d\'abord', [
                'roomId' => $current,
            ]);
        }
    }

    private function assertMember(int $roomId, int $joueurId): array
    {
        return $this->rooms->membership($roomId, $joueurId)
            ?? throw new HttpException(403, 'NOT_MEMBER', 'Vous n\'êtes pas membre de cette room');
    }

    private function lockOrFail(int $roomId): array
    {
        return $this->rooms->lock($roomId) ?? throw self::notFound();
    }

    /**
     * Code d'invitation aléatoire. random_int utilise le générateur cryptographique :
     * le code ne peut pas être prédit à partir des précédents. 36^6 ≈ 2,2 milliards de
     * codes, et les essais sont limités en débit sur POST /api/rooms/join.
     */
    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while ($this->rooms->codeExists($code));

        return $code;
    }

    private static function notFound(): HttpException
    {
        return new HttpException(404, 'NOT_FOUND', 'Room introuvable');
    }

    private static function wrongPhase(string $message): HttpException
    {
        return new HttpException(409, 'WRONG_PHASE', $message);
    }
}
