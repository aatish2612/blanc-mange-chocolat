# Parcours des joueurs (SKO-20)

- **Livrable** : A1 du sujet (parcours des joueurs, et au moins 3 parcours détaillés en séquences visualisées).
- **Auteurs** : tableau d'ensemble et première version des 3 diagrammes par **Axel Dabadie** (18 décembre 2026, ticket SKO-20), avant son départ du groupe. Mise à jour sur le jeu réel : Alexandre, avec Claude (28 décembre 2026).
- **Sources** : `docs/openapi.yaml`, `docs/machine-etats.md`, code de `main` au 28 décembre 2026.
- **Stories citées (US…)** : `docs/user-stories.md` (SKO-21), qui dit aussi ce qui est codé ou non.

## Vue d'ensemble

```mermaid
flowchart TD
    C[Connexion<br/>compte ou invité] --> S[Salon]
    L([Lien d'invitation]) --> C
    S -->|Créer| N[Créer une partie]
    S -->|Rejoindre par la liste ou un code| A[Salle d'attente]
    N --> A
    A -->|Quitter| S
    A -->|L'hôte lance| P[Partie<br/>pose, vote, résultat]
    P -->|Manche suivante| P
    P -->|Fin atteinte| F[Fin de partie<br/>classement]
    P -->|Quitter, ou partie abandonnée| S
    F -->|Retour au salon| S
    F -.->|Rejouer ensemble| A
    S -.-> H[Profil, historique<br/>et classement général]

    classDef relecture fill:#fde7c7,stroke:#8a4b00,color:#2b0f08
    classDef afaire fill:#ffffff,stroke:#6b6b6b,color:#2b0f08,stroke-dasharray:5 4
    class C,S,N,A relecture
    class P,F,H afaire
```

Contour plein : écran codé, en relecture (PR 23). Contour pointillé : écran à faire. Flèche pointillée : l'API manque aussi, en tout ou en partie.

| Étape | Ce que fait le joueur | Ce qui peut mal se passer | Stories |
|---|---|---|---|
| Inscription et connexion | Crée un compte (pseudo et mot de passe), se connecte ou joue en invité | Pseudo déjà pris, identifiants refusés, trop d'essais | US01 |
| Salon | Filtre les parties publiques ouvertes, ou saisit un code | Liste vide : on lui propose de créer une partie | US02 |
| Création | Choisit nom, accès public ou privé, mode, contenu, fin et nombre de joueurs. Reçoit un code | Champ invalide : message sous le champ. Hard : avertissement 18+ à accepter | US12 |
| Salle d'attente | Voit les autres arriver, se dit prêt. L'hôte lance à partir de 3 joueurs tous prêts | L'hôte part : son rôle est transféré | US13, US19, US22 |
| Partie | Enchaîne les manches : pose, vote, résultat | Coupure : il retrouve sa main et son score en revenant. Moins de 3 joueurs pendant 120 s : partie abandonnée | US03 à US05, US07, US09, US20 |
| Fin de partie | Voit le vainqueur et le classement, retourne au salon ou propose une revanche | Égalité en tête : manche de départage avant la fin | US15, US21 |
| Historique et classement | Revoit ses parties et le classement général | Aucune partie jouée : liste vide | US23 |

## Comment lire les diagrammes

Le temps descend. Une flèche pleine est une demande, une flèche pointillée est une réponse. Un bloc `alt` montre des cas qui s'excluent, `loop` une répétition, `par` des actions en même temps.

Deux règles valent partout :

- **Le navigateur demande, le serveur décide.** L'écran peut griser un bouton, mais c'est l'API qui accepte ou refuse.
- **Le serveur ne prévient jamais le navigateur.** C'est le navigateur qui redemande l'état : toutes les 3 s au salon et en salle d'attente, toutes les 1 s pendant la partie (ADR-0001).

## Parcours 1 : rejoindre une partie par code

**Qui** : un joueur connecté, à qui un ami a donné un code. **Stories** : US02, US19. **État** : API dans `main`, écran en relecture (PR 23).

```mermaid
sequenceDiagram
    actor J as Joueur
    participant N as Navigateur
    participant A as API
    participant B as Base

    J->>N: Saisit le code K7P2QX (ou ouvre le lien)
    N->>A: POST /api/rooms/join
    A->>B: Cherche la room et la verrouille
    B-->>A: Room, ou rien
    alt Code inconnu, ou partie finie
        A-->>N: 404 INVALID_CODE
        N-->>J: « Aucune partie ouverte avec ce code. »
    else Déjà dans une autre partie, partie commencée ou complète
        A->>B: Note le refus au journal
        A-->>N: 409 ALREADY_IN_ROOM, ROOM_STARTED ou ROOM_FULL
        N-->>J: Message qui explique le refus
    else Place libre
        A->>B: Ajoute le joueur, version + 1
        A-->>N: 200 et le détail de la room
        N-->>J: Salle d'attente
        loop Toutes les 3 s
            N->>A: GET /api/rooms/{id}/state?since=version
            A-->>N: Nouvel état, ou « rien de neuf »
        end
        Note over J,N: Les autres joueurs le voient arriver de la même façon
    end
```

**À retenir**

- La room est **verrouillée** avant de compter les places. Si deux joueurs visent la dernière place, l'un entre, l'autre reçoit `ROOM_FULL`.
- Les essais de code sont limités à 10 par minute, pour empêcher de deviner un code (429).
- Un joueur déjà dans cette partie qui rouvre le lien y retourne simplement.

