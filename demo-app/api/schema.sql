CREATE TABLE tache (
    id     BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    titre  VARCHAR(80) NOT NULL,
    faite  BOOLEAN     NOT NULL DEFAULT false
);
INSERT INTO tache (titre, faite) VALUES ('Lire le guide des frameworks', true), ('Ajouter ma première tâche', false);
