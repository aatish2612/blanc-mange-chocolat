<?php

declare(strict_types=1);

namespace Game\Moderation;

/**
 * Une ligne de la table « carte », en objet. Remplie par le Hydrator du framework :
 * la colonne room_id arrive dans $roomId, nb_trous dans $nbTrous, etc.
 *
 * readonly : l'objet est une photo de la base. Changer une carte passe par une requête.
 */
final class Carte
{
    public function __construct(
        public readonly int $id,
        public readonly int $roomId,
        public readonly string $couleur,
        public readonly string $texte,
        public readonly ?int $nbTrous,
        public readonly bool $active,
    ) {
    }
}
