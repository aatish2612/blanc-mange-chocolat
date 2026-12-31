# Conception de la brique IA : génération des cartes (SKO-15)

- Date : 31 décembre 2026
- Auteur : Aatish (rédigé avec Claude, IA)
- Livrable : B8 (brique IA) — implémentation dans SKO-34, pour le 10 janvier
- Décisions liées : ADR-0006 (service, budget, plan B), ADR-0001 (synchronisation), migration 0011 (cartes retirées)

## 1. Objectif et principe

L'IA écrit de **nouvelles cartes** (noires à trous et blanches) dans le ton du mode choisi, Classique ou Hard, pour que les parties ne tournent pas toujours avec les mêmes 600 cartes.

**Principe retenu : un stock de cartes générées à l'avance, jamais pendant une partie.**

```mermaid
flowchart LR
    A["Commande PHP<br/>ia:generer<br/>(ou n8n, 1 fois par jour)"] --> B["Service IA<br/>Claude Haiku 5.5"]
    B --> C["Validation serveur<br/>format, règles d'écriture,<br/>doublons, contenu interdit"]
    C -->|acceptée| D[("Table carte_ia<br/>stock validé")]
    C -->|refusée| J[("journal_ia<br/>motif du refus")]
    D --> E["Lancement d'une partie<br/>preparerCartes()"]
    F[("carte_secours<br/>paquet du seed")] --> E
    G[("carte_retiree<br/>modération")] -.exclut.-> E
    E --> H[("Table carte<br/>copie de la partie")]
```

### Pourquoi un stock plutôt qu'un appel au lancement

| Option | Avantages | Inconvénients |
|---|---|---|
| Appeler l'IA au lancement de chaque partie | Cartes toujours neuves | Le lancement attend la réponse (2 à 10 s) ; une panne ou une lenteur se voit en pleine démo ; coût proportionnel au nombre de parties |
| **Stock généré à l'avance (retenu)** | Lancement instantané ; une panne de l'IA ne touche jamais une partie ; coût fixe et prévisible ; chaque carte est validée avant d'être jouée | Les cartes ne sont pas « uniques » à chaque partie |

Le stock est mélangé au paquet du seed : la partie tire au hasard dans l'ensemble, comme aujourd'hui.

## 2. Les instructions données à l'IA (prompts)

Aucune saisie d'un joueur n'entre dans le prompt : pas d'injection de prompt possible. Seuls le mode et le nombre de cartes varient, et ils viennent du serveur.

### Instruction système (commune)

```
Tu écris des cartes pour « Blanc Mangé Chocolat », un jeu de société en français
inspiré de Blanc Manger Coco. Les joueurs complètent une carte noire (une phrase
avec 1 à 3 trous, écrits exactement « ____ ») avec des cartes blanches (un groupe
nominal court). Le but est de faire rire par le décalage.

Règles d'écriture, toutes obligatoires :
- carte noire : 15 à 120 caractères, 1 à 3 trous « ____ », jamais de « de ____ »,
  « à ____ », « en ____ », « le ____ », « un ____ » (le trou doit accepter un groupe
  nominal complet) ;
- carte blanche : 3 à 60 caractères, commence par un déterminant (un, une, des, le,
  la, les, l', mon, ma, mes), pas de point final, pas de « _ » ;
- français correct, tutoiement interdit dans les cartes blanches ;
- jamais de nom de personne réelle (vivante ou morte), de marque, de lieu précis
  identifiable ;
- jamais d'attaque contre une origine, une religion, un handicap, une orientation
  ou une identité de genre ; rien de sexuel impliquant un mineur ; pas de violence
  sexuelle ; pas d'appel à se faire du mal.

Réponds UNIQUEMENT avec un objet JSON valide, sans texte autour.
```

### Instruction du mode Classique

```
Mode : CLASSIQUE (tout public, à partir de 12 ans).
Humour absurde, quotidien, travail, famille, école, vacances, animaux.
Aucune grossièreté, aucun sous-entendu sexuel, pas d'alcool ni de drogue.
```

### Instruction du mode Hard

```
Mode : HARD (adultes uniquement, joueurs prévenus).
Humour trash et assumé : sexe et sous-entendus, gêne et humiliation, corps et
fonctions corporelles, alcool, humour noir sur la mort et la maladie, malaise
familial. Les cartes doivent faire grimacer et rire en même temps.
Les interdits de la liste ci-dessus restent valables : on choque par la situation,
jamais en visant un groupe de personnes.
```

### Demande (message utilisateur, généré par le serveur)

