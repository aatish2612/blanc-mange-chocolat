<?php

declare(strict_types=1);

namespace Framework\Database;

use DateTimeInterface;
use InvalidArgumentException;
use LogicException;

/**
 * Constructeur de requêtes (patron Builder) : on assemble une requête SQL morceau par morceau,
 * puis on l'exécute.
 *
 *   $db->table('article')
 *      ->where('statut', '=', 'publie')
 *      ->orderBy('cree_a', 'DESC')
 *      ->limit(10)
 *      ->get();
 *
 * Utile surtout quand la requête varie (filtres facultatifs, tri, pagination). Pour une grosse
 * requête fixe (agrégations, WITH…), écrire le SQL à la main avec Database reste plus lisible.
 *
 * Sécurité, deux cas à ne pas confondre :
 * - une VALEUR n'est jamais écrite dans le SQL : elle devient un paramètre (:p1, :p2…) ;
 * - un NOM (table, colonne) ne peut pas être un paramètre, SQL l'interdit. Il est donc
 *   comparé à un format strict : lettres, chiffres et « _ » seulement.
 */
final class QueryBuilder
{
    private const OPERATORS = ['=', '<>', '<', '<=', '>', '>=', 'LIKE', 'ILIKE'];

    /** @var list<string> */
    private array $columns = [];
    /** @var list<string> conditions, reliées par AND */
    private array $conditions = [];
    /** @var list<string> */
    private array $orders = [];
    private ?int $limit = null;
    private ?int $offset = null;
    /** @var array<string, mixed> valeurs envoyées à part du SQL */
    private array $params = [];

    /** @param string $table « article », ou « article a » pour utiliser l'alias « a » */
    public function __construct(private readonly Database $db, private readonly string $table)
    {
        // \z = vraie fin du texte. « $ » accepterait un retour à la ligne final.
        if (preg_match('/\A[a-z_]\w*( [a-z_]\w*)?\z/i', $table) !== 1) {
            throw new InvalidArgumentException("Nom de table invalide : {$table}");
        }
    }

    // --- Construction : chaque méthode renvoie $this, pour pouvoir enchaîner les appels ---

    /** Colonnes à lire (toutes par défaut). */
    public function select(string ...$columns): self
    {
        foreach ($columns as $column) {
            $this->columns[] = self::identifier($column);
        }

        return $this;
    }

    /**
     * Colonne calculée, ex. selectRaw('count(*) AS total').
     * $sql est copié tel quel : n'y mettre que du texte écrit par le développeur, jamais une
     * donnée reçue d'un utilisateur.
     */
    public function selectRaw(string $sql): self
    {
        $this->columns[] = $sql;

        return $this;
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Opérateur invalide : {$operator}");
        }
        // En SQL, « colonne = NULL » n'est jamais vrai, même si la colonne est vide.
        // Mieux vaut une erreur claire qu'une requête qui ne trouve jamais rien.
        if ($value === null) {
            throw new InvalidArgumentException('Comparer à null : utiliser whereNull() ou whereNotNull()');
        }
        $this->conditions[] = self::identifier($column) . " {$operator} " . $this->bind($value);

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->conditions[] = self::identifier($column) . ' IS NULL';

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->conditions[] = self::identifier($column) . ' IS NOT NULL';

