<?php

declare(strict_types=1);

use Game\App;

/** Chat de partie : accès, filtrage, débit, synchronisation et RGPD. */

/** Room d'Alex rejointe par Axel. Renvoie [id de room, jeton d'Alex, jeton d'Axel, id d'Axel]. */
$room = static function (Client $c): array {
    [$alex] = $c->register('Alex');
    [$axel, $axelId] = $c->register('Axel');
    $id = $c->createRoom($alex)['id'];
    assertSame(200, $c->send('POST', "/api/rooms/{$id}/join", token: $axel)['status']);

    return [$id, $alex, $axel, $axelId];
};
$ecrire = static fn (Client $c, int $id, string $token, mixed $texte): array => $c->send('POST', "/api/rooms/{$id}/messages", ['texte' => $texte], $token);
$textes = static fn (array $r): array => array_column($r['body']['items'], 'texte');

return [
    'CHAT-01 envoyer puis lire : 201, message complet, ordre d\'envoi, « after » ne donne que la suite' => function (Client $c) use ($room, $ecrire, $textes) {
        [$id, $alex, $axel, $axelId] = $room($c);

        $r = $ecrire($c, $id, $axel, 'Salut !');
        assertSame(201, $r['status']);
        assertSame(['id', 'auteur', 'texte', 'creeAt'], array_keys($r['body']));
        $avatar = $c->send('GET', '/api/me', token: $axel)['body']['avatar'];
        assertSame(['id' => $axelId, 'pseudo' => 'Axel', 'avatar' => $avatar], $r['body']['auteur']);
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?Z$/', $r['body']['creeAt']), $r['body']['creeAt']);
        $ecrire($c, $id, $alex, 'Ça va ?');

        assertSame(['Salut !', 'Ça va ?'], $textes($c->send('GET', "/api/rooms/{$id}/messages", token: $alex)));
        assertSame(['Ça va ?'], $textes($c->send('GET', "/api/rooms/{$id}/messages?after={$r['body']['id']}", token: $alex)));
        assertSame(422, $c->send('GET', "/api/rooms/{$id}/messages?after=abc", token: $alex)['status']);
    },

    'CHAT-02 réservé aux membres : 401 sans jeton, 403 pour un étranger ou un joueur parti, 404 room inconnue' => function (Client $c) use ($room, $ecrire) {
        [$id, $alex, $axel] = $room($c);
        [$eve] = $c->register('Eve');
        $c->send('POST', "/api/rooms/{$id}/leave", token: $axel);

        assertSame(401, $c->send('GET', "/api/rooms/{$id}/messages")['status']);
        foreach ([$eve, $axel] as $token) {
            assertSame('NOT_MEMBER', $c->send('GET', "/api/rooms/{$id}/messages", token: $token)['body']['code']);
            assertSame(403, $ecrire($c, $id, $token, 'coucou')['status']);
        }
        assertSame(404, $ecrire($c, 9999, $alex, 'coucou')['status']);
        assertSame(0, $c->db->fetchOne('SELECT count(*) AS n FROM message')['n']);
    },

    'CHAT-03 message vide, invisible, trop long ou pas un texte → 422 INVALID_MESSAGE, journalisé sans le texte' => function (Client $c) use ($room, $ecrire) {
        [$id, $alex, $axel] = $room($c);
        // Deux joueurs, pour rester sous la limite de débit.
        $refus = [[$alex, ''], [$alex, " \n\t "], [$alex, "\u{00A0}\u{200B}"], [$axel, str_repeat('é', 281)], [$axel, 42], [$axel, null]];
        foreach ($refus as [$token, $texte]) {
            $r = $ecrire($c, $id, $token, $texte);
            assertSame([422, 'INVALID_MESSAGE'], [$r['status'], $r['body']['code']], json_encode($texte));
        }

        $log = $c->db->fetchAll('SELECT action, motif FROM journal_action ORDER BY id');
        assertSame(6, count($log));
        assertSame(['action' => 'chat.send', 'motif' => 'INVALID_MESSAGE : Le message dépasse 280 caractères'], $log[3]);
    },

    'CHAT-04 nettoyage : 280 caractères accentués acceptés, espaces et retours à la ligne réduits, émoji intact' => function (Client $c) use ($room, $ecrire) {
        [$id, $alex] = $room($c);
        assertSame(201, $ecrire($c, $id, $alex, '  ' . str_repeat('é', 280) . '  ')['status']);
        assertSame('a b c', $ecrire($c, $id, $alex, "\n a \r\n\n\n b\0\t c ")['body']['texte']);
        assertSame('👩‍💻 ok', $ecrire($c, $id, $alex, '👩‍💻 ok')['body']['texte']);
    },

    'CHAT-05 XSS et injection SQL : le texte est stocké et renvoyé tel quel, en JSON, sans être exécuté' => function (Client $c) use ($room, $ecrire, $textes) {
        [$id, $alex] = $room($c);
        $pieges = ['<script>alert("xss")</script>', "'); DROP TABLE message; --"];
        foreach ($pieges as $piege) {
            assertSame($piege, $ecrire($c, $id, $alex, $piege)['body']['texte']);
        }
        $r = $c->send('GET', "/api/rooms/{$id}/messages", token: $alex);
        assertSame($pieges, $textes($r));
        assertSame(true, str_starts_with(array_change_key_case($r['headers'])['content-type'], 'application/json'));
    },

    'CHAT-06 débit : 429 au-delà de la limite, comptée par joueur et pas par IP' => function (Client $c) use ($room, $ecrire) {
        [$id, $alex, $axel] = $room($c);
        for ($i = 1; $i <= App::CHAT_LIMIT; $i++) {
            assertSame(201, $ecrire($c, $id, $alex, "message {$i}")['status']);
        }
        $r = $ecrire($c, $id, $alex, 'un de trop');
        assertSame([429, 'TOO_MANY_REQUESTS'], [$r['status'], $r['body']['code']]);
        assertSame(true, $r['body']['details']['retry_after'] >= 1);
        // Même IP, autre joueur : il n'est pas bloqué par le bavardage d'Alex.
        assertSame(201, $ecrire($c, $id, $axel, 'moi je peux')['status']);
    },

    'CHAT-07 synchronisation : dernierMessageId avance, la version de la room ne bouge pas' => function (Client $c) use ($room, $ecrire) {
        [$id, $alex, $axel] = $room($c);
        $avant = $c->send('GET', "/api/rooms/{$id}/state", token: $alex)['body'];
        assertSame(0, $avant['dernierMessageId']);

        $messageId = $ecrire($c, $id, $axel, 'Salut !')['body']['id'];
        $apres = $c->send('GET', "/api/rooms/{$id}/state?since={$avant['version']}", token: $alex)['body'];
        assertSame(false, $apres['changed'], 'pas de renvoi de tout l\'état pour un message');
        assertSame($messageId, $apres['dernierMessageId']);
    },

    'CHAT-08 chaque room a son chat ; à l\'ouverture on reçoit les 100 derniers messages' => function (Client $c) use ($room, $ecrire, $textes) {
        [$id, $alex, , $axelId] = $room($c);
        [$eve] = $c->register('Eve');
        $autre = $c->createRoom($eve)['id'];
        $ecrire($c, $autre, $eve, 'secret');
        // Insertion directe : par l'API, la limite de débit bloquerait.
        $c->db->execute("INSERT INTO message (room_id, auteur_id, texte) SELECT :room, :auteur, 'm' || n FROM generate_series(1, 105) n", ['room' => $id, 'auteur' => $axelId]);

        $recus = $textes($c->send('GET', "/api/rooms/{$id}/messages", token: $alex));
        assertSame([100, 'm6', 'm105'], [count($recus), $recus[0], $recus[99]]);
        $recus = $textes($c->send('GET', "/api/rooms/{$id}/messages?after=0", token: $alex));
        assertSame([100, 'm1', 'm100'], [count($recus), $recus[0], $recus[99]]);
    },

    'CHAT-09 RGPD : un message de plus de 30 jours n\'est plus lisible, puis est effacé à l\'envoi suivant' => function (Client $c) use ($room, $ecrire, $textes) {
        [$id, $alex] = $room($c);
        $ecrire($c, $id, $alex, 'vieux');
        $c->db->execute("UPDATE message SET cree_a = now() - interval '31 days'");
        assertSame([], $textes($c->send('GET', "/api/rooms/{$id}/messages", token: $alex)));

        $ecrire($c, $id, $alex, 'neuf');
        assertSame([['texte' => 'neuf']], $c->db->fetchAll('SELECT texte FROM message'));
    },

    'CHAT-10 RGPD : supprimer son compte efface ses messages, pas ceux des autres' => function (Client $c) use ($room, $ecrire, $textes) {
        [$id, $alex, $axel] = $room($c);
        $ecrire($c, $id, $axel, 'mon adresse est…');
        $ecrire($c, $id, $alex, 'ne la donne pas ici');
        $c->send('POST', "/api/rooms/{$id}/leave", token: $axel);
        assertSame(204, $c->send('DELETE', '/api/me', token: $axel)['status']);

        assertSame(['ne la donne pas ici'], $textes($c->send('GET', "/api/rooms/{$id}/messages", token: $alex)));
    },

    'CHAT-11 la base refuse seule le message d\'un joueur qui n\'a jamais rejoint la room' => function (Client $c) use ($room) {
        [$id] = $room($c);
        [, $eveId] = $c->register('Eve');
        $refuse = false;
        try {
            $c->db->execute("INSERT INTO message (room_id, auteur_id, texte) VALUES (:r, :a, 'x')", ['r' => $id, 'a' => $eveId]);
        } catch (PDOException $e) {
            $refuse = str_contains($e->getMessage(), 'message_auteur_dans_room');
        }
        assertSame(true, $refuse);
    },
];
