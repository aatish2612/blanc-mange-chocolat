<?php

declare(strict_types=1);

namespace Game\Moderation;

use Framework\Database\Repository;

/**
 * Accès à la table « carte ». find(), findBy(), insert()… viennent du Repository du framework :
 * il ne reste ici que ce que le framework ne peut pas deviner.
 *
 * @extends Repository<Carte>
 */
final class CarteRepository extends Repository
{
    protected function table(): string
    {
        return 'carte';
    }

    protected function entity(): string
    {
        return Carte::class;
    }
}
