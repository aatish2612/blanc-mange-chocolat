# ADR-0005 : Algorithme de comparaison du DOM virtuel

- Date : 28 décembre 2026
- Statut : proposé (à relire par Alexandre)
- Auteur : Aatish (rédigé avec Claude, IA)
- Ticket : SKO-14
- Code : `frameworks/js/src/vdom.js`

## Contexte

Le sujet interdit de reconstruire toute la page à chaque changement. Pendant une partie, l'écran change souvent : le chrono toutes les secondes, l'état du serveur toutes les secondes (ADR-0001), une carte sélectionnée à chaque clic. Si on remplaçait tout le HTML, le joueur perdrait le focus clavier, la saisie en cours et la position de défilement, et le lecteur d'écran relirait toute la page.

Le framework décrit donc l'interface avec des objets légers, les vnodes (`{ type, props, children }`), créés par `h()`. À chaque mise à jour, il compare l'ancien arbre au nouveau et n'applique au vrai DOM que les différences. Il reste à choisir **comment comparer**.

## Options étudiées

### 1. Comparaison par position (index)
Les enfants sont comparés deux à deux dans l'ordre : le 1er avec le 1er, le 2e avec le 2e, etc.
- Avantages : algorithme court (environ 15 lignes), facile à expliquer et à tester, coût linéaire.
- Inconvénients : si on insère un élément au début d'une liste, tous les suivants sont considérés comme modifiés ; un composant avec un état local déplacé dans une liste garde l'état de sa position.

### 2. Comparaison par clé (`key`)
Chaque enfant d'une liste porte une clé stable (ex. l'id d'une carte). On associe les anciens et les nouveaux enfants par clé, puis on déplace les nœuds réels.
- Avantages : insertions, suppressions et réordonnancements efficaces ; l'état suit le bon élément.
- Inconvénients : algorithme bien plus long (table des clés, calcul des déplacements), plus de cas limites (clés en double, clés manquantes), plus difficile à tester et à défendre à l'oral.

### 3. Pas de DOM virtuel : modifications manuelles du DOM
Chaque composant met à jour lui-même les nœuds concernés (`textContent`, `classList`…).
- Avantages : aucune comparaison, performance maximale.
- Inconvénients : le code de chaque écran devient impératif et fragile ; on perd l'idée « l'interface est une fonction de l'état ». Ne répond pas à l'objectif du framework.

## Décision

**Option 1 : comparaison par position**, avec ces règles (fonction `patch` de `vdom.js`) :

| Cas | Action |
|---|---|
| pas d'ancien vnode | on crée le nœud réel et on l'ajoute |
| pas de nouveau vnode | on démonte (nettoyage des composants) et on retire le nœud |
| types différents (`ul` contre `p`, ou deux composants différents) | on remplace tout le sous-arbre, sans comparer plus loin |
| deux nœuds texte | on ne change `nodeValue` que si le texte a changé |
| même composant | on garde l'instance et son état local, on lui passe les nouvelles props, il se redessine |
| même élément | on garde le nœud réel, on compare les props (`updateProps`) puis les enfants (`patchChildren`) |

**Comparaison des attributs** (`updateProps`) : les props disparues sont retirées, et seules celles dont la valeur a changé sont appliquées. Les écouteurs (`onClick`) sont retirés puis remis. `value` et `checked` sont comparés à l'état réel du champ, que l'utilisateur a pu modifier. Les URL dangereuses (`javascript:`) sont refusées et une chaîne passée comme écouteur est rejetée (sécurité, `security.js`).

**Regroupement des rendus** : plusieurs `setState` dans le même tour ne déclenchent qu'un seul rendu, fait dans une micro-tâche (`scheduleRender`), avant que le navigateur ne repeigne l'écran.

### Pourquoi ce choix
- Nos listes sont **courtes** : au plus 8 joueurs, 7 cartes en main, 7 propositions. Le surcoût de la comparaison par position est négligeable.
- Elles sont **rarement réordonnées** : la main d'un joueur ne change qu'au début d'une manche, et le serveur renvoie les propositions dans un ordre stable (`PartieVue::manche`).
- Le code reste **lisible et testé** (`frameworks/js/tests/vdom.test.js`), et on peut l'expliquer entièrement en soutenance.

## Conséquences et limites connues

- **Règle d'écriture des écrans** : une partie conditionnelle de l'écran doit garder sa place. On écrit `h('div', null, condition && h(...))` plutôt que de faire apparaître ou disparaître un nœud au milieu de ses frères, sinon tous les suivants sont décalés et recréés. Cette règle est appliquée dans `App.js` (en-tête) et `EcranPartie.js` (phase de la manche).
- **Listes réordonnées** : l'affichage reste correct, mais des nœuds sont recréés au lieu d'être déplacés. Le classement des scores (trié par points) est dans ce cas : acceptable pour 8 lignes.
- **État local dans une liste** : un composant avec état placé dans une liste garderait l'état de sa position. Nos éléments de liste sont des fonctions sans état (`avatar()`, `bouton()`), donc le problème ne se pose pas aujourd'hui.
- **Évolution possible** : la prop `key` est déjà réservée (ignorée par `setProp`). Si une liste longue ou souvent réordonnée apparaît (ex. historique de discussion), on pourra ajouter une comparaison par clé dans `patchChildren` sans changer l'API des composants.
