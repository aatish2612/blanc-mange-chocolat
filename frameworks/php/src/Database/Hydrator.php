<?php

declare(strict_types=1);

namespace Framework\Database;

use DateTimeImmutable;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Hydratation : transforme une ligne de la base (tableau) en objet.
 *
 *   ['id' => 3, 'cree_a' => '2026-12-30 10:00:00+00']  →  new Article(id: 3, creeA: DateTimeImmutable)
 *
 * Intérêt : $article->creeA est connu de l'éditeur et typé. Avec $ligne['cre_a'], une faute de
 * frappe ne se voit qu'à l'exécution.
 *
 * On lit le constructeur de la classe par Reflection, comme le fait déjà le Container :
 * chaque paramètre « creeA » reçoit la colonne « cree_a », convertie dans le type demandé.
 */
final class Hydrator
{
    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $row
     * @return T
     */
    public static function hydrate(string $class, array $row): object
    {
        $arguments = [];
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $column = self::toSnakeCase($parameter->getName());

            // array_key_exists et pas isset : isset répond « non » pour une colonne qui vaut NULL.
            if (array_key_exists($column, $row)) {
                $arguments[$parameter->getName()] = self::convert($row[$column], $parameter, $class);
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw new LogicException("{$class} : colonne « {$column} » absente de la ligne");
            }
        }

        // Arguments nommés : l'ordre des colonnes n'a pas besoin de suivre celui du constructeur.
        return new $class(...$arguments);
    }

    private static function convert(mixed $value, ReflectionParameter $parameter, string $class): mixed
    {
        $type = $parameter->getType();
        if ($value === null || !$type instanceof ReflectionNamedType) {
            return $value; // null dans un type non nullable : PHP lancera une TypeError claire.
        }

        return match ($type->getName()) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            'string' => (string) $value,
            'mixed' => $value,
            DateTimeImmutable::class => new DateTimeImmutable((string) $value),
            default => throw new LogicException("{$class}::\${$parameter->getName()} : type {$type->getName()} non géré"),
        };
    }

    /** creeA → cree_a */
    private static function toSnakeCase(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
