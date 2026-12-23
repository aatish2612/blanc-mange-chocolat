-- 0009 : boîte d'envoi des webhooks vers l'outil no code (SKO-37, contrat docs/contrat-webhooks.md).
-- Numéro 0009 et non 0008 : la branche du moteur de partie (SKO-31) utilise déjà 0008.
--
-- Une action du jeu (inscription, signalement, fin de partie) écrit une ligne ici,
-- puis le programme d'envoi (game/api/bin/webhooks.php) la signe et l'envoie à n8n.
-- Si n8n est arrêté, l'action du joueur réussit quand même : la ligne attend.

CREATE TABLE webhook_envoi (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    -- Clé métier unique (ex. « partie.terminee:57 ») : un même événement n'est jamais mis deux fois.
    cle               VARCHAR(100)  NOT NULL UNIQUE,
    type              VARCHAR(40)   NOT NULL,
    -- Corps JSON exact à envoyer : figé à la création, identique à chaque réessai.
    corps             TEXT          NOT NULL,
    statut            VARCHAR(7)    NOT NULL DEFAULT 'attente'
                      CHECK (statut IN ('attente', 'livre', 'echec')),
    tentatives        SMALLINT      NOT NULL DEFAULT 0 CHECK (tentatives BETWEEN 0 AND 5),
    prochain_essai_a  TIMESTAMPTZ   NOT NULL DEFAULT now(),
    derniere_erreur   VARCHAR(100),
    cree_a            TIMESTAMPTZ   NOT NULL DEFAULT now(),
    livre_a           TIMESTAMPTZ,

    CONSTRAINT webhook_envoi_livraison CHECK ((statut = 'livre') = (livre_a IS NOT NULL))
);

-- Le programme d'envoi cherche les lignes « en attente dont l'heure est passée ».
CREATE INDEX webhook_envoi_a_envoyer_idx ON webhook_envoi (prochain_essai_a) WHERE statut = 'attente';
