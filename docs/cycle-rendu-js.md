# Cycle de rendu du framework JS (SKO-13)

Comment une action du joueur, ou une donnée reçue du serveur, devient une mise à jour de l'écran.
Code : `frameworks/js/src/` (`component.js`, `vdom.js`, `store.js`, `sync.js`). Choix de l'algorithme de comparaison : ADR-0005.

## Vue d'ensemble

```mermaid
flowchart TD
    A["Clic du joueur<br/>(onClick)"] --> S
    B["Réponse du serveur<br/>(poller, toutes les 1 à 3 s)"] --> S
    C["Store partagé modifié<br/>(session, notification)"] --> U
    S["setState(partiel)<br/>nouvel objet d'état"] --> Q
    U["update()"] --> Q
    Q["scheduleRender(composant)<br/>regroupement dans une micro-tâche"] --> R
    R["render()<br/>nouvel arbre de vnodes"] --> P
    P["patch(ancien, nouveau)<br/>comparaison par position"] --> D
    D["DOM réel : seules les différences<br/>(texte, attributs, enfants ajoutés ou retirés)"] --> L
    L["onMount / onUpdate<br/>après insertion dans la page"]
```

## Les étapes une par une

1. **Déclencheur.** Trois sources :
   - un événement du joueur (`onClick`, `onInput`…) appelle une méthode du composant ;
   - le poller (`createPoller`, `sync.js`) reçoit un nouvel état de `GET /api/rooms/{id}/state`. Si rien n'a changé (`changed: false`), il ne fait rien ;
   - un store partagé (`createStore`) change et prévient ses abonnés.
2. **Mise à jour de l'état.** `setState(partiel)` crée un **nouvel** objet d'état (l'ancien n'est jamais modifié). L'ancien est gardé pour `onUpdate(prevProps, prevState)`.
3. **Regroupement.** `scheduleRender` met le composant dans une liste et programme **un seul** rendu dans une micro-tâche. Trois `setState` à la suite donnent un seul rendu.
4. **Nouveau DOM virtuel.** `render()` renvoie un nouvel arbre de vnodes créé avec `h()`. Il ne touche jamais au vrai DOM.
5. **Comparaison.** `patch(ancien, nouveau)` parcourt les deux arbres (voir ADR-0005) : même type → on garde le nœud réel ; type différent → on remplace ; enfants comparés par position.
6. **Mise à jour du DOM réel.** Seules les différences sont appliquées : `nodeValue` d'un texte, `setAttribute` / `removeAttribute`, ajout ou retrait d'écouteurs, ajout ou retrait d'enfants. Le focus et la saisie en cours sont conservés.
7. **Cycle de vie.** Une fois le DOM à jour, le framework appelle `onMount` (premier affichage) ou `onUpdate` (mises à jour). Au retrait, `onUnmount` puis le nettoyage automatique des écouteurs, minuteurs et abonnements (`addCleanup`).

## Exemple réel : le joueur pose sa carte (écran de partie, SKO-33)

```mermaid
sequenceDiagram
    participant J as Joueur
    participant E as EcranPartie
    participant F as Framework (vdom)
    participant API as API PHP
    participant S as PageSalle (poller)
    J->>E: clic sur une carte
    E->>E: setState({ choix: [id] })
    E->>F: scheduleRender
    F->>F: render() puis patch()
    F-->>J: la carte passe en surbrillance (1 classe changée)
    J->>E: clic « Poser ma proposition »
    E->>API: POST /rooms/{id}/rounds/{mancheId}/answers
    API-->>E: 201 (reçu à hh:mm:ss.µs)
    E->>S: rafraichir()
    S->>API: GET /rooms/{id}/state?since=version
    API-->>S: nouvel état (aPose contient le joueur)
    S->>S: setState({ round })
    S->>F: nouvelles props pour EcranPartie
    F-->>J: « Proposition envoyée. On attend les autres (1 sur 2) »
```

Point important : après une action, l'écran affiche **l'état renvoyé par le serveur**, pas une supposition du navigateur. Le serveur reste la seule source de vérité (ADR-0001).