        return $this;
    }

    /** @param list<mixed> $values */
    public function whereIn(string $column, array $values): self
    {
        $column = self::identifier($column);
        // « IN () » est une erreur de syntaxe. Aucune valeur permise = aucune ligne.
        $this->conditions[] = $values === []
            ? 'FALSE'
            : "{$column} IN (" . implode(', ', array_map($this->bind(...), $values)) . ')';

        return $this;
    }

    /**
     * Condition que les autres méthodes ne savent pas écrire (sous-requête, OR…).
     * Même règle que selectRaw() : les données passent par $params, jamais par $sql.
     *
     * @param array<string, mixed> $params ex. ['min' => 3] pour « … >= :min »
     */
    public function whereRaw(string $sql, array $params = []): self
    {
        foreach ($params as $name => $value) {
            // Deux valeurs sous le même nom : la seconde écraserait la première sans prévenir.
            // p1, p2… sont réservés aux noms donnés par bind().
            if (array_key_exists($name, $this->params) || preg_match('/\Ap\d+\z/', $name) === 1) {
                throw new InvalidArgumentException("Nom de paramètre déjà pris ou réservé : {$name}");
            }
            $this->params[$name] = self::toSqlValue($value);
        }
        // Parenthèses : sans elles, un OR dans $sql se mélangerait aux autres conditions.
        $this->conditions[] = "({$sql})";

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException("Sens de tri invalide : {$direction}");
        }
        $this->orders[] = self::identifier($column) . " {$direction}";

        return $this;
    }

    public function limit(int $limit, int $offset = 0): self
    {
        if ($limit < 0 || $offset < 0) {
            throw new InvalidArgumentException('limit et offset doivent être positifs');
        }
        $this->limit = $limit;
        $this->offset = $offset;

        return $this;
    }

    // --- Lecture ---

    /** @return list<array<string, mixed>> */
    public function get(): array
    {
        return $this->db->fetchAll($this->toSql(), $this->params);
    }

    /** @return array<string, mixed>|null */
    public function first(): ?array
    {
        // Copie : lire la première ligne ne doit pas changer la requête de départ.
        $query = clone $this;
        $query->limit = 1;

        return $this->db->fetchOne($query->toSql(), $this->params);
    }

    /** Nombre de lignes qui remplissent les conditions, sans tenir compte de limit(). */
    public function count(): int
    {
        return (int) $this->db->fetchOne(
            "SELECT count(*) AS n FROM {$this->table}" . $this->whereSql(),
            $this->params,
        )['n'];
    }

    /** SQL du SELECT, sans les valeurs. Pratique pour comprendre ou tester une requête. */
    public function toSql(): string
    {
        return 'SELECT ' . ($this->columns === [] ? '*' : implode(', ', $this->columns))
            . " FROM {$this->table}"
            . $this->whereSql()
            . ($this->orders === [] ? '' : ' ORDER BY ' . implode(', ', $this->orders))
            // Entiers garantis par le type int de PHP : les écrire dans le SQL est sans risque.
            . ($this->limit === null ? '' : " LIMIT {$this->limit}")
            . ($this->offset === null || $this->offset === 0 ? '' : " OFFSET {$this->offset}");
    }

    // --- Écriture ---

    /**
     * Ajoute une ligne et la renvoie complète, avec les valeurs créées par la base (id, dates…).
     *
     * @param array<string, mixed> $values colonne => valeur
     * @return array<string, mixed>
     */
    public function insert(array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('insert() : aucune valeur');
        }
        $columns = array_map(self::identifier(...), array_keys($values));
        $marks = array_map($this->bind(...), array_values($values));

        return $this->db->fetchOne(
            "INSERT INTO {$this->table} (" . implode(', ', $columns) . ') VALUES (' . implode(', ', $marks) . ') RETURNING *',
            $this->params,
        );
    }

    /**
     * Modifie les lignes qui remplissent les conditions. Renvoie leur nombre.
     *
     * @param array<string, mixed> $values colonne => nouvelle valeur
     */
    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('update() : aucune valeur');
        }
        $this->requireCondition('update');
        $set = [];
        foreach ($values as $column => $value) {
            $set[] = self::identifier($column) . ' = ' . $this->bind($value);
        }

        return $this->db->execute("UPDATE {$this->table} SET " . implode(', ', $set) . $this->whereSql(), $this->params);
    }

    /** Supprime les lignes qui remplissent les conditions. Renvoie leur nombre. */
    public function delete(): int
    {
        $this->requireCondition('delete');

        return $this->db->execute("DELETE FROM {$this->table}" . $this->whereSql(), $this->params);
    }

    // --- Outils internes ---

    private function whereSql(): string
    {
        return $this->conditions === [] ? '' : ' WHERE ' . implode(' AND ', $this->conditions);
    }

    /** Range la valeur à part et renvoie son repère (:p1, :p2…) à écrire dans le SQL. */
    private function bind(mixed $value): string
    {
        $name = 'p' . (count($this->params) + 1);
        $this->params[$name] = self::toSqlValue($value);

        return ":{$name}";
    }

    /** Un oubli de where() modifierait ou viderait toute la table : on refuse. */
    private function requireCondition(string $method): void
    {
        if ($this->conditions === []) {
            throw new LogicException("{$method}() sans condition : toute la table serait touchée");
        }
    }

    private static function toSqlValue(mixed $value): mixed
    {
        return match (true) {
            // PDO transforme false en texte vide, que PostgreSQL refuse pour un booléen.
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s.uP'),
            default => $value,
        };
    }

    /** Accepte « nom », « a.nom » et « a.* ». */
    private static function identifier(string $name): string
    {
        if (preg_match('/\A([a-z_]\w*\.)?([a-z_]\w*|\*)\z/i', $name) !== 1) {
            throw new InvalidArgumentException("Nom de colonne invalide : {$name}");
        }

        return $name;
    }
}
