<?php

declare(strict_types=1);

/** SKO-44 et SKO-45 : historique des parties et classement général. */

/**
 * Partie terminée écrite directement en base (plus rapide que de la jouer).
 * $scores : id du joueur => nombre de manches gagnées (1 point chacune). $ilYA : fin de partie, en minutes.
 */
$terminee = static function (Client $c, array $scores, int $ilYA = 0, string $statut = 'terminee'): int {
    static $n = 0;
    $db = $c->db;
    $room = (int) $db->fetchOne(
        "INSERT INTO room (code, nom, statut, cree_a, terminee_a)
         VALUES (:code, :nom, :statut, now() - interval '1 day', now() - make_interval(mins => :m)) RETURNING id",
        ['code' => sprintf('T%05d', ++$n), 'nom' => "Partie {$n}", 'statut' => $statut, 'm' => $ilYA],
    )['id'];
    $parts = [];
    foreach (array_keys($scores) as $j) {
        $parts[$j] = $db->fetchOne(
            "INSERT INTO participation (room_id, joueur_id, rejoint_a) VALUES (:r, :j, now() - interval '1 day') RETURNING id",
            ['r' => $room, 'j' => $j],
        )['id'];
    }
    $numero = 0;
    foreach ($scores as $j => $victoires) {
        for ($i = 0; $i < $victoires; $i++) {
            $numero++;
            $carte = $db->fetchOne("INSERT INTO carte (room_id, couleur, texte, nb_trous) VALUES (:r, 'noire', :t, 1) RETURNING id", ['r' => $room, 't' => "Carte {$numero} ____"])['id'];
            $manche = $db->fetchOne(
                "INSERT INTO manche (room_id, numero, statut, carte_noire_id, juge_id, cree_a)
                 VALUES (:r, :n, 'terminee', :c, :j, now() - interval '12 hours') RETURNING id",
                ['r' => $room, 'n' => $numero, 'c' => $carte, 'j' => reset($parts)],
            )['id'];
            $db->execute("INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, 'victoire', 1)", ['p' => $parts[$j], 'm' => $manche]);
        }
    }

    return $room;
};

$historique = static fn (Client $c, string $token, string $q = ''): array => $c->send('GET', "/api/me/history{$q}", token: $token);
$general = static fn (Client $c, string $token, string $q = ''): array => $c->send('GET', "/api/leaderboard{$q}", token: $token);

