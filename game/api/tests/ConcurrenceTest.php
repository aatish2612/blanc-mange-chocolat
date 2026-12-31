<?php

declare(strict_types=1);

use Framework\Database\Database;

/**
 * SKO-54 : un même joueur envoie deux poses au même instant (double clic, ou réseau lent
 * qui renvoie la requête). Risques T1 et T2 de l'analyse des risques.
 *
 * PAR-02 teste le renvoi « l'une après l'autre ». Ici les deux requêtes partent de deux vrais
 * processus PHP : sans verrou sur la room, elles pourraient toutes les deux lire « pas encore
 * posé » avant que l'autre n'écrive.
 */

/** Lance une partie à 3 et renvoie ce qu'il faut pour poser au nom d'Axel (l'hôte est juge). */
$preparer = static function (Client $c): array {
    $jetons = [];
    foreach (['Alex', 'Axel', 'Aatish'] as $pseudo) {
        $jetons[] = $c->register($pseudo)[0];
    }
    $room = $c->createRoom($jetons[0])['id'];
    foreach (array_slice($jetons, 1) as $jeton) {
        $c->send('POST', "/api/rooms/{$room}/join", token: $jeton);
    }
    foreach ($jetons as $jeton) {
        $c->send('PUT', "/api/rooms/{$room}/ready", ['pret' => true], $jeton);
    }
    assertSame(200, $c->send('POST', "/api/rooms/{$room}/start", token: $jetons[0])['status']);

    $round = $c->send('GET', "/api/rooms/{$room}/state", token: $jetons[1])['body']['round'];
    $main = array_column($c->send('GET', "/api/rooms/{$room}/hand", token: $jetons[1])['body']['cartes'], 'id');

    return [$room, "/api/rooms/{$room}/rounds/{$round['id']}/answers", $jetons[1], $main, $round['carteNoire']['nbTrous']];
};

/**
 * Envoie plusieurs poses en même temps et renvoie les réponses, triées par statut.
 * Une autre connexion tient d'abord le verrou de la room : on est ainsi certain que toutes
 * les requêtes attendent ensemble, au lieu d'espérer qu'elles se croisent par hasard.
 */
$poserEnsemble = static function (Client $c, int $room, string $url, string $jeton, array $poses): array {
    $autre = new Database(
        sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME') . '_test'),
        (string) getenv('DB_USER'),
        (string) getenv('DB_PASSWORD'),
    );
    $autre->pdo()->beginTransaction();
    $autre->fetchOne('SELECT id FROM room WHERE id = :id FOR UPDATE', ['id' => $room]);

    $enfants = [];
    foreach ($poses as $cartes) {
        $commande = [PHP_BINARY, __DIR__ . '/requete-enfant.php', 'POST', $url, json_encode(['cartes' => $cartes]), $jeton];
        $enfants[] = [proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes), $tubes];
    }

    // On attend de voir toutes les requêtes bloquées dans PostgreSQL (5 s au plus).
    $bloquees = 0;
    for ($i = 0; $i < 50 && $bloquees < count($poses); $i++) {
        usleep(100_000);
        $bloquees = (int) $c->db->fetchOne(
            "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
        )['n'];
    }
    assertSame(count($poses), $bloquees, 'toutes les poses attendent le verrou de la room');
    $autre->pdo()->commit(); // on relâche : elles passent une par une

    $reponses = [];
    foreach ($enfants as [$enfant, $tubes]) {
        $reponses[] = json_decode((string) stream_get_contents($tubes[1]), true);
        proc_close($enfant);
    }
    usort($reponses, static fn ($a, $b) => $a['status'] <=> $b['status']);

    return $reponses;
};

$nbReponses = static fn (Client $c): int => (int) $c->db->fetchOne('SELECT count(*) AS n FROM reponse')['n'];

return [
    'CON-01 double clic : deux poses identiques en même temps → 201 et 200, une seule enregistrée' => function (Client $c) use ($preparer, $poserEnsemble, $nbReponses) {
        [$room, $url, $jeton, $main, $trous] = $preparer($c);
        $cartes = array_slice($main, 0, $trous);

        $r = $poserEnsemble($c, $room, $url, $jeton, [$cartes, $cartes]);

        assertSame([200, 201], array_column($r, 'status'));
        assertSame($r[0]['body'], $r[1]['body'], 'le renvoi reçoit la même réponse que la première pose');
        assertSame(1, $nbReponses($c));
    },

    'CON-02 deux poses différentes en même temps → une seule gagne, l\'autre reçoit 409 ALREADY_ANSWERED' => function (Client $c) use ($preparer, $poserEnsemble, $nbReponses) {
        [$room, $url, $jeton, $main, $trous] = $preparer($c);

        $r = $poserEnsemble($c, $room, $url, $jeton, [array_slice($main, 0, $trous), array_slice($main, $trous, $trous)]);

        assertSame([201, 409], array_column($r, 'status'));
        assertSame('ALREADY_ANSWERED', $r[1]['body']['code']);
        assertSame(1, $nbReponses($c));
    },
];