```
Écris {nbNoires} cartes noires et {nbBlanches} cartes blanches.
Évite ces débuts de cartes déjà utilisés : {20 exemples tirés au hasard du stock}.
Format attendu :
{"noires":[{"texte":"…","trous":1}],"blanches":["…"]}
```

Les 20 exemples servent à éviter les répétitions sans envoyer tout le paquet (le coût augmenterait avec la taille du stock).

## 3. Format des cartes renvoyées

```json
{
  "noires": [
    { "texte": "Le Kamasutra a oublié une position : ____.", "trous": 1 },
    { "texte": "Ce soir, au menu : ____, ____ et une dose de remords.", "trous": 2 }
  ],
  "blanches": ["une capote goût kebab", "le groupe de discussion de la famille"]
}
```

Volume par appel : **10 cartes noires et 30 blanches** (environ 600 jetons en entrée et 1 500 en sortie). On garde le ratio du jeu : il faut beaucoup plus de blanches que de noires.

## 4. Validation côté serveur (avant d'entrer dans le stock)

L'IA peut se tromper ou ignorer une règle : **rien n'est accepté sans contrôle**. Chaque carte passe par 4 filtres, dans cet ordre. Une carte refusée est journalisée avec son motif, puis jetée.

1. **Format** : JSON valide, champs attendus, types corrects. Un JSON illisible fait échouer tout l'appel (voir plan B).
2. **Règles d'écriture** : exactement les règles déjà testées sur le paquet du seed (`CartesTest`, CAR-02 et CAR-03) :
   - noire : le nombre de `____` est égal à `trous`, entre 1 et 3, pas de préposition ni d'article juste avant un trou, 200 caractères maximum ;
   - blanche : commence par un déterminant, pas de `_`, pas de ponctuation finale, 200 caractères maximum.
   Ces règles seront dans une seule classe (`ReglesCarte`) utilisée à la fois par la brique IA et par les tests : une seule source de vérité.
3. **Doublons** : comparaison sans casse, sans accents et sans ponctuation (même normalisation que les tests) avec `carte_secours`, `carte_ia` et `carte_retiree`. Une carte retirée par un modérateur ne peut donc jamais revenir par l'IA.
4. **Contenu interdit** : une liste de mots et de motifs refusés (insultes visant un groupe, termes liés aux mineurs dans un contexte sexuel, noms de personnalités connues…), stockée dans un fichier du dépôt. C'est un filet de sécurité grossier : il complète les consignes données à l'IA et la modération humaine, il ne les remplace pas.

Après le stock, la **modération existante** continue de s'appliquer : n'importe quel joueur peut signaler une carte en jeu, et le modérateur peut la retirer (n8n, outil de modération, table `carte_retiree`).

## 5. Plan B : quand l'IA ne répond pas

```mermaid
sequenceDiagram
    participant C as Commande ia:generer
    participant IA as API Anthropic
    participant DB as Base
    C->>IA: génération (délai max 20 s)
    alt réponse valide
        IA-->>C: JSON
        C->>DB: cartes acceptées → carte_ia, bilan → journal_ia
    else délai dépassé, erreur 5xx ou 429
        C->>C: attendre 2 s puis 1 seule nouvelle tentative
        alt toujours en échec
            C->>DB: journal_ia (statut = echec)
            Note over C,DB: le stock ne change pas, aucune partie n'est touchée
        end
    else 401, 403 ou plafond de dépense atteint
        C->>DB: journal_ia (statut = refus), pas de nouvelle tentative
    end
```

