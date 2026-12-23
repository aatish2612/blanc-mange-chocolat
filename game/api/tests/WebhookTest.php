<?php

declare(strict_types=1);

use Framework\Database\Database;
use Framework\Webhook\Signature;
use Framework\Webhook\WebhookDispatcher;
use Framework\Webhook\WebhookOutbox;
use Framework\Webhook\WebhookTransport;
use Game\Room\RoomRepository;
use Game\Webhook\Evenements;

/** SKO-37 : webhooks vers n8n et routes admin de modération (docs/contrat-webhooks.md). */

// Secrets de test, lus par App.php au moment de la requête (getenv).
putenv('ADMIN_API_KEY=cle-admin-de-test');
putenv('ADMIN_SIGNING_SECRET=secret-admin-de-test');
const SECRET_WEBHOOK = 'secret-de-test-ne-pas-utiliser';

/** Faux n8n : retient chaque requête reçue et répond avec les codes prévus, dans l'ordre. */
final class FauxN8n implements WebhookTransport
{
    /** @var list<array{url: string, headers: array<string, string>, body: string}> */
    public array $recues = [];

    /** @param list<int> $reponses */
    public function __construct(private array $reponses = [200])
    {
    }

    public function post(string $url, array $headers, string $body, int $timeoutSeconds): int
    {
        $this->recues[] = ['url' => $url, 'headers' => $headers, 'body' => $body];

        return count($this->reponses) > 1 ? array_shift($this->reponses) : $this->reponses[0];
    }
}

/** Événements en attente dans la boîte d'envoi, décodés. */
$evenements = static fn (Database $db, ?string $type = null): array => array_map(
    static fn (array $l) => json_decode($l['corps'], true),
    $db->fetchAll('SELECT corps FROM webhook_envoi WHERE (CAST(:t AS text) IS NULL OR type = :t) ORDER BY id', ['t' => $type]),
);

/** Room de 3 joueurs avec une carte blanche ; renvoie [jetons, ids, roomId, carteId]. */
$partie = static function (Client $c): array {
    [$a, $aId] = $c->register('Alex');
    [$b, $bId] = $c->register('Axel');
    [$t, $tId] = $c->register('Aatish');
    $room = $c->createRoom($a);
    foreach ([$b, $t] as $jeton) {
        assertSame(200, $c->send('POST', "/api/rooms/{$room['id']}/join", [], $jeton)['status']);
    }
    $carte = $c->db->fetchOne(
        "INSERT INTO carte (room_id, couleur, texte) VALUES (:room, 'blanche', 'Un pigeon très motivé') RETURNING id",
        ['room' => $room['id']],
    );

    return [[$a, $b, $t], [$aId, $bId, $tId], $room['id'], (int) $carte['id']];
};

/** Appel admin signé comme n8n le fait (contrat, section 6.3). */
$admin = static function (Client $c, string $method, string $uri, ?string $body = null, ?int $ts = null, ?string $cle = 'cle-admin-de-test'): array {
    $ts ??= time();
    $signature = Signature::sign('secret-admin-de-test', $ts, "{$method}.{$uri}." . ($body ?? ''));
    $headers = ['x-bmc-timestamp' => (string) $ts, 'x-bmc-signature' => $signature];
    if ($cle !== null) {
        $headers['x-admin-key'] = $cle;
    }

    return $c->send($method, $uri, headers: $headers, body: $body);
};

$signaler = static fn (Client $c, string $jeton, int $carte, string $motif = 'haineux'): array
    => $c->send('POST', "/api/cards/{$carte}/reports", ['motif' => $motif], $jeton);

