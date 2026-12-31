-- 0016 : revanche (SKO-43)
-- (0012 à 0015 sont pris par le chat, l'avatar, l'historique et les index, dans d'autres PR.
-- Aucune dépendance entre elles.)

-- Room terminée dont celle-ci est la revanche. NULL pour une partie créée normalement.
-- La revanche est une NOUVELLE room, pas la même remise à zéro : l'ancienne garde ses manches
-- et ses points, donc l'historique et les classements restent justes.
ALTER TABLE room ADD COLUMN revanche_de BIGINT REFERENCES room (id) ON DELETE SET NULL;

-- Une seule revanche par partie, garantie par la base même si le code PHP se trompait.
-- L'index ignore les revanches abandonnées : si tout le monde quitte la salle avant de jouer,
-- le groupe doit pouvoir en proposer une autre.
CREATE UNIQUE INDEX room_une_revanche ON room (revanche_de) WHERE statut <> 'abandonnee';
