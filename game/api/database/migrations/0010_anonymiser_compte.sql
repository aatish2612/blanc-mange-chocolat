-- 0010 : supprimer un compte = l'anonymiser (SKO-40).
-- (0009 est pris par la PR des webhooks, SKO-37.)
--
-- Avant : DELETE FROM joueur. Les participations partaient en cascade, ce qui cassait
-- la partie des autres joueurs, et échouait même (clé étrangère manche_juge_meme_room)
-- si le joueur avait été juge d'une manche.
-- Maintenant : la ligne reste, mais tout ce qui identifie la personne est effacé.
-- Ses parties, manches et scores restent, affichés sous le nom « Joueur supprimé ».

-- Date de suppression : NULL = compte actif.
ALTER TABLE joueur ADD COLUMN supprime_a TIMESTAMPTZ;

-- Un compte supprimé n'a plus de mot de passe (connexion impossible). type_compte
-- garde sa valeur (compte ou invite) : c'est une statistique, pas une donnée personnelle.
ALTER TABLE joueur DROP CONSTRAINT joueur_compte_complet;
ALTER TABLE joueur ADD CONSTRAINT joueur_compte_complet CHECK (
    (supprime_a IS NOT NULL AND mot_de_passe_hash IS NULL)
    OR (supprime_a IS NULL AND type_compte = 'compte' AND mot_de_passe_hash IS NOT NULL)
    OR (supprime_a IS NULL AND type_compte = 'invite' AND mot_de_passe_hash IS NULL)
);

-- Le pseudo affiché « Joueur supprimé » contient un espace et un accent : il est refusé
-- pour un compte actif, accepté seulement pour un compte supprimé.
ALTER TABLE joueur DROP CONSTRAINT joueur_pseudo_check;
ALTER TABLE joueur ADD CONSTRAINT joueur_pseudo_check CHECK (
    (supprime_a IS NULL AND pseudo ~ '^[A-Za-z0-9_-]{3,20}$')
    OR (supprime_a IS NOT NULL AND pseudo = 'Joueur supprimé')
);

-- Plusieurs comptes supprimés portent le même pseudo : l'unicité ne vaut que pour
-- les comptes actifs. L'ancien pseudo est ainsi libéré pour quelqu'un d'autre.
DROP INDEX joueur_pseudo_unique;
CREATE UNIQUE INDEX joueur_pseudo_unique ON joueur (lower(pseudo)) WHERE supprime_a IS NULL;