## Parcours 2 : jouer une manche

**Qui** : les joueurs d'une partie en cours. **Stories** : US03, US04, US05, US09, US20. **État** : API dans `main`, écran à faire (SKO-33).

```mermaid
sequenceDiagram
    actor J as Joueur
    participant N as Navigateur
    participant A as API
    participant B as Base

    Note over A,B: La manche est à l'étape « pose », échéance en base
    loop Toutes les 1 s, pendant toute la manche
        N->>A: GET /state?since=version
        A->>B: Échéance dépassée ? Si oui, étape suivante
        A-->>N: Carte noire, étape, heure de fin, qui a posé
    end
    N->>A: GET /hand
    A-->>N: Ses 7 cartes, jamais celles des autres

    J->>N: Choisit ses cartes, dans l'ordre des trous
    N->>A: POST /rounds/{id}/answers
    A->>B: Verrouille la room, vérifie étape, rôle et main
    alt Pose refusée
        A->>B: Note le refus au journal
        A-->>N: 409 TIME_UP, 422 CARD_NOT_IN_HAND, 403 JUDGE_CANNOT_ANSWER…
        N-->>J: Message qui explique le refus
    else Pose acceptée
        A->>B: Enregistre avec l'heure du serveur
        A-->>N: 201 et l'heure de réception
        N-->>J: « Carte posée »
    end

    Note over A,B: Tous ont posé, ou temps écoulé : étape « vote » (45 s)
    A-->>N: Réponses mélangées, sans leurs auteurs
    J->>N: Choisit une réponse (le juge seul en mode Juge)
    N->>A: POST /rounds/{id}/votes
    A->>B: Vérifie : pas la sienne, un seul vote
    A-->>N: 201

    Note over A,B: Vote complet, ou temps écoulé : étape « resultat » (8 s)
    A->>B: Calcule et enregistre points et bonus
    A-->>N: Gagnant, auteurs et points
    N-->>J: Résultat, puis manche suivante ou fin de partie
```

**À retenir**

- PHP ne tourne que pendant une requête : c'est la première interrogation **après** l'échéance qui fait avancer la manche pour tout le monde.
- Une manche sans aucune pose ou sans aucun vote est **annulée**, et la partie continue.
- Selon le type de manche : Classique (+1 au gagnant), Éclair (20 s pour poser, bonus de +2), Éliminatoire (la pire réponse perd 1 point).

## Parcours 3 : modérer une carte signalée

**Qui** : un joueur qui signale, puis un modérateur du studio. **Stories** : US10, US16, US17. **État** : API en relecture (PR 19), n8n sur la branche `feat/sko-38-n8n`, bouton « Signaler » à faire.

Le sujet cite « modérer un message signalé ». On ne peut pas signaler un message du chat : dans notre jeu, ce qu'on signale est une **carte**.

```mermaid
sequenceDiagram
    actor J as Joueur
    participant A as API
    participant B as Base
    participant O as n8n
    actor M as Modérateur

    J->>A: POST /api/cards/{id}/reports (motif)
    alt Déjà signalée par lui, ou carte d'une autre partie
        A-->>J: 409 ALREADY_REPORTED ou 403 NOT_MEMBER
    else Signalement valide
        A->>B: Enregistre le signalement et l'événement, ensemble
        A-->>J: 201, confirmation
        Note over A,O: Envoi par un programme à part : le joueur n'attend pas
        A->>O: Webhook signé « carte.signalee »
        O->>O: Vérifie la signature, lit le nombre de signalements
        alt 3 signalements ouverts ou plus
            O->>A: PUT /api/admin/cards/{id}/moderation : masquer
            A->>B: Carte inactive, signalements traités
            O->>M: E-mail « Carte masquée »
        else Moins de 3
            Note over O,M: Le modérateur décide lui-même
            M->>O: Ouvre le formulaire (mot de passe)
            O->>A: GET /api/admin/reports
            A-->>O: Cartes signalées, les plus signalées d'abord
            M->>O: Choisit une carte, lit son texte, décide
            O->>A: PUT /api/admin/cards/{id}/moderation
            alt Masquer
                A->>B: Carte inactive, signalements « traite »
            else Garder
                A->>B: Carte inchangée, signalements « rejete »
            end
            A-->>O: 200
            O-->>M: « Décision enregistrée »
        end
    end
```

**À retenir**

- n8n ne touche **jamais** la base : il passe par l'API, avec une clé et une signature.
- Le webhook ne contient ni le texte de la carte ni le nom de celui qui signale.
- **Limite actuelle** : masquer ne vaut que pour la partie en cours. La carte peut revenir dans la suivante (`docs/user-stories.md`, points à trancher).

## Ce qui a changé depuis la version d'Axel

| Avant | Maintenant | Pourquoi |
|---|---|---|
| Inscription avec un e-mail | Pseudo et mot de passe | Minimisation des données (RGPD) |
| Rejoindre une partie commencée comme spectateur | Refus 409 `ROOM_STARTED` | Pas de mode spectateur dans cette version |
| Manche aux enchères, solde, élimination | Classique, Éclair, Éliminatoire (perte d'1 point) | Décision SKO-18 du 18 décembre |
| L'outil no code lit et modifie la base | Il passe par l'API | Interdit par le sujet et le CDC |
| Modération seulement manuelle | Masquage automatique à 3 signalements, puis manuel | Automatisation 1 du CDC |
| Points à trancher : fin de partie, classement général | Fin par manches ou par points. Classement par victoires, puis par points | Décision SKO-7, contrat d'API |
