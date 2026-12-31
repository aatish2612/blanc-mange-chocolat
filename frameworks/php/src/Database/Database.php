<?php

declare(strict_types=1);

namespace Framework\Database;

use PDO;
use PDOStatement;

/**
 * Accès à la base de données, au-dessus de PDO.
 *
 * Trois règles, appliquées ici une fois pour toutes :
 * 1. Toujours des requêtes préparées : les valeurs voyagent à part du SQL,
 *    ce qui rend l'injection SQL impossible (risque T9).
 * 2. Les erreurs SQL deviennent des exceptions (pas de « false » silencieux).
 * 3. La connexion n'est ouverte qu'au premier besoin (connexion paresseuse) :
 *    une route qui ne touche pas la base ne paie pas la connexion.
 */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly string $dsn,
        private readonly string $user,
        private readonly string $password,
    ) {
    }

    /**
     * Lit la configuration dans les variables d'environnement (fichier .env via Docker).
     * Les identifiants ne sont jamais écrits dans le code.
     */
    public static function fromEnvironment(): self
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            self::env('DB_HOST'),
            self::env('DB_PORT'),
            self::env('DB_NAME'),
        );

        return new self($dsn, self::env('DB_USER'), self::env('DB_PASSWORD'));
    }

    /** Connexion PDO, créée au premier appel puis réutilisée. */
    public function pdo(): PDO
    {
        return $this->pdo ??= new PDO($this->dsn, $this->user, $this->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            // Résultats en tableaux associatifs : $row['pseudo'] plutôt que $row[0].
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Vraies requêtes préparées côté PostgreSQL, et types conservés (int reste int).
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /** Commence une requête construite morceau par morceau (voir QueryBuilder). */
    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    /**
     * Toutes les lignes d'un SELECT.
     *
     * @param array<string, mixed> $params ex. ['id' => 3] pour « WHERE id = :id »
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * La première ligne d'un SELECT, ou null s'il n'y en a pas.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * INSERT, UPDATE ou DELETE. Renvoie le nombre de lignes modifiées.
     *
     * Ce nombre sert au verrou optimiste : « UPDATE … WHERE version = :version »
     * qui modifie 0 ligne signifie que quelqu'un a changé l'état avant nous (409).
     *
     * @param array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * Exécute $work dans une transaction : tout est validé, ou rien.
     * Si $work lance une exception, la transaction est annulée et l'exception relancée.
     *
     * @template T
     * @param callable(Database): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();

        try {
            $result = $work($this);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string, mixed> $params */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new \RuntimeException("Variable d'environnement manquante : {$name}");
        }

        return $value;
    }
}
