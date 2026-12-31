<?php

declare(strict_types=1);

/**
 * SKO-43 : revanche (POST /api/rooms/{id}/rematch).
 *
 * Une partie complète est déjà jouée par PartieTest. Ici on lance une vraie partie, puis on la
 * termine directement en base : seul ce qui se passe APRÈS la fin est testé.
 */

/** Partie terminée à 3 joueurs (Alex hôte). Renvoie [roomId, joueurs : pseudo => [jeton, id]]. */
$finie = static function (Client $c, array $reglages = []): array {
    $j = [];
    foreach (['Alex', 'Axel', 'Aatish'] as $pseudo) {
        $j[$pseudo] = $c->register($pseudo);
    }
    $room = $c->createRoom($j['Alex'][0], $reglages);
    foreach (['Axel', 'Aatish'] as $pseudo) {
        $r = $c->send('POST', '/api/rooms/join', ['code' => $room['codeInvitation']], $j[$pseudo][0]);
        assertSame(200, $r['status'], json_encode($r['body']));
    }
    foreach ($j as [$jeton]) {
        $c->send('PUT', "/api/rooms/{$room['id']}/ready", ['pret' => true], $jeton);
    }
    assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/start", token: $j['Alex'][0])['status']);
    $c->db->execute("UPDATE manche SET statut = 'terminee', echeance_a = NULL WHERE room_id = :r", ['r' => $room['id']]);
    $c->db->execute("UPDATE room SET statut = 'terminee', terminee_a = now(), version = version + 1 WHERE id = :r", ['r' => $room['id']]);

    return [$room['id'], $j];
};

$proposer = static fn (Client $c, int $room, string $jeton): array => $c->send('POST', "/api/rooms/{$room}/rematch", token: $jeton);

