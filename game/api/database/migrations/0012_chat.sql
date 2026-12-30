-- 0012 : chat de partie (cahier des charges 3, « limitation du débit et filtrage des
-- messages vides ou trop longs »). 0009 à 0011 sont pris par les PR des webhooks et de
-- l'anonymisation.
CREATE TABLE message (
    -- Le numéro sert aussi de repère : le navigateur demande « les messages après le n° 42 ».
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id     BIGINT        NOT NULL,
    auteur_id   BIGINT        NOT NULL,
    -- Texte brut, tel que tapé. L'échappement (XSS) se fait à l'AFFICHAGE, pas ici :
    -- stocker « &lt; » à la place de « < » afficherait des messages abîmés.
    texte       VARCHAR(280)  NOT NULL CHECK (btrim(texte) <> ''),
    -- clock_timestamp() et pas now() : now() est figée au début de la transaction, donc en
    -- retard si l'envoi a attendu le verrou de la room.
    cree_a      TIMESTAMPTZ   NOT NULL DEFAULT clock_timestamp(),

    -- L'auteur doit avoir une participation dans CETTE room : la base refuse elle-même le
    -- message d'un inconnu. CASCADE : si le joueur ou la room disparaît, ses messages aussi.
    CONSTRAINT message_auteur_dans_room FOREIGN KEY (room_id, auteur_id)
        REFERENCES participation (room_id, joueur_id) ON DELETE CASCADE
);

-- Lire les messages d'une room après un numéro donné, sans parcourir toute la table.
CREATE INDEX message_room_idx ON message (room_id, id);
-- Retrouver vite les messages de plus de 30 jours à effacer (RGPD).
CREATE INDEX message_age_idx ON message (cree_a);