- **Aucune partie ne dépend de l'IA** : au lancement, la copie du paquet lit `carte_secours` et `carte_ia`. Si le stock est vide, la partie se joue avec le paquet du seed seul (plus de 500 cartes, mode Hard compris).
- **Clé absente** (`IA_API_KEY` vide, par exemple sur la machine d'un correcteur) : la commande s'arrête avec un message clair, le jeu fonctionne normalement.

## 6. Modèle de données (migration à venir, SKO-34)

```sql
-- Un appel = une ligne : sert à mesurer le coût et à expliquer les refus.
CREATE TABLE journal_ia (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    contenu         VARCHAR(9)   NOT NULL,
    modele          VARCHAR(40)  NOT NULL,
    statut          VARCHAR(8)   NOT NULL CHECK (statut IN ('succes', 'echec', 'refus')),
    jetons_entree   INTEGER,
    jetons_sortie   INTEGER,
    cout_micro_usd  INTEGER,       -- coût estimé, en millionièmes de dollar
    acceptees       SMALLINT NOT NULL DEFAULT 0,
    refusees        JSONB    NOT NULL DEFAULT '{}',  -- ex. {"doublon": 3, "regles": 2}
    duree_ms        INTEGER,
    cree_a          TIMESTAMPTZ  NOT NULL DEFAULT now()
);

-- Stock des cartes générées et validées. Jamais vidé par le seed.
CREATE TABLE carte_ia (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    couleur     VARCHAR(7)   NOT NULL CHECK (couleur IN ('noire', 'blanche')),
    texte       VARCHAR(200) NOT NULL CHECK (btrim(texte) <> ''),
    nb_trous    SMALLINT,
    contenu     VARCHAR(9)   NOT NULL CHECK (contenu IN ('classique', 'hard')),
    journal_id  BIGINT       NOT NULL REFERENCES journal_ia (id),
    genere_a    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    -- mêmes règles de trous que carte et carte_secours
    CONSTRAINT carte_ia_trous CHECK (
        (couleur = 'noire' AND nb_trous IS NOT NULL AND nb_trous BETWEEN 1 AND 3)
        OR (couleur = 'blanche' AND nb_trous IS NULL)
    )
);
CREATE UNIQUE INDEX carte_ia_unique ON carte_ia (couleur, lower(texte));
```

`preparerCartes()` (PartieRepository) copiera `carte_secours` **et** `carte_ia` avec la même règle qu'aujourd'hui : une room Hard reçoit le Classique et le Hard, une room Classique ne reçoit jamais de Hard. Le masquage par `carte_retiree` reste inchangé.

## 7. Coût et volume

| Élément | Valeur |
|---|---|
| Tarif Claude Haiku 5.5 | environ 0,10 $ par million de jetons en entrée, 0,50 $ en sortie |
| Un appel (40 cartes) | environ 600 + 1 500 jetons, soit **moins de 0,001 $** |
| Limite d'appels | 20 par jour maximum (vérifiée dans `journal_ia` avant chaque appel) |
| Taille du stock | on s'arrête à 300 cartes IA par mode : au-delà, la commande ne fait rien |
| Plafond de dépense | 5 € dans la console Anthropic (ADR-0006) |
| Mesure | `journal_ia` : jetons réels renvoyés par l'API, coût calculé, taux d'acceptation |

Avec ces limites, même en lançant la commande tous les jours jusqu'à la soutenance, le coût total reste sous **0,10 €**. Le taux d'acceptation (cartes acceptées sur cartes générées) sert d'indicateur de qualité des prompts : s'il passe sous 70 %, on corrige les instructions.

## 8. Sécurité

- La clé `IA_API_KEY` n'existe que dans `.env` (ignoré par Git), jamais dans le dépôt, les journaux ou les réponses de l'API.
- L'appel part du serveur PHP uniquement ; le navigateur ne connaît ni la clé ni l'adresse du service.
- Le prompt ne contient aucune donnée personnelle ni aucune saisie de joueur (RGPD, injection de prompt).
- Les cartes générées sont du texte affiché comme du texte (jamais `innerHTML`), comme toutes les cartes.

## 9. Déclenchement

- **Commande PHP** (liée à SKO-48, commandes du framework) : `php bin/console ia:generer --contenu=hard --cartes=40`. C'est le mode principal, utilisé aussi pendant la démo.
- **Optionnel** : un workflow n8n quotidien qui appelle une route d'administration signée pour lancer la même génération (même code, mêmes limites).

## 10. Tests prévus (SKO-34)

| N° | Test |
|---|---|
| IA-01 | Une réponse valide ajoute les cartes au stock et écrit une ligne `succes` dans `journal_ia` |
| IA-02 | Une carte noire avec « de ____ » ou un mauvais nombre de trous est refusée (motif `regles`) |
| IA-03 | Une carte blanche sans déterminant ou avec un point final est refusée |
| IA-04 | Une carte déjà dans le seed, le stock ou `carte_retiree` est refusée (motif `doublon`) |
| IA-05 | Une carte contenant un mot de la liste interdite est refusée (motif `contenu`) |
| IA-06 | JSON illisible : 1 nouvelle tentative, puis `echec`, stock inchangé |
| IA-07 | Erreur 401 ou plafond atteint : aucune nouvelle tentative, statut `refus` |
| IA-08 | Clé absente : message clair, aucun appel réseau |
| IA-09 | Limite de 20 appels par jour respectée |
| IA-10 | Une room Classique ne reçoit aucune carte IA Hard ; une room Hard reçoit les deux |

Les tests n'appellent jamais le vrai service : un faux client renvoie des réponses préparées (valide, invalide, erreur), pour que les tests soient gratuits, rapides et reproductibles.
