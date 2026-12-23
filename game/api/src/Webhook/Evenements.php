<?php

declare(strict_types=1);

namespace Game\Webhook;

use Framework\Database\Database;
use Framework\Webhook\WebhookOutbox;

/**
 * Les événements du jeu envoyés à n8n (docs/contrat-webhooks.md, section 3).
 *
 * Chaque méthode lit en base ce qu'il faut, construit le contenu « donnees »
 * et le dépose dans la boîte d'envoi du framework. Rien n'est envoyé ici :
 * le programme game/api/bin/webhooks.php s'en charge ensuite.
 *
 * Données minimales (RGPD) : identifiants et pseudos publics, jamais de mot de passe,
 * d'IP, ni le texte d'une carte signalée (n8n n'en a pas besoin pour décider).
 */
final class Evenements
{
    public function __construct(
        private readonly WebhookOutbox $outbox,
        private readonly Database $db,
    ) {
    }

    /** Un compte ou un invité vient d'être créé. */
    public function joueurInscrit(int $joueurId): void
    {
        $joueur = $this->db->fetchOne('SELECT id, pseudo, type_compte FROM joueur WHERE id = :id', ['id' => $joueurId]);
        if ($joueur === null) {
            return;
        }

        $this->outbox->add('joueur.inscrit', [
            'joueur_id' => (int) $joueur['id'],
            'pseudo' => $joueur['pseudo'],
            'type_compte' => $joueur['type_compte'],
        ], "joueur.inscrit:{$joueurId}");
    }

    /**
     * Un joueur vient de signaler une carte. À appeler dans la même transaction que
     * l'insertion du signalement : le compte « signalements_ouverts » inclut celui-ci.
     */
    public function carteSignalee(int $signalementId): void
    {
        $s = $this->db->fetchOne(
            "SELECT s.id, s.motif, c.id AS carte_id, c.couleur, c.room_id,
                    (SELECT count(*) FROM signalement o WHERE o.carte_id = c.id AND o.statut = 'ouvert') AS ouverts
             FROM signalement s
             JOIN carte c ON c.id = s.carte_id
             WHERE s.id = :id",
            ['id' => $signalementId],
        );
        if ($s === null) {
            return;
        }

        $this->outbox->add('carte.signalee', [
            'signalement_id' => (int) $s['id'],
            'carte' => ['id' => (int) $s['carte_id'], 'couleur' => $s['couleur'], 'room_id' => (int) $s['room_id']],
            'motif' => $s['motif'],
            // C'est la valeur que teste n8n (« 3 signalements ou plus → masquer »).
            'signalements_ouverts' => (int) $s['ouverts'],
        ], "carte.signalee:{$signalementId}");
    }

    /**
     * Une room vient de passer à « terminee » ou « abandonnee ».
     * La clé « partie.terminee:<id> » garantit un seul événement par room,
     * même si le changement de statut est écrit deux fois.
     */
    public function partieTerminee(int $roomId): void
    {
        $room = $this->db->fetchOne(
            "SELECT r.id, r.statut, r.mode, r.contenu, r.fin_type, r.fin_valeur, r.terminee_a,
                    (SELECT min(m.cree_a) FROM manche m WHERE m.room_id = r.id) AS debut_a,
                    (SELECT count(*) FROM manche m WHERE m.room_id = r.id AND m.statut = 'terminee' AND NOT m.est_departage) AS jouees
             FROM room r
             WHERE r.id = :id AND r.statut IN ('terminee', 'abandonnee')",
            ['id' => $roomId],
        );
        if ($room === null) {
            return;
        }

        // Classement calculé par la vue « classement » (migration 0005) : même rang = égalité.
        $classement = array_map(static fn (array $l) => [
            'rang' => (int) $l['rang'],
            'joueur_id' => (int) $l['joueur_id'],
            'pseudo' => $l['pseudo'],
            'points' => (int) $l['total'],
        ], $this->db->fetchAll(
            'SELECT c.rang, c.joueur_id, j.pseudo, c.total
             FROM classement c JOIN joueur j ON j.id = c.joueur_id
             WHERE c.room_id = :id ORDER BY c.rang, j.pseudo',
            ['id' => $roomId],
        ));

        $termine = $room['statut'] === 'terminee';
        $debut = $room['debut_a'] !== null ? new \DateTimeImmutable($room['debut_a']) : null;
        $fin = new \DateTimeImmutable($room['terminee_a']);

        $this->outbox->add('partie.terminee', [
            'room_id' => (int) $room['id'],
            'statut' => $room['statut'],
            'mode' => $room['mode'],
            'contenu' => $room['contenu'],
            'fin_type' => $room['fin_type'],
            'fin_valeur' => (int) $room['fin_valeur'],
            'debut_a' => $debut?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'duree_s' => $debut !== null ? max(0, $fin->getTimestamp() - $debut->getTimestamp()) : 0,
            'manches_jouees' => (int) $room['jouees'],
            'classement' => $classement,
            // Une partie abandonnée n'a pas de vainqueur. Plusieurs vainqueurs = victoire partagée.
            'vainqueurs' => $termine
                ? array_values(array_map(static fn (array $l) => $l['joueur_id'], array_filter($classement, static fn (array $l) => $l['rang'] === 1)))
                : [],
        ], "partie.terminee:{$roomId}", $fin);
    }
}