return [
    'REV-01 nouvelle room, mêmes réglages, le demandeur est hôte ; l\'ancienne partie ne change pas' => function (Client $c) use ($finie, $proposer) {
        $reglages = ['nom' => 'Entre nous', 'visibilite' => 'privee', 'mode' => 'collectif', 'contenu' => 'hard', 'finType' => 'points', 'finValeur' => 7, 'maxJoueurs' => 4];
        [$room, $j] = $finie($c, [...$reglages, 'avertissementHardAccepte' => true]);
        $avant = $c->db->fetchOne('SELECT statut, terminee_a FROM room WHERE id = :r', ['r' => $room]);

        // Axel n'était pas l'hôte : tout membre peut proposer.
        $r = $proposer($c, $room, $j['Axel'][0]);
        assertSame(201, $r['status'], json_encode($r['body']));
        assertSame(true, $r['body']['id'] !== $room);
        foreach ($reglages as $cle => $valeur) {
            assertSame($valeur, $r['body'][$cle], $cle);
        }
        assertSame(['attente', 1, $j['Axel'][1]], [$r['body']['statut'], $r['body']['joueurs'], $r['body']['hoteId']]);
        assertSame(true, isset($r['body']['codeInvitation']));

        assertSame($avant, $c->db->fetchOne('SELECT statut, terminee_a FROM room WHERE id = :r', ['r' => $room]));
        assertSame(3, (int) $c->db->fetchOne('SELECT count(*) AS n FROM participation WHERE room_id = :r AND parti_a IS NULL', ['r' => $room])['n']);
    },

    'REV-02 les autres l\'apprennent par /state, même avec ?since=, et acceptent une revanche privée sans code' => function (Client $c) use ($finie, $proposer) {
        [$room, $j] = $finie($c, ['visibilite' => 'privee']);
        $s = $c->send('GET', "/api/rooms/{$room}/state", token: $j['Aatish'][0])['body'];
        assertSame([true, null], [array_key_exists('revancheId', $s), $s['revancheId']]);

        $id = $proposer($c, $room, $j['Alex'][0])['body']['id'];
        $s = $c->send('GET', "/api/rooms/{$room}/state?since={$s['version']}", token: $j['Aatish'][0])['body'];
        assertSame([true, $id], [$s['changed'], $s['revancheId'] ?? null]);

        foreach (['Axel', 'Aatish'] as $p) {
            $r = $c->send('POST', "/api/rooms/{$id}/join", token: $j[$p][0]);
            assertSame(200, $r['status'], json_encode($r['body']));
        }
        assertSame(['Alex', 'Axel', 'Aatish'], array_map(static fn ($p) => $p['joueur']['pseudo'], $r['body']['participants']));
    },

    'REV-03 un inconnu ne peut ni proposer, ni entrer dans la revanche privée' => function (Client $c) use ($finie, $proposer) {
        [$room, $j] = $finie($c, ['visibilite' => 'privee']);
        [$eve] = $c->register('Eve');
        $r = $proposer($c, $room, $eve);
        assertSame([403, 'NOT_MEMBER'], [$r['status'], $r['body']['code']]);

        $id = $proposer($c, $room, $j['Alex'][0])['body']['id'];
        $r = $c->send('POST', "/api/rooms/{$id}/join", token: $eve);
        assertSame([403, 'PRIVATE_ROOM'], [$r['status'], $r['body']['code']]);
        assertSame(404, $proposer($c, 999999, $eve)['status']);
        assertSame(401, $c->send('POST', "/api/rooms/{$room}/rematch")['status']);
    },

    'REV-04 double clic : 200 et la même room ; un autre joueur : 409 REMATCH_EXISTS avec son identifiant' => function (Client $c) use ($finie, $proposer) {
        [$room, $j] = $finie($c);
        $id = $proposer($c, $room, $j['Alex'][0])['body']['id'];
        $r = $proposer($c, $room, $j['Alex'][0]);
        assertSame([200, $id], [$r['status'], $r['body']['id']]);

        $r = $proposer($c, $room, $j['Axel'][0]);
        assertSame([409, 'REMATCH_EXISTS', $id], [$r['status'], $r['body']['code'], $r['body']['details']['roomId']]);
        assertSame(2, (int) $c->db->fetchOne('SELECT count(*) AS n FROM room')['n']);
    },

    'REV-05 refusée avant la fin (journalisée), ou si le joueur est déjà dans une autre room' => function (Client $c) use ($finie, $proposer) {
        [$room, $j] = $finie($c);
        $c->db->execute("UPDATE room SET statut = 'en_cours', terminee_a = NULL WHERE id = :r", ['r' => $room]);
        $r = $proposer($c, $room, $j['Alex'][0]);
        assertSame([409, 'WRONG_PHASE'], [$r['status'], $r['body']['code']]);
        assertSame(1, (int) $c->db->fetchOne("SELECT count(*) AS n FROM journal_action WHERE action = 'room.rematch' AND room_id = :r", ['r' => $room])['n']);

        $c->db->execute("UPDATE room SET statut = 'terminee', terminee_a = now() WHERE id = :r", ['r' => $room]);
        $c->createRoom($j['Alex'][0]);
        $r = $proposer($c, $room, $j['Alex'][0]);
        assertSame([409, 'ALREADY_IN_ROOM'], [$r['status'], $r['body']['code']]);
    },

    'REV-06 revanche abandonnée avant de jouer : le bouton revient et on peut en proposer une autre' => function (Client $c) use ($finie, $proposer) {
        [$room, $j] = $finie($c);
        $id = $proposer($c, $room, $j['Alex'][0])['body']['id'];
        $version = $c->send('GET', "/api/rooms/{$room}/state", token: $j['Axel'][0])['body']['version'];
        assertSame(204, $c->send('POST', "/api/rooms/{$id}/leave", token: $j['Alex'][0])['status']);

        $s = $c->send('GET', "/api/rooms/{$room}/state?since={$version}", token: $j['Axel'][0])['body'];
        assertSame([true, true], [$s['changed'], array_key_exists('revancheId', $s) && $s['revancheId'] === null]);
        $r = $proposer($c, $room, $j['Axel'][0]);
        assertSame([201, true], [$r['status'], $r['body']['id'] !== $id]);
    },

    'REV-07 deux joueurs cliquent en même temps (2 processus) : une seule revanche' => function (Client $c) use ($finie) {
        [$room, $j] = $finie($c);
        // Une autre connexion tient le verrou de la partie finie : les deux demandes s'empilent derrière.
        $autre = new Framework\Database\Database(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME') . '_test'),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD'),
        );
        $autre->pdo()->beginTransaction();
        $autre->fetchOne('SELECT id FROM room WHERE id = :id FOR UPDATE', ['id' => $room]);

        $enfants = [];
        foreach (['Alex', 'Axel'] as $p) {
            $commande = [PHP_BINARY, __DIR__ . '/requete-enfant.php', 'POST', "/api/rooms/{$room}/rematch", 'null', $j[$p][0]];
            $enfants[] = [proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes), $tubes];
        }
        $bloquees = 0;
        for ($i = 0; $i < 50 && $bloquees < 2; $i++) {
            usleep(100_000);
            $bloquees = (int) $c->db->fetchOne(
                "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
            )['n'];
        }
        assertSame(2, $bloquees, 'les 2 demandes attendent le verrou');
        $autre->pdo()->commit();

        $statuts = [];
        foreach ($enfants as [$enfant, $tubes]) {
            $r = json_decode((string) stream_get_contents($tubes[1]), true);
            proc_close($enfant);
            $statuts[] = $r['status'] . ' ' . ($r['body']['code'] ?? '');
        }
        sort($statuts);
        assertSame(['201 ', '409 REMATCH_EXISTS'], $statuts);
    },

    'REV-08 quitter une partie finie ne change pas son heure de fin et ne renvoie pas le webhook' => function (Client $c) use ($finie) {
        [$room, $j] = $finie($c);
        $c->db->execute("UPDATE room SET cree_a = now() - interval '2 hours', terminee_a = now() - interval '1 hour' WHERE id = :r", ['r' => $room]);
        $fin = $c->db->fetchOne('SELECT terminee_a FROM room WHERE id = :r', ['r' => $room]);
        $envois = $c->db->fetchOne('SELECT count(*) AS n FROM webhook_envoi');

        assertSame(204, $c->send('POST', "/api/rooms/{$room}/leave", token: $j['Axel'][0])['status']);
        assertSame($fin, $c->db->fetchOne('SELECT terminee_a FROM room WHERE id = :r', ['r' => $room]));
        assertSame($envois, $c->db->fetchOne('SELECT count(*) AS n FROM webhook_envoi'));
    },
];
