<?php

declare(strict_types=1);

use Game\App;

/** SKO-30 : lobby et salle d'attente. Codes d'erreur de docs/openapi.yaml. */

/** Statut et nombre de joueurs d'une room, vus par un de ses membres. */
$statut = static fn (Client $c, int $room, string $token): string => $c->send('GET', "/api/rooms/{$room}", token: $token)['body']['statut'];

return [
    'LOB-01 création : 201, le créateur est l\'hôte et reçoit le code d\'invitation' => function (Client $c) {
        [$alex, $alexId] = $c->register('Alex');
        $room = $c->createRoom($alex, ['visibilite' => 'privee', 'nom' => '  Soirée du vendredi  ']);

        assertSame('Soirée du vendredi', $room['nom'], 'espaces retirés');
        assertSame('attente', $room['statut']);
        assertSame('privee', $room['visibilite']);
        assertSame($alexId, $room['hoteId']);
        assertSame(1, preg_match('/^[A-Z0-9]{6}$/', $room['codeInvitation']));
        assertSame(1, $room['joueurs']);
        $avatar = $c->send('GET', '/api/me', token: $alex)['body']['avatar'];
        assertSame([['joueur' => ['id' => $alexId, 'pseudo' => 'Alex', 'avatar' => $avatar], 'pret' => false, 'connecte' => true, 'score' => 0]], $room['participants']);
    },

    'LOB-02 création : réglages invalides → 422 par champ, contenu hard sans avertissement refusé' => function (Client $c) {
        [$alex] = $c->register('Alex');
        $base = ['nom' => 'Salle', 'visibilite' => 'publique', 'mode' => 'juge', 'contenu' => 'classique', 'finType' => 'manches', 'finValeur' => 5, 'maxJoueurs' => 6];

        $r = $c->send('POST', '/api/rooms', [...$base, 'maxJoueurs' => 9, 'mode' => 'solo', 'nom' => '   a   '], $alex);
        assertSame(422, $r['status']);
        assertSame(['nom', 'mode', 'maxJoueurs'], array_keys($r['body']['details']['fields']));

        $r = $c->send('POST', '/api/rooms', [...$base, 'contenu' => 'hard'], $alex);
        assertSame(422, $r['status']);
        assertSame(['avertissementHardAccepte'], array_keys($r['body']['details']['fields']));

        $r = $c->send('POST', '/api/rooms', [...$base, 'contenu' => 'hard', 'avertissementHardAccepte' => true], $alex);
        assertSame(201, $r['status']);
    },

    'LOB-03 un joueur ne peut être que dans une room : 409 ALREADY_IN_ROOM, journalisé avec IP anonymisée' => function (Client $c) {
        [$alex, $alexId] = $c->register('Alex');
        $premiere = $c->createRoom($alex);

        $r = $c->send('POST', '/api/rooms', ['nom' => 'Autre', 'visibilite' => 'publique', 'mode' => 'juge', 'contenu' => 'classique', 'finType' => 'manches', 'finValeur' => 5, 'maxJoueurs' => 6], $alex);
        assertSame(409, $r['status']);
        assertSame('ALREADY_IN_ROOM', $r['body']['code']);
        assertSame($premiere['id'], $r['body']['details']['roomId']);

        $log = $c->db->fetchOne('SELECT joueur_id, action, motif, host(ip_anonymisee) AS ip FROM journal_action');
        assertSame(['joueur_id' => $alexId, 'action' => 'room.create', 'ip' => '203.0.113.0'], array_diff_key($log, ['motif' => 1]));
        assertSame(true, str_starts_with($log['motif'], 'ALREADY_IN_ROOM'));
    },

    'LOB-04 lobby : seulement les rooms publiques ouvertes avec de la place, filtres mode et placesLibres' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        [$e] = $c->register('Eve');
        $publique = $c->createRoom($a, ['nom' => 'Publique', 'mode' => 'collectif', 'maxJoueurs' => 8]);
        $c->createRoom($b, ['nom' => 'Privée', 'visibilite' => 'privee']);
        $pleine = $c->createRoom($d, ['nom' => 'Pleine', 'maxJoueurs' => 3]);
        $c->send('POST', "/api/rooms/{$pleine['id']}/join", token: $e);
        [$f] = $c->register('Fred');
        $c->send('POST', "/api/rooms/{$pleine['id']}/join", token: $f);

        $r = $c->send('GET', '/api/rooms', token: $a);
        assertSame(200, $r['status']);
        assertSame(['Publique'], array_column($r['body']['items'], 'nom'), 'ni la privée, ni la pleine');
        assertSame(5, $r['body']['joueursEnLigne']);
        assertSame(false, isset($r['body']['items'][0]['codeInvitation']), 'aucun code dans le lobby');

        assertSame([], $c->send('GET', '/api/rooms?mode=juge', token: $a)['body']['items']);
        assertSame([$publique['id']], array_column($c->send('GET', '/api/rooms?mode=collectif&placesLibres=7', token: $a)['body']['items'], 'id'));
    },

    'LOB-05 lobby : filtres invalides → 422, sans jeton → 401' => function (Client $c) {
        [$a] = $c->register('Alex');
        assertSame(422, $c->send('GET', '/api/rooms?placesLibres=abc', token: $a)['status']);
        assertSame(422, $c->send('GET', '/api/rooms?placesLibres=8', token: $a)['status']);
        assertSame(422, $c->send('GET', '/api/rooms?mode=solo', token: $a)['status']);
        assertSame(401, $c->send('GET', '/api/rooms')['status']);
    },

    'LOB-06 code d\'invitation : rejoint une room privée, en minuscules aussi ; le code reste caché aux autres' => function (Client $c) {
        [$alex] = $c->register('Alex');
        [$axel, $axelId] = $c->register('Axel');
        $room = $c->createRoom($alex, ['visibilite' => 'privee']);

        $r = $c->send('POST', '/api/rooms/join', ['code' => strtolower($room['codeInvitation'])], $axel);
        assertSame(200, $r['status']);
        assertSame($room['id'], $r['body']['id']);
        assertSame(2, $r['body']['joueurs']);
        assertSame(false, isset($r['body']['codeInvitation']), 'seul l\'hôte voit le code');
        assertSame($axelId, $r['body']['participants'][1]['joueur']['id'], 'ordre d\'arrivée');
    },

    'LOB-07 code d\'invitation : faux code → 404 INVALID_CODE, essais limités → 429' => function (Client $c) {
        [$axel] = $c->register('Axel');

        $r = $c->send('POST', '/api/rooms/join', ['code' => 'ZZZZZZ'], $axel);
        assertSame(404, $r['status']);
        assertSame('INVALID_CODE', $r['body']['code']);
        assertSame(422, $c->send('POST', '/api/rooms/join', ['code' => 'ABC'], $axel)['status'], 'mauvaise longueur');

        for ($i = 2; $i < App::JOIN_CODE_LIMIT; $i++) {
            $c->send('POST', '/api/rooms/join', ['code' => sprintf('AAAA%02d', $i)], $axel);
        }
        $r = $c->send('POST', '/api/rooms/join', ['code' => 'AAAA99'], $axel);
        assertSame(429, $r['status']);
        assertSame('TOO_MANY_REQUESTS', $r['body']['code']);
    },

    'LOB-08 depuis le lobby : room privée → 403 PRIVATE_ROOM, room inconnue → 404' => function (Client $c) {
        [$alex] = $c->register('Alex');
        [$axel] = $c->register('Axel');
        $room = $c->createRoom($alex, ['visibilite' => 'privee']);

        $r = $c->send('POST', "/api/rooms/{$room['id']}/join", token: $axel);
        assertSame(403, $r['status']);
        assertSame('PRIVATE_ROOM', $r['body']['code']);
        assertSame(404, $c->send('POST', '/api/rooms/999/join', token: $axel)['status']);
    },

    'LOB-09 room complète → 409 ROOM_FULL ; rejoindre deux fois → 200 sans doublon' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        [$e] = $c->register('Eve');
        $room = $c->createRoom($a, ['maxJoueurs' => 3]);

        assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/join", token: $b)['status']);
        assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/join", token: $b)['status'], 'idempotent');
        assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/join", token: $d)['status']);

        $r = $c->send('POST', "/api/rooms/{$room['id']}/join", token: $e);
        assertSame(409, $r['status']);
        assertSame('ROOM_FULL', $r['body']['code']);
        assertSame(3, (int) $c->db->fetchOne('SELECT count(*) AS n FROM participation')['n']);
    },

    'LOB-10 prêt : attente → prete à 3 joueurs tous prêts, retour en attente si un joueur arrive ou se désiste' => function (Client $c) use ($statut) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        [$e] = $c->register('Eve');
        $id = $c->createRoom($a)['id'];
        $c->send('POST', "/api/rooms/{$id}/join", token: $b);

        foreach ([$a, $b] as $t) {
            assertSame(200, $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $t)['status']);
        }
        assertSame('attente', $statut($c, $id, $a), '2 joueurs prêts ne suffisent pas');

        $c->send('POST', "/api/rooms/{$id}/join", token: $d);
        $r = $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $d);
        assertSame('prete', $r['body']['statut']);
        assertSame([true, true, true], array_column($r['body']['participants'], 'pret'));

        $c->send('POST', "/api/rooms/{$id}/join", token: $e);
        assertSame('attente', $statut($c, $id, $a), 'un nouveau venu pas encore prêt');
        $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $e);
        assertSame('prete', $statut($c, $id, $a));

        $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => false], $b);
        assertSame('attente', $statut($c, $id, $a));
        assertSame(422, $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => 'oui'], $b)['status']);
    },

    'LOB-11 lancement : hôte seulement (403 NOT_HOST), room prête seulement (409 WRONG_PHASE)' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        $id = $c->createRoom($a)['id'];
        $c->send('POST', "/api/rooms/{$id}/join", token: $b);
        $c->send('POST', "/api/rooms/{$id}/join", token: $d);

        $r = $c->send('POST', "/api/rooms/{$id}/start", token: $a);
        assertSame(409, $r['status'], 'personne n\'est prêt');
        assertSame('WRONG_PHASE', $r['body']['code']);

        foreach ([$a, $b, $d] as $t) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $t);
        }
        $r = $c->send('POST', "/api/rooms/{$id}/start", token: $b);
        assertSame(403, $r['status']);
        assertSame('NOT_HOST', $r['body']['code']);

        $actions = array_column($c->db->fetchAll('SELECT action FROM journal_action ORDER BY id'), 'action');
        assertSame(['room.start', 'room.start'], $actions, 'les deux refus sont journalisés');
    },

    'LOB-12 parcours complet : 3 joueurs créent, rejoignent, se disent prêts et lancent la partie' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        $room = $c->createRoom($a, ['visibilite' => 'privee']);
        $id = $room['id'];

        $c->send('POST', '/api/rooms/join', ['code' => $room['codeInvitation']], $b);
        $c->send('POST', '/api/rooms/join', ['code' => $room['codeInvitation']], $d);
        foreach ([$a, $b, $d] as $t) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $t);
        }

        $r = $c->send('POST', "/api/rooms/{$id}/start", token: $a);
        assertSame(200, $r['status']);
        assertSame(true, $r['body']['changed']);
        assertSame('en_cours', $r['body']['room']['statut']);
        assertSame(3, $r['body']['room']['joueurs']);
        assertSame(1, $r['body']['round']['numero'], 'première manche créée par le moteur (SKO-31)');
        assertSame('pose', $r['body']['round']['statut']);

        [$e] = $c->register('Eve');
        $r = $c->send('POST', '/api/rooms/join', ['code' => $room['codeInvitation']], $e);
        assertSame(409, $r['status']);
        assertSame('ROOM_STARTED', $r['body']['code']);

        $r = $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => false], $b);
        assertSame('WRONG_PHASE', $r['body']['code']);
        assertSame(409, $c->send('POST', "/api/rooms/{$id}/start", token: $a)['status'], 'pas deux lancements');
    },

    'LOB-13 détail : membres seulement (403 NOT_MEMBER), room inconnue → 404' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        $id = $c->createRoom($a)['id'];

        $r = $c->send('GET', "/api/rooms/{$id}", token: $b);
        assertSame(403, $r['status']);
        assertSame('NOT_MEMBER', $r['body']['code']);
        assertSame(403, $c->send('GET', "/api/rooms/{$id}/state", token: $b)['status']);
        assertSame(404, $c->send('GET', '/api/rooms/999', token: $a)['status']);
    },

    'LOB-14 quitter : l\'hôte part, le joueur arrivé le plus tôt devient hôte et reçoit le code' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b, $bId] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        $room = $c->createRoom($a);
        $id = $room['id'];
        $c->send('POST', "/api/rooms/{$id}/join", token: $b);
        $c->send('POST', "/api/rooms/{$id}/join", token: $d);

        assertSame(204, $c->send('POST', "/api/rooms/{$id}/leave", token: $a)['status']);

        $r = $c->send('GET', "/api/rooms/{$id}", token: $b);
        assertSame($bId, $r['body']['hoteId']);
        assertSame($room['codeInvitation'], $r['body']['codeInvitation']);
        assertSame(2, $r['body']['joueurs']);
        assertSame(403, $c->send('GET', "/api/rooms/{$id}", token: $a)['status'], 'Alex n\'est plus membre');
        assertSame(403, $c->send('POST', "/api/rooms/{$id}/leave", token: $a)['status'], 'quitter deux fois');

        // Alex est libre : il peut créer une autre room, ou revenir.
        assertSame(200, $c->send('POST', "/api/rooms/{$id}/join", token: $a)['status']);
        assertSame(3, $c->send('GET', "/api/rooms/{$id}", token: $a)['body']['joueurs']);
    },

    'LOB-15 quitter : une room vide est abandonnée et disparaît du lobby ; une room prête repasse en attente' => function (Client $c) use ($statut) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        [$d] = $c->register('Aatish');
        $seule = $c->createRoom($a)['id'];
        $c->send('POST', "/api/rooms/{$seule}/leave", token: $a);
        assertSame('abandonnee', $c->db->fetchOne('SELECT statut FROM room WHERE id = :id', ['id' => $seule])['statut']);
        assertSame([], $c->send('GET', '/api/rooms', token: $b)['body']['items']);

        $id = $c->createRoom($a)['id'];
        foreach ([$b, $d] as $t) {
            $c->send('POST', "/api/rooms/{$id}/join", token: $t);
        }
        foreach ([$a, $b, $d] as $t) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $t);
        }
        assertSame('prete', $statut($c, $id, $a));
        $c->send('POST', "/api/rooms/{$id}/leave", token: $d);
        assertSame('attente', $statut($c, $id, $a), 'plus que 2 joueurs');
    },

    'LOB-16 état : version, réponse minimale si rien n\'a changé, état complet sinon' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b] = $c->register('Axel');
        $id = $c->createRoom($a)['id'];

        $r = $c->send('GET', "/api/rooms/{$id}/state", token: $a);
        assertSame(200, $r['status']);
        assertSame(true, $r['body']['changed']);
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $r['body']['serverTime']), 'heure serveur à la ms');
        $version = $r['body']['version'];

        $r = $c->send('GET', "/api/rooms/{$id}/state?since={$version}", token: $a);
        assertSame(['changed', 'version', 'serverTime', 'dernierMessageId'], array_keys($r['body']));
        assertSame(false, $r['body']['changed']);
        assertSame($version, $c->send('GET', "/api/rooms/{$id}/state?since={$version}", token: $a)['body']['version'], 'la présence ne change pas la version');

        $c->send('POST', "/api/rooms/{$id}/join", token: $b);
        $r = $c->send('GET', "/api/rooms/{$id}/state?since={$version}", token: $a);
        assertSame(true, $r['body']['changed']);
        assertSame(true, $r['body']['version'] > $version);
        assertSame(2, $r['body']['room']['joueurs']);
        assertSame(422, $c->send('GET', "/api/rooms/{$id}/state?since=-1", token: $a)['status']);
    },

    'LOB-17 présence : un joueur silencieux depuis plus de 60 s apparaît déconnecté' => function (Client $c) {
        [$a] = $c->register('Alex');
        [$b, $bId] = $c->register('Axel');
        $id = $c->createRoom($a)['id'];
        $c->send('POST', "/api/rooms/{$id}/join", token: $b);

        $c->db->execute("UPDATE participation SET vu_a = now() - interval '61 seconds' WHERE joueur_id = :j", ['j' => $bId]);
        $participants = $c->send('GET', "/api/rooms/{$id}/state", token: $a)['body']['room']['participants'];
        assertSame([true, false], array_column($participants, 'connecte'));

        $c->send('GET', "/api/rooms/{$id}/state", token: $b);
        $participants = $c->send('GET', "/api/rooms/{$id}", token: $a)['body']['participants'];
        assertSame([true, true], array_column($participants, 'connecte'), 'retour après un appel à /state');
    },

    'LOB-18 suppression du compte refusée tant que le joueur est dans une room (409 IN_GAME)' => function (Client $c) {
        [$a] = $c->register('Alex');
        $id = $c->createRoom($a)['id'];
        assertSame(409, $c->send('DELETE', '/api/me', token: $a)['status']);

        $c->send('POST', "/api/rooms/{$id}/leave", token: $a);
        assertSame(204, $c->send('DELETE', '/api/me', token: $a)['status']);
    },
    'LOB-19 concurrence : 6 joueurs veulent les 2 dernières places en même temps → 2 entrent, 4 reçoivent 409 ROOM_FULL' => function (Client $c) {
        [$alex] = $c->register('Alex');
        [$axel] = $c->register('Axel');
        $room = $c->createRoom($alex, ['maxJoueurs' => 4]);
        assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/join", token: $axel)['status']);
        $candidats = [];
        foreach (['Bea', 'Chloe', 'Dan', 'Eve', 'Fred', 'Gus'] as $pseudo) {
            $candidats[] = $c->register($pseudo)[0];
        }

        // Une autre connexion tient le verrou de la room : les 6 requêtes vont s'empiler derrière.
        $autre = new Framework\Database\Database(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME') . '_test'),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD'),
        );
        $autre->pdo()->beginTransaction();
        $autre->fetchOne('SELECT id FROM room WHERE id = :id FOR UPDATE', ['id' => $room['id']]);

        // 6 vrais processus PHP, chacun avec sa connexion PostgreSQL, comme 6 navigateurs.
        $enfants = [];
        foreach ($candidats as $jeton) {
            $commande = [PHP_BINARY, __DIR__ . '/requete-enfant.php', 'POST', "/api/rooms/{$room['id']}/join", 'null', $jeton];
            $enfants[] = [proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes), $tubes];
        }

        // On attend que les 6 soient réellement bloqués sur le verrou (5 s au plus).
        $bloquees = 0;
        for ($i = 0; $i < 50 && $bloquees < 6; $i++) {
            usleep(100_000);
            $bloquees = (int) $c->db->fetchOne(
                "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
            )['n'];
        }
        assertSame(6, $bloquees, 'les 6 demandes attendent le verrou de la room');
        $autre->pdo()->commit(); // on relâche : elles passent une par une

        $statuts = [];
        foreach ($enfants as [$enfant, $tubes]) {
            $r = json_decode((string) stream_get_contents($tubes[1]), true);
            proc_close($enfant);
            $statuts[] = $r['status'] . ' ' . ($r['body']['code'] ?? '');
        }
        sort($statuts);
        assertSame(['200 ', '200 ', '409 ROOM_FULL', '409 ROOM_FULL', '409 ROOM_FULL', '409 ROOM_FULL'], $statuts);
        assertSame(4, (int) $c->db->fetchOne('SELECT count(*) AS n FROM participation WHERE room_id = :r', ['r' => $room['id']])['n'], 'jamais plus de 4 joueurs');
    },
];
