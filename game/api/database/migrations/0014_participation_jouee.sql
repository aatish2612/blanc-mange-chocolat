-- 0014 : parties réellement jouées (historique SKO-44, classement général SKO-45)
-- (0012 et 0013 sont pris par le chat et l'avatar, dans d'autres PR. Aucune dépendance entre elles.)

-- Une ligne par joueur et par partie terminée qu'il a vraiment jouée.
--
-- Pourquoi ce filtre : quand un joueur quitte la salle d'attente, sa ligne de participation
-- reste en base (parti_a renseigné). Sans filtre, une partie lancée sans lui apparaîtrait
-- dans son historique et compterait dans ses statistiques.
--
-- Partie jouée = le joueur n'est pas parti, ou il est parti APRÈS le début de la première manche.
-- « > » et pas « >= » : les absents retirés au lancement partent dans la même transaction
-- que la création de la manche 1, donc avec exactement la même heure (now()).
--
-- Une vue plutôt qu'une condition recopiée : l'historique, le classement général et les
-- statistiques du profil utilisent la même définition et ne peuvent pas se contredire.
CREATE VIEW participation_jouee AS
SELECT p.id AS participation_id, p.room_id, p.joueur_id, r.terminee_a
FROM participation p
JOIN room r ON r.id = p.room_id
WHERE r.statut = 'terminee'
  AND (p.parti_a IS NULL
       OR p.parti_a > (SELECT min(m.cree_a) FROM manche m WHERE m.room_id = p.room_id));
