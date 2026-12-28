# Inventaire des composants d'interface (SKO-16)

Composants réutilisables communs au framework SASS (`frameworks/sass/components/`, classes `c-`) et au front du jeu (`game/front/src/composants/`, classes `j-`).
Les 12 premiers sont **génériques** : ils sont dans le framework et ne contiennent aucune notion de jeu. Les suivants sont **propres au jeu** et s'appuient sur eux.

## Composants génériques (framework)

| # | Composant | Classe | Rôle | États / variantes | Propriétés (côté JS) |
|---|---|---|---|---|---|
| 1 | Bouton | `c-button` | Déclencher une action | primaire, `--secondary`, `--lg`, `--block` ; occupé (`aria-busy`), inactif (`aria-disabled`) | `texte`, `icone`, `variante`, `occupe`, `inactif`, `onClick` (`bouton()`) |
| 2 | Champ de formulaire | `c-field` | Saisir un texte avec libellé, aide et erreur | normal, invalide (`aria-invalid`) | `id`, `label`, `aide`, `erreur` (`champ()`) |
| 3 | Choix | `c-choice` | Case à cocher, bouton radio | coché, non coché, inactif | natif (`checked`, `name`) |
| 4 | Panneau | `c-panel` | Bloc de contenu encadré | `--elevated`, `--interactive` | contenu libre (en-tête, corps, pied) |
| 5 | Liste | `c-list` | Liste de personnes ou de résultats | `--divided`, élément courant (`aria-current`) | éléments |
| 6 | Avatar | `c-avatar` | Image ou initiales d'un joueur | `--sm`, `--lg` | `joueur`, `taille` (`avatar()`) |
| 7 | Badge | `c-badge` | Petite étiquette d'état | `--success`, `--warning`… | texte, icône |
| 8 | Onglets | `c-tabs` | Basculer entre plusieurs vues | onglet sélectionné (`aria-selected`) | motif ARIA « tabs » |
| 9 | Notification | `c-notification` | Message temporaire | info, succès, attention, danger | `texte`, `type` (`notifier()`) |
| 10 | Barre de progression | `c-progress` | Avancement (chargement…) | valeur 0 à 100 | `value`, `max` |
| 11 | Minuteur | `c-timer` | Compte à rebours | normal, `--warning`, `--critical` | temps restant, `--c-timer-progress` |
| 12 | Fenêtre modale | `c-modal` | Confirmation, réglages | ouverte, fermée (`<dialog>`) | titre, contenu, actions |

## Composants propres au jeu (front)

| Composant | Fichier | Rôle | États | Données |
|---|---|---|---|---|
| Carte noire | `EcranPartie.js` (`j-carte--noire`) | Phrase à trous de la manche | — | `carteNoire.texte`, `nbTrous` |
| Carte blanche | `EcranPartie.js` (`j-carte--blanche`) | Carte de la main, cliquable | normale, choisie (`aria-pressed`, rang 1/2/3) | `carte.texte`, `rang` |
| Main | `EcranPartie.js` (`j-main`) | Les 7 cartes du joueur | — | `GET /rooms/{id}/hand` |
| Proposition | `EcranPartie.js` (`j-proposition`) | Phrase complète à voter | votable, choisie, la mienne, gagnante | `propositions`, `estLaMienne` |
| Tableau des scores | `EcranPartie.js` (`j-scores`) | Classement en direct | juge, a posé, a voté | `participants[].score` |
| Podium | `FinPartie.js` (`j-podium`) | Les 3 premiers à la fin | or, argent, bronze, égalité | `classementFinal` |
| Joueur (salle d'attente) | `PageSalle.js` (`j-joueur`) | Joueur et son état | hôte, prêt, absent, place libre | `participants` |
| En-tête | `EnTete.js` | Logo, navigation, joueur connecté | connecté / invité | `session.joueur` |
| Bandeau de reconnexion | `elements.js` | Signale une coupure réseau | visible / caché | statut du poller |

Accessibilité commune : focus visible (`:focus-visible`), cibles d'au moins 44 px, états portés par les attributs ARIA (le CSS ne fait que les refléter), pas d'`aria-live` sur un minuteur.
