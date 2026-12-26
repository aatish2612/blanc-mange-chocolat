<?php

declare(strict_types=1);

use Game\App;

/** SKO-29 : inscription, connexion, invité, déconnexion, profil. Codes d'erreur de docs/openapi.yaml. */
/**
 * Partie terminée de 2 manches entre 3 joueurs, juge = $juge : $gagnant gagne les deux manches,
 * $bonus prend un bonus de rapidité. Renvoie l'id de la room.
 */
$partieTerminee = static function (Client $c, int $gagnant, int $bonus, int $juge): int {
    $db = $c->db;
    $room = $db->fetchOne("INSERT INTO room (code, nom, statut, terminee_a) VALUES ('ABC123', 'Test', 'terminee', now()) RETURNING id")['id'];
    $part = [];
    foreach ([$gagnant, $bonus, $juge] as $j) {
        $part[$j] = $db->fetchOne('INSERT INTO participation (room_id, joueur_id) VALUES (:r, :j) RETURNING id', ['r' => $room, 'j' => $j])['id'];
    }
    foreach ([1, 2] as $n) {
        $carte = $db->fetchOne("INSERT INTO carte (room_id, couleur, texte, nb_trous) VALUES (:r, 'noire', :t, 1) RETURNING id", ['r' => $room, 't' => "Carte {$n} ____"])['id'];
        $manche = $db->fetchOne("INSERT INTO manche (room_id, numero, statut, carte_noire_id, juge_id) VALUES (:r, :n, 'terminee', :c, :j) RETURNING id", ['r' => $room, 'n' => $n, 'c' => $carte, 'j' => $part[$juge]])['id'];
        $db->execute("INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, 'victoire', 1)", ['p' => $part[$gagnant], 'm' => $manche]);
    }
    $db->execute("INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, 'bonus_rapidite', 2)", ['p' => $part[$bonus], 'm' => $manche]);

    return (int) $room;
};