return [
    'HIS-01 sans jeton → 401 sur les deux routes' => function (Client $c) {
        assertSame(401, $c->send('GET', '/api/me/history')['status']);
        assertSame(401, $c->send('GET', '/api/leaderboard')['status']);
    },

    'HIS-02 aucune partie : listes vides, total 0' => function (Client $c) use ($historique, $general) {
        [$token] = $c->register('Alex');
        $vide = ['items' => [], 'page' => 1, 'total' => 0];
        assertSame($vide, $historique($c, $token)['body']);
        assertSame($vide, $general($c, $token)['body']);
    },

    'HIS-03 une partie : date, joueurs, scores, rang, et vainqueur au rang 1' => function (Client $c) use ($terminee, $historique) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');
        $room = $terminee($c, [$alex => 1, $axel => 2, $aatish => 0]);

        $r = $historique($c, $token);
        assertSame(200, $r['status']);
        $partie = $r['body']['items'][0];
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $partie['termineeAt']), 'date ISO 8601 UTC');
        assertSame(true, abs(strtotime($partie['termineeAt']) - time()) < 10, 'heure UTC juste');
        unset($partie['termineeAt'], $partie['nom']);
        assertSame([
            'roomId' => $room, 'mode' => 'collectif', 'rang' => 2, 'score' => 1, 'joueurs' => 3,
            'classement' => [
                ['rang' => 1, 'joueur' => ['id' => $axel, 'pseudo' => 'Axel'], 'score' => 2],
                ['rang' => 2, 'joueur' => ['id' => $alex, 'pseudo' => 'Alex'], 'score' => 1],
                ['rang' => 3, 'joueur' => ['id' => $aatish, 'pseudo' => 'Aatish'], 'score' => 0],
            ],
        ], $partie);
    },

    'HIS-04 un compte supprimé reste dans l\'historique des autres (« Joueur supprimé »)' => function (Client $c) use ($terminee, $historique) {
        [$token, $alex] = $c->register('Alex');
        [$axelToken, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');
        $terminee($c, [$alex => 0, $axel => 2, $aatish => 1]);
        assertSame(204, $c->send('DELETE', '/api/me', token: $axelToken)['status']);

        $partie = $historique($c, $token)['body']['items'][0];
        assertSame(['Joueur supprimé', 'Aatish', 'Alex'], array_column(array_column($partie['classement'], 'joueur'), 'pseudo'));
        assertSame(false, str_contains(json_encode($partie), 'Axel'), 'l\'ancien pseudo n\'apparaît plus');
    },

    'HIS-05 seulement mes parties terminées : ni celles des autres, ni les abandonnées' => function (Client $c) use ($terminee, $historique) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');
        $mienne = $terminee($c, [$alex => 1, $axel => 0]);
        $terminee($c, [$axel => 1, $aatish => 0]);
        $terminee($c, [$alex => 1, $axel => 0], statut: 'abandonnee');

        $r = $historique($c, $token)['body'];
        assertSame([$mienne], array_column($r['items'], 'roomId'));
        assertSame(1, $r['total']);
    },

    'HIS-06 pagination : 20 par page, de la plus récente à la plus ancienne, sans doublon ; page invalide → 422' => function (Client $c) use ($terminee, $historique, $general) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        $ids = [];
        for ($i = 0; $i < 23; $i++) {
            $ids[] = $terminee($c, [$alex => 1, $axel => 0], ilYA: $i); // $i minutes : la 1re est la plus récente
        }

        $p1 = $historique($c, $token)['body'];
        $p2 = $historique($c, $token, '?page=2')['body'];
        assertSame([20, 3, 23, 2], [count($p1['items']), count($p2['items']), $p1['total'], $p2['page']]);
        assertSame($ids, [...array_column($p1['items'], 'roomId'), ...array_column($p2['items'], 'roomId')]);
        assertSame([[], 23], [$historique($c, $token, '?page=3')['body']['items'], $historique($c, $token, '?page=3')['body']['total']], 'après la dernière page');

        assertSame(1, $historique($c, $token, '?page=')['body']['page'], 'page vide = page 1');
        foreach (['0', '-1', 'abc', '1.5', '99999999999999999999'] as $page) {
            assertSame(422, $historique($c, $token, "?page={$page}")['status'], "history page={$page}");
            assertSame(422, $general($c, $token, "?page={$page}")['status'], "leaderboard page={$page}");
        }
    },

    'HIS-07 vraie partie jouée par l\'API : parti ou absent avant le lancement → pas dans l\'historique ; parti après → dedans' => function (Client $c) use ($historique, $general) {
        $j = [];
        foreach (['Alex', 'Axel', 'Aatish', 'Eve', 'Parti', 'Absent'] as $pseudo) {
            [$token, $id] = $c->register($pseudo);
            $j[$pseudo] = ['token' => $token, 'id' => $id];
        }
        $room = $c->createRoom($j['Alex']['token'], ['finValeur' => 1])['id'];
        foreach (['Axel', 'Aatish', 'Eve', 'Parti', 'Absent'] as $pseudo) {
            $c->send('POST', "/api/rooms/{$room}/join", token: $j[$pseudo]['token']);
        }
        $c->send('POST', "/api/rooms/{$room}/leave", token: $j['Parti']['token']);
        foreach (['Alex', 'Axel', 'Aatish', 'Eve'] as $pseudo) {
            $c->send('PUT', "/api/rooms/{$room}/ready", ['pret' => true], $j[$pseudo]['token']);
        }
        // Absent n'a plus donné signe de vie depuis 2 minutes : le lancement le retire.
        $c->db->execute("UPDATE participation SET vu_a = now() - interval '2 minutes' WHERE joueur_id = :j", ['j' => $j['Absent']['id']]);
        assertSame(200, $c->send('POST', "/api/rooms/{$room}/start", token: $j['Alex']['token'])['status']);

        // Eve quitte pendant la manche 1. Alex est le juge, Axel et Aatish posent.
        assertSame(204, $c->send('POST', "/api/rooms/{$room}/leave", token: $j['Eve']['token'])['status']);
        $expirer = static fn () => $c->db->execute(
            "UPDATE manche SET echeance_a = clock_timestamp() - interval '1 second'
             WHERE room_id = :r AND statut NOT IN ('terminee', 'annulee')", ['r' => $room]);
        $etat = static fn () => $c->send('GET', "/api/rooms/{$room}/state", token: $j['Alex']['token'])['body'];
        $round = $etat()['round'];
        foreach (['Axel', 'Aatish'] as $pseudo) {
            $main = array_column($c->send('GET', "/api/rooms/{$room}/hand", token: $j[$pseudo]['token'])['body']['cartes'], 'id');
            $r = $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/answers", ['cartes' => array_slice($main, 0, $round['carteNoire']['nbTrous'])], $j[$pseudo]['token']);
            assertSame(201, $r['status'], json_encode($r['body']));
        }
        if ($etat()['round']['statut'] === 'pose') {
            $expirer();
            $etat();
        }
        $choix = (int) $c->db->fetchOne(
            'SELECT r.id FROM reponse r JOIN participation p ON p.id = r.participation_id WHERE r.manche_id = :m AND p.joueur_id = :j',
            ['m' => $round['id'], 'j' => $j['Axel']['id']],
        )['id'];
        $r = $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/votes", ['propositionId' => $choix], $j['Alex']['token']);
        assertSame(201, $r['status'], json_encode($r['body']));
        assertSame(0, $historique($c, $j['Axel']['token'])['body']['total'], 'partie pas encore finie');
        $expirer();
        assertSame('terminee', $etat()['room']['statut']);

        foreach (['Alex' => 1, 'Axel' => 1, 'Aatish' => 1, 'Eve' => 1, 'Parti' => 0, 'Absent' => 0] as $pseudo => $attendu) {
            assertSame($attendu, $historique($c, $j[$pseudo]['token'])['body']['total'], "historique de {$pseudo}");
            assertSame($attendu, $c->send('GET', '/api/me', token: $j[$pseudo]['token'])['body']['stats']['parties'], "profil de {$pseudo}");
        }
        $partie = $historique($c, $j['Alex']['token'])['body']['items'][0];
        assertSame(4, $partie['joueurs']);
        assertSame('Axel', $partie['classement'][0]['joueur']['pseudo'], 'vainqueur');

        // Critère de fin de SKO-45 : le classement général est à jour dès la fin de la partie.
        $r = $general($c, $j['Alex']['token'])['body'];
        assertSame(4, $r['total']);
        assertSame(['Axel', 1, 1], [$r['items'][0]['joueur']['pseudo'], $r['items'][0]['victoires'], $r['items'][0]['parties']]);
    },

    'CLG-01 classement : victoires d\'abord, points ensuite' => function (Client $c) use ($terminee, $general) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');
        $terminee($c, [$alex => 1, $axel => 0, $aatish => 0]);
        $terminee($c, [$alex => 1, $axel => 0]);
        $terminee($c, [$axel => 5, $aatish => 4]);

        // Axel a plus de points (5) qu'Alex (2), mais moins de victoires : il passe derrière.
        assertSame([
            ['rang' => 1, 'joueur' => ['id' => $alex, 'pseudo' => 'Alex'], 'victoires' => 2, 'parties' => 2, 'points' => 2],
            ['rang' => 2, 'joueur' => ['id' => $axel, 'pseudo' => 'Axel'], 'victoires' => 1, 'parties' => 3, 'points' => 5],
            ['rang' => 3, 'joueur' => ['id' => $aatish, 'pseudo' => 'Aatish'], 'victoires' => 0, 'parties' => 2, 'points' => 4],
        ], $general($c, $token)['body']['items']);
    },

    'CLG-02 victoire partagée : comptée pour les deux, même rang, et le suivant saute un rang' => function (Client $c) use ($terminee, $general) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');
        $terminee($c, [$alex => 2, $axel => 2, $aatish => 1]);

        $items = $general($c, $token)['body']['items'];
        assertSame([1, 1, 3], array_column($items, 'rang'));
        assertSame([1, 1, 0], array_column($items, 'victoires'));
    },

    'CLG-03 un compte supprimé sort du classement, et les rangs se resserrent' => function (Client $c) use ($terminee, $general) {
        [$token, $alex] = $c->register('Alex');
        [$axelToken, $axel] = $c->register('Axel');
        $terminee($c, [$alex => 1, $axel => 2]);
        $c->send('DELETE', '/api/me', token: $axelToken);

        $r = $general($c, $token)['body'];
        assertSame(1, $r['total']);
        assertSame([[1, 'Alex', 0]], array_map(static fn ($l) => [$l['rang'], $l['joueur']['pseudo'], $l['victoires']], $r['items']), 'premier, mais toujours 0 victoire');
    },

    'CLG-04 une partie abandonnée ne compte ni en victoires ni en points' => function (Client $c) use ($terminee, $general) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        $terminee($c, [$alex => 3, $axel => 0], statut: 'abandonnee');
        assertSame(0, $general($c, $token)['body']['total']);
    },

    'CLG-05 pagination : le rang continue sur la page 2, sans doublon entre joueurs à égalité' => function (Client $c) use ($terminee, $general) {
        [$token, $alex] = $c->register('Alex');
        $scores = [$alex => 1];
        for ($i = 1; $i <= 22; $i++) {
            $scores[(int) $c->db->fetchOne("INSERT INTO joueur (pseudo, type_compte) VALUES (:p, 'invite') RETURNING id", ['p' => sprintf('invite_%02d', $i)])['id']] = 0;
        }
        $terminee($c, $scores);

        $p1 = $general($c, $token)['body'];
        $p2 = $general($c, $token, '?page=2')['body'];
        assertSame([20, 3, 23], [count($p1['items']), count($p2['items']), $p2['total']]);
        assertSame([2, 2, 2], array_column($p2['items'], 'rang'), 'tous à égalité derrière Alex');
        $ids = array_column(array_column([...$p1['items'], ...$p2['items']], 'joueur'), 'id');
        assertSame(23, count(array_unique($ids)));
    },
];