return [
    'WH-01 inscription (compte ou invité) → événement joueur.inscrit, sans donnée sensible' => function (Client $c) use ($evenements) {
        [, $id] = $c->register('Alex');
        assertSame(201, $c->send('POST', '/api/auth/guest', ['pseudo' => 'Invite1'])['status']);

        $e = $evenements($c->db, 'joueur.inscrit');
        assertSame(2, count($e));
        assertSame(['joueur_id' => $id, 'pseudo' => 'Alex', 'type_compte' => 'compte'], $e[0]['donnees']);
        assertSame('invite', $e[1]['donnees']['type_compte']);
        assertSame(1, $e[0]['version']);
        assertSame(1, preg_match('/^[0-9a-f-]{36}$/', $e[0]['id']), 'identifiant UUID');
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $e[0]['cree_a']), 'date ISO UTC');
    },

    'WH-02 signalement : 201 puis événement carte.signalee avec le compte des signalements ouverts' => function (Client $c) use ($partie, $signaler, $evenements) {
        [[$a, $b, $t], , $room, $carte] = $partie($c);

        assertSame(201, $signaler($c, $a, $carte)['status']);
        assertSame(201, $signaler($c, $b, $carte, 'personne_reelle')['status']);
        assertSame(201, $signaler($c, $t, $carte)['status']);

        $e = $evenements($c->db, 'carte.signalee');
        assertSame([1, 2, 3], array_map(static fn ($x) => $x['donnees']['signalements_ouverts'], $e));
        assertSame(['id' => $carte, 'couleur' => 'blanche', 'room_id' => $room], $e[2]['donnees']['carte']);
        assertSame('personne_reelle', $e[1]['donnees']['motif']);
        assertSame(false, str_contains(json_encode($e), 'pigeon'), 'le texte de la carte n\'est jamais envoyé');
    },

    'WH-03 signalement refusé : doublon 409, non-membre 403, carte inconnue 404, motif invalide 422' => function (Client $c) use ($partie, $signaler, $evenements) {
        [[$a], , , $carte] = $partie($c);
        [$intrus] = $c->register('Intrus');

        assertSame(201, $signaler($c, $a, $carte)['status']);
        assertSame('ALREADY_REPORTED', $signaler($c, $a, $carte)['body']['code']);
        assertSame(403, $signaler($c, $intrus, $carte)['status']);
        assertSame(404, $signaler($c, $a, 9999)['status']);
        assertSame(422, $signaler($c, $a, $carte, 'pas-un-motif')['status']);
        assertSame(401, $c->send('POST', "/api/cards/{$carte}/reports", ['motif' => 'autre'])['status']);
        assertSame(1, count($evenements($c->db, 'carte.signalee')), 'un seul événement : les refus n\'en créent pas');
    },

    'WH-04 admin : sans clé 401, mauvaise signature 401, vieille requête 401 STALE_REQUEST, refus journalisés' => function (Client $c) use ($admin) {
        assertSame('UNAUTHENTICATED', $admin($c, 'GET', '/api/admin/reports', cle: null)['body']['code']);
        assertSame('UNAUTHENTICATED', $admin($c, 'GET', '/api/admin/reports', cle: 'mauvaise')['body']['code']);

        $r = $c->send('GET', '/api/admin/reports', headers: [
            'x-admin-key' => 'cle-admin-de-test',
            'x-bmc-timestamp' => (string) time(),
            'x-bmc-signature' => Signature::sign('mauvais-secret', time(), 'GET./api/admin/reports.'),
        ]);
        assertSame('INVALID_SIGNATURE', $r['body']['code']);

        $r = $admin($c, 'GET', '/api/admin/reports', ts: time() - 400);
        assertSame(401, $r['status']);
        assertSame('STALE_REQUEST', $r['body']['code']);

        // Un jeton de joueur n'ouvre pas les routes admin.
        [$jeton] = $c->register('Alex');
        assertSame(401, $c->send('GET', '/api/admin/reports', token: $jeton)['status']);

        $journal = $c->db->fetchAll("SELECT motif FROM journal_action WHERE action LIKE 'admin %' ORDER BY id");
        assertSame(['UNAUTHENTICATED', 'UNAUTHENTICATED', 'INVALID_SIGNATURE', 'STALE_REQUEST', 'UNAUTHENTICATED'], array_column($journal, 'motif'));
    },

    'WH-05 admin GET /reports : cartes signalées avec texte et nombre, filtre par statut' => function (Client $c) use ($partie, $signaler, $admin) {
        [[$a, $b], , , $carte] = $partie($c);
        $signaler($c, $a, $carte);
        $signaler($c, $b, $carte);

        $r = $admin($c, 'GET', '/api/admin/reports?statut=ouvert');
        assertSame(200, $r['status'], json_encode($r['body']));
        assertSame([['carte' => ['id' => $carte, 'texte' => 'Un pigeon très motivé'], 'signalements' => 2, 'statut' => 'ouvert']], $r['body']['items']);

        assertSame([], $admin($c, 'GET', '/api/admin/reports?statut=traite')['body']['items']);
        assertSame(422, $admin($c, 'GET', '/api/admin/reports?statut=nimporte')['status']);
    },

    'WH-06 admin PUT /moderation : masquer cache la carte, rejouer ne change rien, rejeter garde la carte' => function (Client $c) use ($partie, $signaler, $admin) {
        [[$a, $b, $t], , , $carte] = $partie($c);
        $signaler($c, $a, $carte);
        $signaler($c, $b, $carte);
        $uri = "/api/admin/cards/{$carte}/moderation";

        $r = $admin($c, 'PUT', $uri, '{"decision":"masquer"}');
        assertSame(200, $r['status'], json_encode($r['body']));
        assertSame(['carte_id' => $carte, 'decision' => 'masquer', 'signalements_traites' => 2], $r['body']);
        assertSame(false, $c->db->fetchOne('SELECT active FROM carte WHERE id = :id', ['id' => $carte])['active']);
        assertSame(0, $admin($c, 'PUT', $uri, '{"decision":"masquer"}')['body']['signalements_traites'], 'idempotent');

        // Nouveau signalement puis « rejeter » : la carte reste masquée (décision précédente), le signalement est rejeté.
        $signaler($c, $t, $carte);
        assertSame(1, $admin($c, 'PUT', $uri, '{"decision":"rejeter"}')['body']['signalements_traites']);
        assertSame(['traite', 'traite', 'rejete'], array_column($c->db->fetchAll('SELECT statut FROM signalement ORDER BY id'), 'statut'));

        assertSame(422, $admin($c, 'PUT', $uri, '{"decision":"supprimer"}')['status']);
        assertSame(404, $admin($c, 'PUT', '/api/admin/cards/9999/moderation', '{"decision":"masquer"}')['status']);
    },

    'WH-07 partie terminée ou abandonnée → un seul événement partie.terminee, avec classement et vainqueurs' => function (Client $c) use ($partie, $evenements) {
        [[$a, $b, $t], [$aId, $bId, $tId], $room] = $partie($c);
        $db = $c->db;

        // Une manche terminée gagnée par Axel (1 point), insérée à la main : le moteur (SKO-31) n'est pas sur cette branche.
        $noire = $db->fetchOne("INSERT INTO carte (room_id, couleur, texte, nb_trous) VALUES (:r, 'noire', 'Rien ne vaut ___', 1) RETURNING id", ['r' => $room]);
        $juge = $db->fetchOne('SELECT id FROM participation WHERE room_id = :r AND joueur_id = :j', ['r' => $room, 'j' => $aId]);
        $manche = $db->fetchOne(
            "INSERT INTO manche (room_id, numero, statut, carte_noire_id, juge_id, cree_a) VALUES (:r, 1, 'terminee', :n, :j, now() - interval '90 seconds') RETURNING id",
            ['r' => $room, 'n' => $noire['id'], 'j' => $juge['id']],
        );
        $db->execute(
            "INSERT INTO score (participation_id, manche_id, motif, points)
             SELECT id, :m, 'victoire', 1 FROM participation WHERE room_id = :r AND joueur_id = :j",
            ['m' => $manche['id'], 'r' => $room, 'j' => $bId],
        );

        $rooms = new RoomRepository($db, new Evenements(new WebhookOutbox($db), $db));
        $rooms->update($room, 'terminee');
        $rooms->update($room, 'terminee'); // écrit deux fois : toujours un seul événement

        $e = $evenements($db, 'partie.terminee');
        assertSame(1, count($e));
        $d = $e[0]['donnees'];
        assertSame(['terminee', 'juge', 1, [$bId]], [$d['statut'], $d['mode'], $d['manches_jouees'], $d['vainqueurs']]);
        assertSame(['rang' => 1, 'joueur_id' => $bId, 'pseudo' => 'Axel', 'points' => 1], $d['classement'][0]);
        assertSame([2, 2], [$d['classement'][1]['rang'], $d['classement'][2]['rang']], 'égalité = même rang');
        assertSame(true, $d['duree_s'] >= 89, 'durée depuis la 1re manche');
    },

    'WH-08 room vidée dans le lobby → partie.terminee « abandonnee » sans vainqueur' => function (Client $c) use ($evenements) {
        [$a] = $c->register('Alex');
        $room = $c->createRoom($a);
        assertSame(true, in_array($c->send('POST', "/api/rooms/{$room['id']}/leave", [], $a)['status'], [200, 204], true));

        $d = $evenements($c->db, 'partie.terminee')[0]['donnees'] ?? null;
        assertSame('abandonnee', $d['statut']);
        assertSame([], $d['vainqueurs']);
        assertSame(null, $d['debut_a']);
    },

    'WH-09 envoi : en-têtes et signature conformes au contrat, livré sur 200' => function (Client $c) use ($evenements) {
        $c->register('Alex');
        $n8n = new FauxN8n([200]);
        $dispatcher = new WebhookDispatcher($c->db, $n8n, 'http://n8n.test/webhook/bmc', SECRET_WEBHOOK, headerPrefix: 'X-BMC');

        assertSame(['livre' => 1, 'reessai' => 0, 'echec' => 0], $dispatcher->run());
        $req = $n8n->recues[0];
        $h = $req['headers'];
        assertSame('http://n8n.test/webhook/bmc', $req['url']);
        assertSame(['joueur.inscrit', '1', 'application/json'], [$h['X-BMC-Event'], $h['X-BMC-Attempt'], $h['Content-Type']]);
        assertSame(json_decode($req['body'], true)['id'], $h['X-BMC-Event-Id']);
        // n8n refait le calcul du contrat avec sa copie du secret : il doit trouver la même chose.
        assertSame(null, Signature::check(SECRET_WEBHOOK, $h['X-BMC-Timestamp'], $h['X-BMC-Signature'], $req['body'], time()));

        assertSame('livre', $c->db->fetchOne('SELECT statut FROM webhook_envoi')['statut']);
        assertSame(['livre' => 0, 'reessai' => 0, 'echec' => 0], $dispatcher->run(), 'rien à renvoyer');
    },

    'WH-10 envoi : 500 → réessai dans 1 min (même id, nouvelle signature) ; 401 → échec sans réessai' => function (Client $c) {
        $c->register('Alex');
        $c->register('Axel');
        $n8n = new FauxN8n([500, 401, 200]);
        $dispatcher = new WebhookDispatcher($c->db, $n8n, 'http://n8n.test/w', SECRET_WEBHOOK, headerPrefix: 'X-BMC');

        assertSame(['livre' => 0, 'reessai' => 1, 'echec' => 1], $dispatcher->run());
        $lignes = $c->db->fetchAll(
            "SELECT statut, tentatives, derniere_erreur, round(extract(epoch FROM prochain_essai_a - now())) AS dans FROM webhook_envoi ORDER BY id",
        );
        assertSame(['attente', 1, 'HTTP 500'], [$lignes[0]['statut'], $lignes[0]['tentatives'], $lignes[0]['derniere_erreur']]);
        assertSame(true, $lignes[0]['dans'] >= 58 && $lignes[0]['dans'] <= 60, 'prochain essai dans 60 s');
        assertSame(['echec', 1, 'HTTP 401'], [$lignes[1]['statut'], $lignes[1]['tentatives'], $lignes[1]['derniere_erreur']]);

        // On avance l'horloge en remettant l'échéance à maintenant : le 2e essai part et réussit.
        $c->db->execute("UPDATE webhook_envoi SET prochain_essai_a = now() WHERE statut = 'attente'");
        assertSame(['livre' => 1, 'reessai' => 0, 'echec' => 0], $dispatcher->run());
        assertSame($n8n->recues[0]['body'], $n8n->recues[2]['body'], 'même corps, donc même identifiant');
        assertSame('2', $n8n->recues[2]['headers']['X-BMC-Attempt']);
    },

    'WH-11 envoi : 5 tentatives au plus, puis échec ; sans URL rien ne part' => function (Client $c) {
        $c->register('Alex');
        $n8n = new FauxN8n([0]); // n8n injoignable à chaque fois
        $dispatcher = new WebhookDispatcher($c->db, $n8n, 'http://n8n.test/w', SECRET_WEBHOOK, headerPrefix: 'X-BMC');

        for ($i = 0; $i < 5; $i++) {
            $dispatcher->run();
            $c->db->execute("UPDATE webhook_envoi SET prochain_essai_a = now() WHERE statut = 'attente'");
        }
        $ligne = $c->db->fetchOne('SELECT statut, tentatives, derniere_erreur FROM webhook_envoi');
        assertSame(['echec', 5, 'pas de réponse'], [$ligne['statut'], $ligne['tentatives'], $ligne['derniere_erreur']]);
        assertSame(5, count($n8n->recues));

        $inactif = new WebhookDispatcher($c->db, $n8n, '', SECRET_WEBHOOK);
        assertSame(false, $inactif->isConfigured());
    },

    'WH-12 vecteur de test du contrat (section 9) : même signature que Node.js et openssl' => function () {
        $corps = '{"id":"0f8b6c1e-3d4a-4b7e-9a51-2c6d8e9f1a23","type":"carte.signalee","cree_a":"2026-12-21T12:00:00Z","version":1,"donnees":{"signalement_id":42,"carte":{"id":318,"couleur":"blanche","room_id":57},"motif":"haineux","signalements_ouverts":3}}';
        assertSame('v1=b410a44ed3b1c784a15ee9f7d60ed21eec1cebb18e2c105de94c32ceffc75e5f', Signature::sign(SECRET_WEBHOOK, 1797854400, $corps));
        assertSame('v1=b09f36e5262de1706571c68f6c0b093b6e940e3c300b0df9169faded23a26302', Signature::sign(SECRET_WEBHOOK, 1797854400, 'PUT./api/admin/cards/318/moderation.{"decision":"masquer"}'));
    },
];
