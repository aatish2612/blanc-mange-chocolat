-- Vérifie que la base refuse les données illégales (à lancer après le seed de démo).
--   docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -X -q -o /dev/null -v ON_ERROR_STOP=1' < game/api/database/tests/contraintes.sql
-- Chaque ligne « ok : ... » est un cas réussi. Une ligne « ÉCHEC » arrête le script.
-- Chaque cas tente une écriture interdite et doit échouer. Rien n'est conservé (ROLLBACK).
BEGIN;

CREATE FUNCTION pg_temp.doit_echouer(nom TEXT, requete TEXT) RETURNS VOID AS $$
BEGIN
    EXECUTE requete;
    RAISE EXCEPTION 'ÉCHEC : « % » a été accepté', nom USING ERRCODE = 'P0001';
EXCEPTION
    WHEN integrity_constraint_violation OR check_violation OR unique_violation
         OR foreign_key_violation OR not_null_violation THEN
        RAISE NOTICE 'ok : % (%)', nom, SQLERRM;
END;
$$ LANGUAGE plpgsql;

SET client_min_messages = notice;

-- Données de référence prises dans le seed.
CREATE TEMP TABLE ref AS
SELECT m.id AS manche_id, m.room_id, v.votant_id, v.reponse_id,
       (SELECT id FROM reponse WHERE manche_id <> m.id LIMIT 1) AS reponse_autre_manche,
       (SELECT id FROM participation WHERE room_id <> m.room_id LIMIT 1) AS participation_autre_room,
       (SELECT id FROM carte WHERE room_id <> m.room_id AND couleur = 'noire' LIMIT 1) AS carte_autre_room,
       (SELECT rc.main_carte_id FROM reponse_carte rc LIMIT 1) AS main_carte_jouee
FROM manche m JOIN vote v ON v.manche_id = m.id
LIMIT 1;

SELECT pg_temp.doit_echouer('compte sans mot de passe',
  $q$INSERT INTO joueur (type_compte, pseudo) VALUES ('compte', 'test_x')$q$);
SELECT pg_temp.doit_echouer('invité avec mot de passe',
  $q$INSERT INTO joueur (type_compte, pseudo, mot_de_passe_hash) VALUES ('invite', 'test_y', 'x')$q$);
SELECT pg_temp.doit_echouer('pseudo de 2 caractères',
  $q$INSERT INTO joueur (pseudo) VALUES ('ab')$q$);
SELECT pg_temp.doit_echouer('pseudo déjà pris (casse différente)',
  $q$INSERT INTO joueur (pseudo) VALUES ('DEMO_01')$q$);
SELECT pg_temp.doit_echouer('pseudo avec espace',
  $q$INSERT INTO joueur (pseudo) VALUES ('a b')$q$);
SELECT pg_temp.doit_echouer('avatar négatif',
  $q$INSERT INTO joueur (pseudo, avatar) VALUES ('test_z', -1)$q$);
SELECT pg_temp.doit_echouer('room à 9 joueurs',
  $q$INSERT INTO room (code, nom, max_joueurs) VALUES ('TEST01', 'Test', 9)$q$);
SELECT pg_temp.doit_echouer('critère de fin inconnu',
  $q$INSERT INTO room (code, nom, fin_type) VALUES ('TEST02', 'Test', 'temps')$q$);
SELECT pg_temp.doit_echouer('room terminée sans date de fin',
  $q$INSERT INTO room (code, nom, statut) VALUES ('TEST03', 'Test', 'terminee')$q$);
SELECT pg_temp.doit_echouer('deux revanches pour la même partie',
  $q$INSERT INTO room (code, nom, revanche_de) SELECT c, 'Test', room_id FROM ref, (VALUES ('TEST04'), ('TEST05')) AS v(c)$q$);
SELECT pg_temp.doit_echouer('carte noire sans trou',
  $q$INSERT INTO carte (room_id, couleur, texte) SELECT room_id, 'noire', 'Sans trou' FROM ref$q$);
SELECT pg_temp.doit_echouer('deux hôtes dans une room',
  $q$UPDATE participation SET est_hote = true WHERE room_id = (SELECT room_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('type de manche Enchères (hors tronc commun)',
  $q$UPDATE manche SET type = 'encheres' WHERE id = (SELECT manche_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('manche de départage de type Éclair',
  $q$UPDATE manche SET est_departage = true, type = 'eclair' WHERE id = (SELECT manche_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('juge d''une autre room',
  $q$UPDATE manche SET juge_id = (SELECT participation_autre_room FROM ref) WHERE id = (SELECT manche_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('carte noire d''une autre room',
  $q$UPDATE manche SET carte_noire_id = (SELECT carte_autre_room FROM ref) WHERE id = (SELECT manche_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('deuxième vote dans la même manche',
  $q$INSERT INTO vote (manche_id, votant_id, reponse_id) SELECT manche_id, votant_id, reponse_id FROM ref$q$);
SELECT pg_temp.doit_echouer('vote pour une réponse d''une autre manche',
  $q$UPDATE vote SET reponse_id = (SELECT reponse_autre_manche FROM ref)
     WHERE (manche_id, votant_id) = (SELECT manche_id, votant_id FROM ref)$q$);
SELECT pg_temp.doit_echouer('carte jouée deux fois',
  $q$INSERT INTO reponse_carte (reponse_id, position, main_carte_id)
     SELECT reponse_id, 3, main_carte_jouee FROM ref$q$);
SELECT pg_temp.doit_echouer('score hors barème (+3)',
  $q$INSERT INTO score (participation_id, manche_id, motif, points) SELECT votant_id, manche_id, 'victoire', 3 FROM ref$q$);
SELECT pg_temp.doit_echouer('motif de signalement inconnu',
  $q$INSERT INTO signalement (auteur_id, carte_id, motif) SELECT p.joueur_id, c.id, 'spam'
     FROM carte c JOIN participation p ON p.room_id = c.room_id LIMIT 1$q$);
SELECT pg_temp.doit_echouer('signalement sans cible',
  $q$INSERT INTO signalement (auteur_id) SELECT id FROM joueur LIMIT 1$q$);
SELECT pg_temp.doit_echouer('IP non anonymisée dans le journal',
  $q$INSERT INTO journal_action (action, motif, ip_anonymisee) VALUES ('voter', 'test', '192.168.1.42')$q$);
SELECT pg_temp.doit_echouer('jeton de session déjà expiré à la création',
  $q$INSERT INTO session (jeton_hash, joueur_id, expire_a)
     SELECT repeat('a', 64), id, now() - INTERVAL '1 hour' FROM joueur LIMIT 1$q$);

ROLLBACK;
