<?php

declare(strict_types=1);

use Framework\Database\Database;
use Framework\Database\Hydrator;
use Framework\Database\Repository;

/**
 * Constructeur de requêtes, Hydrator et Repository.
 * Les tests qui regardent seulement le SQL produit tournent sans base ; les autres ont besoin
 * de PostgreSQL et sont ignorés sans lui (voir DatabaseTest.php).
 */
final class ArticleDeTest
{
    public function __construct(
        public readonly int $id,
        public readonly string $titre,
        public readonly bool $enLigne,
        public readonly ?DateTimeImmutable $creeA,
        public readonly int $vues = 0,
    ) {
    }
}

/** @extends Repository<ArticleDeTest> */
final class ArticleDeTestRepository extends Repository
{
    protected function table(): string
    {
        return 't_article';
    }

    protected function entity(): string
    {
        return ArticleDeTest::class;
    }
}

// La connexion est paresseuse : sans requête exécutée, aucune base n'est contactée.
$sansBase = static fn (): Database => new Database('pgsql:host=inexistant', '', '');

$connect = static function (): Database {
    if (getenv('DB_HOST') === false) {
        throw new SkipTest('pas de variables DB_*');
    }
    $db = Database::fromEnvironment();
    $db->execute('CREATE TEMPORARY TABLE IF NOT EXISTS t_article (
        id INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY, titre TEXT NOT NULL,
        en_ligne BOOLEAN NOT NULL DEFAULT false, cree_a TIMESTAMPTZ, vues INT NOT NULL DEFAULT 0)');
    $db->execute('TRUNCATE t_article RESTART IDENTITY');
    foreach ([['Un', true, 5], ['Deux', false, 9], ['Trois', true, 1]] as [$titre, $enLigne, $vues]) {
        $db->table('t_article')->insert(['titre' => $titre, 'en_ligne' => $enLigne, 'vues' => $vues]);
    }

    return $db;
};

