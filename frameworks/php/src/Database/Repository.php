<?php

declare(strict_types=1);

namespace Framework\Database;

/**
 * Base des classes d'accès à une table (patron Repository) : le reste de l'application demande
 * des objets, sans savoir qu'il y a du SQL derrière.
 *
 * L'application crée une classe par table et ne dit que deux choses :
 *
 *   final class ArticleRepository extends Repository
 *   {
 *       protected function table(): string  { return 'article'; }
 *       protected function entity(): string { return Article::class; }
 *   }
 *
 * find(), findBy(), insert()… sont alors déjà disponibles, et on ajoute à la classe les
 * requêtes propres à cette table. La clé primaire doit être une colonne « id ».
 *
 * @template T of object
 */
abstract class Repository
{
    public function __construct(protected readonly Database $db)
    {
    }

    abstract protected function table(): string;

    /** @return class-string<T> classe des objets renvoyés (voir Hydrator) */
    abstract protected function entity(): string;

    /** @return T|null */
    public function find(int|string $id): ?object
    {
        $row = $this->query()->where('id', '=', $id)->first();

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Lignes dont chaque colonne vaut la valeur donnée, par id croissant.
     *
     * @param array<string, mixed> $criteria ex. ['statut' => 'publie', 'supprime_a' => null]
     * @return list<T>
     */
    public function findBy(array $criteria): array
    {
        $query = $this->query()->orderBy('id');
        foreach ($criteria as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, '=', $value);
        }

        return array_map($this->hydrate(...), $query->get());
    }

    /**
     * @param array<string, mixed> $values
     * @return T l'objet créé, avec son id
     */
    public function insert(array $values): object
    {
        return $this->hydrate($this->query()->insert($values));
    }

    /**
     * @param array<string, mixed> $values
     * @return bool false si aucune ligne n'a cet id
     */
    public function update(int|string $id, array $values): bool
    {
        return $this->query()->where('id', '=', $id)->update($values) === 1;
    }

    /** @return bool false si aucune ligne n'a cet id */
    public function delete(int|string $id): bool
    {
        return $this->query()->where('id', '=', $id)->delete() === 1;
    }

    /** Nouvelle requête sur la table : une requête déjà utilisée garde ses conditions. */
    protected function query(): QueryBuilder
    {
        return $this->db->table($this->table());
    }

    /**
     * @param array<string, mixed> $row
     * @return T
     */
    protected function hydrate(array $row): object
    {
        return Hydrator::hydrate($this->entity(), $row);
    }
}