return [
    'CPT-01 inscription : 201, jeton et joueur, sans mot de passe dans la réponse' => function (Client $c) {
        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Alex_91', 'password' => 'motdepasse-solide']);

        assertSame(201, $r['status']);
        assertSame(1, preg_match('/^[0-9a-f]{64}$/', $r['body']['token']), 'jeton de 64 caractères hexadécimaux');
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $r['body']['expiresAt']), 'date ISO 8601 UTC');
        assertSame(['id' => 1, 'pseudo' => 'Alex_91', 'invite' => false], $r['body']['joueur']);
        assertSame(false, str_contains(json_encode($r['body']), 'motdepasse'), 'le mot de passe ne revient jamais');
    },

    'CPT-02 inscription : mot de passe haché (bcrypt) et jeton stocké en SHA-256 seulement' => function (Client $c) {
        [$token] = $c->register('Alex');

        $hash = $c->db->fetchOne('SELECT mot_de_passe_hash FROM joueur')['mot_de_passe_hash'];
        assertSame(true, str_starts_with($hash, '$2y$'), 'hachage bcrypt');
        assertSame(true, password_verify('motdepasse-solide', $hash));
        assertSame(hash('sha256', $token), $c->db->fetchOne('SELECT jeton_hash FROM session')['jeton_hash']);
    },

    'CPT-03 inscription : pseudo déjà pris, même avec une autre casse → 409 IDENTIFIER_TAKEN' => function (Client $c) {
        $c->register('Alex');
        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'ALEX', 'password' => 'autre-mot-de-passe']);

        assertSame(409, $r['status']);
        assertSame('IDENTIFIER_TAKEN', $r['body']['code']);
    },

    'CPT-04 inscription : pseudo trop court, caractères interdits, mot de passe trop court → 422 par champ' => function (Client $c) {
        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Al', 'password' => 'x']);
        assertSame(422, $r['status']);
        assertSame('VALIDATION_FAILED', $r['body']['code']);
        assertSame(['pseudo'], array_keys($r['body']['details']['fields']), 'le pseudo est vérifié en premier');

        $r = $c->send('POST', '/api/auth/register', ['pseudo' => '<script>', 'password' => 'motdepasse-solide']);
        assertSame(422, $r['status'], 'caractères interdits');

        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Alex', 'password' => 'court']);
        assertSame(422, $r['status']);
        assertSame(['password'], array_keys($r['body']['details']['fields']));

        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Alex', 'password' => str_repeat('a', 73)]);
        assertSame(422, $r['status'], 'plus de 72 octets : refusé plutôt que tronqué par bcrypt');
        assertSame(0, (int) $c->db->fetchOne('SELECT count(*) AS n FROM joueur')['n'], 'aucun compte créé');
    },

    'CPT-05 inscription : champ inattendu ignoré (pas de « type_compte » injecté)' => function (Client $c) {
        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Alex', 'password' => 'motdepasse-solide', 'type_compte' => 'admin']);

        assertSame(201, $r['status']);
        assertSame('compte', $c->db->fetchOne('SELECT type_compte FROM joueur')['type_compte']);
    },

    'CPT-06 corps mal formé → 400 INVALID_JSON, mauvais Content-Type → 415' => function (Client $c) {
        $kernel = (new ReflectionProperty(Client::class, 'kernel'))->getValue($c);
        $send = static fn (array $headers, string $body) => $kernel->handle(new Framework\Http\Request(
            'POST', '/api/auth/register', headers: $headers, body: $body, ip: '203.0.113.10',
        ));

        $r = $send(['content-type' => 'application/json'], '{"pseudo": ');
        assertSame(400, $r->status);
        assertSame('INVALID_JSON', json_decode($r->body, true)['code']);

        $r = $send(['content-type' => 'text/plain'], 'pseudo=Alex');
        assertSame(415, $r->status);
    },

    'CPT-07 connexion : bons identifiants → 200, pseudo insensible à la casse' => function (Client $c) {
        [, $id] = $c->register('Alex');
        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'alex', 'password' => 'motdepasse-solide']);

        assertSame(200, $r['status']);
        assertSame($id, $r['body']['joueur']['id']);
        assertSame(2, (int) $c->db->fetchOne('SELECT count(*) AS n FROM session')['n'], 'une session par appareil');
    },

    'CPT-08 connexion : mauvais mot de passe et pseudo inconnu → même 401, même message' => function (Client $c) {
        $c->register('Alex');
        $faux = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'mauvais-mot-de-passe']);
        $inconnu = $c->send('POST', '/api/auth/login', ['pseudo' => 'Personne', 'password' => 'motdepasse-solide']);

        assertSame(401, $faux['status']);
        assertSame('INVALID_CREDENTIALS', $faux['body']['code']);
        assertSame($faux['body'], $inconnu['body'], 'impossible de savoir si le pseudo existe');
    },

    'CPT-09 connexion : un invité ne peut pas se connecter par mot de passe' => function (Client $c) {
        $c->send('POST', '/api/auth/guest', ['pseudo' => 'Visiteur']);
        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Visiteur', 'password' => '']);
        assertSame(422, $r['status'], 'mot de passe vide : obligatoire');

        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Visiteur', 'password' => 'nimportequoi']);
        assertSame(401, $r['status']);
    },

    'CPT-10 connexion : limitée à ' . App::LOGIN_LIMIT . ' essais par minute et par IP → 429 + Retry-After' => function (Client $c) {
        for ($i = 0; $i < App::LOGIN_LIMIT; $i++) {
            $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'essai-' . $i]);
            assertSame(401, $r['status'], "essai {$i}");
        }

        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'encore-un']);
        assertSame(429, $r['status']);
        assertSame('TOO_MANY_REQUESTS', $r['body']['code']);
        assertSame(true, (int) $r['headers']['Retry-After'] >= 1);

        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'x'], ip: '198.51.100.7');
        assertSame(401, $r['status'], 'une autre IP n\'est pas bloquée');
    },

    'CPT-11 invité : 201, invite = true, aucun mot de passe en base' => function (Client $c) {
        $r = $c->send('POST', '/api/auth/guest', ['pseudo' => 'Visiteur']);

        assertSame(201, $r['status']);
        assertSame(true, $r['body']['joueur']['invite']);
        assertSame(null, $c->db->fetchOne('SELECT mot_de_passe_hash FROM joueur')['mot_de_passe_hash']);

        $r = $c->send('POST', '/api/auth/guest', ['pseudo' => 'visiteur']);
        assertSame(409, $r['status'], 'les invités partagent les pseudos des comptes');
    },

    'CPT-12 déconnexion : 204, puis le jeton est refusé (401)' => function (Client $c) {
        [$token] = $c->register('Alex');

        $r = $c->send('POST', '/api/auth/logout', token: $token);
        assertSame(204, $r['status']);
        assertSame(null, $r['body']);

        $r = $c->send('GET', '/api/me', token: $token);
        assertSame(401, $r['status']);
        assertSame('UNAUTHENTICATED', $r['body']['code']);
    },

    'CPT-13 déconnexion : ne ferme que la session en cours (autres appareils gardés)' => function (Client $c) {
        [$pc] = $c->register('Alex');
        $mobile = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'motdepasse-solide'])['body']['token'];

        $c->send('POST', '/api/auth/logout', token: $pc);
        assertSame(200, $c->send('GET', '/api/me', token: $mobile)['status']);
    },

    'CPT-14 routes protégées : sans jeton, jeton inventé ou expiré → 401 + WWW-Authenticate' => function (Client $c) {
        [$token] = $c->register('Alex');

        $r = $c->send('GET', '/api/me');
        assertSame(401, $r['status']);
        assertSame('Bearer', $r['headers']['WWW-Authenticate']);

        assertSame(401, $c->send('GET', '/api/me', token: str_repeat('a', 64))['status'], 'jeton inventé');
        assertSame(401, $c->send('POST', '/api/auth/logout', token: 'pas-un-jeton')['status']);

        $c->db->execute("UPDATE session SET cree_a = now() - interval '9 hours', expire_a = now() - interval '1 hour'");
        assertSame(401, $c->send('GET', '/api/me', token: $token)['status'], 'jeton expiré');
    },

    'CPT-15 profil : GET /api/me renvoie le joueur et ses statistiques' => function (Client $c) {
        [$token, $id] = $c->register('Alex');

        $r = $c->send('GET', '/api/me', token: $token);
        assertSame(200, $r['status']);
        assertSame([
            'id' => $id,
            'pseudo' => 'Alex',
            'invite' => false,
            'stats' => ['parties' => 0, 'victoires' => 0, 'points' => 0, 'manchesGagnees' => 0],
        ], $r['body']);
    },

    'CPT-16 profil : statistiques calculées depuis une partie terminée' => function (Client $c) {
        [$token, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [, $aatish] = $c->register('Aatish');

        // Une partie terminée de 2 manches : Alex gagne les deux, Axel prend un bonus.
        $db = $c->db;
        $room = $db->fetchOne("INSERT INTO room (code, nom, statut, terminee_a) VALUES ('ABC123', 'Test', 'terminee', now()) RETURNING id")['id'];
        $part = [];
        foreach ([$alex, $axel, $aatish] as $j) {
            $part[$j] = $db->fetchOne('INSERT INTO participation (room_id, joueur_id) VALUES (:r, :j) RETURNING id', ['r' => $room, 'j' => $j])['id'];
        }
        foreach ([1, 2] as $n) {
            $carte = $db->fetchOne("INSERT INTO carte (room_id, couleur, texte, nb_trous) VALUES (:r, 'noire', :t, 1) RETURNING id", ['r' => $room, 't' => "Carte {$n} ____"])['id'];
            $manche = $db->fetchOne("INSERT INTO manche (room_id, numero, statut, carte_noire_id, juge_id) VALUES (:r, :n, 'terminee', :c, :j) RETURNING id", ['r' => $room, 'n' => $n, 'c' => $carte, 'j' => $part[$aatish]])['id'];
            $db->execute("INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, 'victoire', 1)", ['p' => $part[$alex], 'm' => $manche]);
        }
        $db->execute("INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, 'bonus_rapidite', 2)", ['p' => $part[$axel], 'm' => $manche]);

        $stats = $c->send('GET', '/api/me', token: $token)['body']['stats'];
        assertSame(['parties' => 1, 'victoires' => 1, 'points' => 2, 'manchesGagnees' => 2], $stats);
    },

    'CPT-17 profil : PATCH /api/me change le pseudo, refuse un pseudo pris (409) ou invalide (422)' => function (Client $c) {
        [$token] = $c->register('Alex');
        $c->register('Axel');

        $r = $c->send('PATCH', '/api/me', ['pseudo' => 'Alexandre'], $token);
        assertSame(200, $r['status']);
        assertSame('Alexandre', $r['body']['pseudo']);

        $r = $c->send('PATCH', '/api/me', ['pseudo' => 'axel'], $token);
        assertSame(409, $r['status']);
        assertSame('IDENTIFIER_TAKEN', $r['body']['code']);

        assertSame(422, $c->send('PATCH', '/api/me', ['pseudo' => 'a b'], $token)['status']);
        assertSame(422, $c->send('PATCH', '/api/me', [], $token)['status'], 'corps vide');

        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alexandre', 'password' => 'motdepasse-solide']);
        assertSame(200, $r['status'], 'connexion avec le nouveau pseudo');
    },

    'CPT-18 suppression : DELETE /api/me anonymise le compte, ferme ses sessions et libère le pseudo' => function (Client $c) {
        [$token, $id] = $c->register('Alex');
        $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'motdepasse-solide']); // 2e appareil

        assertSame(204, $c->send('DELETE', '/api/me', token: $token)['status']);
        assertSame(0, (int) $c->db->fetchOne('SELECT count(*) AS n FROM session')['n'], 'toutes les sessions fermées');
        assertSame(401, $c->send('GET', '/api/me', token: $token)['status']);

        $joueur = $c->db->fetchOne('SELECT pseudo, mot_de_passe_hash, supprime_a FROM joueur WHERE id = :id', ['id' => $id]);
        assertSame('Joueur supprimé', $joueur['pseudo']);
        assertSame(null, $joueur['mot_de_passe_hash'], 'plus aucun moyen de se connecter');
        assertSame(true, $joueur['supprime_a'] !== null);

        $r = $c->send('POST', '/api/auth/login', ['pseudo' => 'Alex', 'password' => 'motdepasse-solide']);
        assertSame(401, $r['status'], 'ancien pseudo et mot de passe refusés');
        assertSame(201, $c->send('POST', '/api/auth/register', ['pseudo' => 'Alex', 'password' => 'motdepasse-solide'])['status'], 'pseudo libéré');
    },

    'CPT-21 suppression d\'un joueur qui a été juge : 204, la partie reste pour les autres (bug du 23 déc.)' => function (Client $c) use ($partieTerminee) {
        [$alexToken, $alex] = $c->register('Alex');
        [, $axel] = $c->register('Axel');
        [$aatishToken, $aatish] = $c->register('Aatish');
        $room = $partieTerminee($c, $alex, $axel, $aatish); // Aatish est le juge des 2 manches

        assertSame(204, $c->send('DELETE', '/api/me', token: $aatishToken)['status']);

        assertSame(2, (int) $c->db->fetchOne('SELECT count(*) AS n FROM manche WHERE room_id = :r', ['r' => $room])['n'], 'manches gardées');
        assertSame(3, (int) $c->db->fetchOne('SELECT count(*) AS n FROM participation WHERE room_id = :r', ['r' => $room])['n']);
        $stats = $c->send('GET', '/api/me', token: $alexToken)['body']['stats'];
        assertSame(['parties' => 1, 'victoires' => 1, 'points' => 2, 'manchesGagnees' => 2], $stats, 'stats d\'Alex intactes');
        $pseudos = array_column($c->db->fetchAll('SELECT j.pseudo FROM classement c JOIN joueur j ON j.id = c.joueur_id WHERE c.room_id = :r ORDER BY c.rang, j.id', ['r' => $room]), 'pseudo');
        assertSame(['Alex', 'Axel', 'Joueur supprimé'], $pseudos, 'classement affiché avec « Joueur supprimé »');
    },

    'CPT-22 plusieurs comptes supprimés peuvent coexister (même pseudo affiché, pas de conflit d\'unicité)' => function (Client $c) {
        foreach (['Alex', 'Axel', 'Aatish'] as $pseudo) {
            [$token] = $c->register($pseudo);
            assertSame(204, $c->send('DELETE', '/api/me', token: $token)['status'], $pseudo);
        }
        assertSame(3, (int) $c->db->fetchOne("SELECT count(*) AS n FROM joueur WHERE pseudo = 'Joueur supprimé'")['n']);
        $r = $c->send('POST', '/api/auth/register', ['pseudo' => 'Joueur supprimé', 'password' => 'motdepasse-solide']);
        assertSame(422, $r['status'], 'personne ne peut prendre ce pseudo à l\'inscription');
    },

    'CPT-23 suppression : le journal des actions refusées ne pointe plus vers le joueur' => function (Client $c) {
        [$token, $id] = $c->register('Alex');
        $c->db->execute("INSERT INTO journal_action (joueur_id, action, motif, ip_anonymisee) VALUES (:j, 'room.start', 'NOT_HOST', '203.0.113.0')", ['j' => $id]);

        $c->send('DELETE', '/api/me', token: $token);
        assertSame(null, $c->db->fetchOne('SELECT joueur_id FROM journal_action')['joueur_id']);
    },

    'CPT-19 suppression : refusée (409 IN_GAME) tant que le joueur est dans une room active' => function (Client $c) {
        [$token, $id] = $c->register('Alex');
        $room = $c->db->fetchOne("INSERT INTO room (code, nom) VALUES ('ROOM01', 'Salle') RETURNING id")['id'];
        $c->db->execute('INSERT INTO participation (room_id, joueur_id, est_hote) VALUES (:r, :j, true)', ['r' => $room, 'j' => $id]);

        $r = $c->send('DELETE', '/api/me', token: $token);
        assertSame(409, $r['status']);
        assertSame('IN_GAME', $r['body']['code']);
    },

    'CPT-20 deux inscriptions simultanées du même pseudo : une seule passe (index unique)' => function (Client $c) {
        // Simule la course : la vérification préalable est passée, l'INSERT arrive en second.
        $repo = new Game\Compte\JoueurRepository($c->db);
        $repo->create('Alex', password_hash('x', PASSWORD_DEFAULT));

        assertThrows(Framework\Auth\IdentifierTakenException::class, fn () => $repo->create('alex', 'hash'));
    },
];