return [
    'SQL produit : les valeurs n\'y apparaissent jamais' => function () use ($sansBase) {
        $sql = $sansBase()->table('article a')
            ->select('a.id', 'a.titre')
            ->where('a.titre', '=', "x' OR 1=1")
            ->whereNull('a.supprime_a')
            ->whereIn('a.statut', ['neuf', 'relu'])
            ->orderBy('a.id', 'desc')
            ->limit(10, 20)
            ->toSql();

        assertSame(
            'SELECT a.id, a.titre FROM article a WHERE a.titre = :p1 AND a.supprime_a IS NULL'
            . ' AND a.statut IN (:p2, :p3) ORDER BY a.id DESC LIMIT 10 OFFSET 20',
            $sql,
        );
    },

    'injection par un nom de table, de colonne, un opérateur ou un tri : refusée' => function () use ($sansBase) {
        $db = $sansBase();
        assertThrows(InvalidArgumentException::class, fn () => $db->table('article; DROP TABLE article'));
        assertThrows(InvalidArgumentException::class, fn () => $db->table('article')->select('id, mot_de_passe'));
        assertThrows(InvalidArgumentException::class, fn () => $db->table('article')->where("id\n", '=', 1));
        assertThrows(InvalidArgumentException::class, fn () => $db->table('article')->where('id', '= 1 OR 1 =', 1));
        assertThrows(InvalidArgumentException::class, fn () => $db->table('article')->orderBy('id', 'ASC; DELETE'));
    },

    'where(…, null) est refusé : « = NULL » ne trouverait jamais rien' => function () use ($sansBase) {
        assertThrows(InvalidArgumentException::class, fn () => $sansBase()->table('article')->where('id', '=', null));
    },

    'whereRaw : entre parenthèses, nom de paramètre pris ou réservé refusé' => function () use ($sansBase) {
        $q = $sansBase()->table('article')->whereRaw('vues > :min OR vues IS NULL', ['min' => 3])->where('id', '=', 1);
        assertSame('SELECT * FROM article WHERE (vues > :min OR vues IS NULL) AND id = :p2', $q->toSql());
        assertThrows(InvalidArgumentException::class, fn () => $q->whereRaw('vues < :min', ['min' => 9]));
        assertThrows(InvalidArgumentException::class, fn () => $q->whereRaw('vues < :p7', ['p7' => 9]));
    },

    'update() et delete() sans condition : refusés avant de toucher la base' => function () use ($sansBase) {
        assertThrows(LogicException::class, fn () => $sansBase()->table('article')->update(['vues' => 0]));
        assertThrows(LogicException::class, fn () => $sansBase()->table('article')->delete());
    },

    'lecture : filtre, tri, limite, première ligne, compte' => function () use ($connect) {
        $q = $connect()->table('t_article')->select('titre')->where('vues', '>=', 1)->orderBy('vues', 'DESC')->limit(2);

        assertSame([['titre' => 'Deux'], ['titre' => 'Un']], $q->get());
        assertSame(['titre' => 'Deux'], $q->first());
        assertSame(3, $q->count(), 'count() ignore la limite');
        assertSame(2, count($q->get()), 'first() ne modifie pas la requête');
    },

    'whereIn : liste vide = aucune ligne ; booléen false accepté' => function () use ($connect) {
        $db = $connect();
        assertSame([], $db->table('t_article')->whereIn('id', [])->get());
        assertSame(1, $db->table('t_article')->where('en_ligne', '=', false)->count());
    },

    'une valeur malveillante est cherchée telle quelle' => function () use ($connect) {
        $db = $connect();
        assertSame(null, $db->table('t_article')->where('titre', '=', "x' OR '1'='1")->first());
        $db->table('t_article')->insert(['titre' => "'); DROP TABLE t_article; --"]);
        assertSame(4, $db->table('t_article')->count());
    },

    'update() et delete() ne touchent que les lignes visées' => function () use ($connect) {
        $db = $connect();
        assertSame(2, $db->table('t_article')->where('en_ligne', '=', true)->update(['vues' => 0]));
        assertSame(1, $db->table('t_article')->where('vues', '=', 9)->delete());
        assertSame(2, $db->table('t_article')->where('vues', '=', 0)->count());
    },

    'Hydrator : cree_a → creeA, types convertis, valeur par défaut, colonne en trop ignorée' => function () {
        $a = Hydrator::hydrate(ArticleDeTest::class, [
            'cree_a' => '2026-12-30 10:00:00+00', 'id' => '7', 'titre' => 'Sept', 'en_ligne' => true, 'inconnue' => 1,
        ]);

        assertSame([7, 'Sept', true, '2026-12-30T10:00:00+00:00', 0], [$a->id, $a->titre, $a->enLigne, $a->creeA->format('c'), $a->vues]);
    },

    'Hydrator : colonne obligatoire absente → erreur qui la nomme' => function () {
        $e = assertThrows(LogicException::class, fn () => Hydrator::hydrate(ArticleDeTest::class, ['id' => 1]));
        assertSame(true, str_contains($e->getMessage(), '« titre »'));
    },

    'Repository : insert, find, findBy, update, delete' => function () use ($connect) {
        $articles = new ArticleDeTestRepository($connect());

        $date = new DateTimeImmutable('2026-12-30T12:00:00.123456+01:00');
        $cree = $articles->insert(['titre' => 'Quatre', 'cree_a' => $date]);
        assertSame([4, false, 0], [$cree->id, $cree->enLigne, $cree->vues]);
        assertSame(true, $date == $cree->creeA, 'date conservée, à la microseconde et au fuseau près');

        assertSame('Quatre', $articles->find(4)?->titre);
        assertSame(null, $articles->find(99));
        assertSame([1, 3], array_map(fn ($a) => $a->id, $articles->findBy(['en_ligne' => true, 'cree_a' => null])));

        assertSame(true, $articles->update(4, ['vues' => 12]));
        assertSame(12, $articles->find(4)?->vues);
        assertSame([true, false], [$articles->delete(4), $articles->delete(4)]);
        assertSame(false, $articles->update(4, ['vues' => 1]));
    },
];
