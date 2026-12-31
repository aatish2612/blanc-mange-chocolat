# Cahier de tests : règles du jeu

Ticket : SKO-54. Règles de remplissage, codes des risques (F1, T1…) et campagnes : [stratégie de tests](strategie-tests.md).

**Comment lire le résultat obtenu.** Chaque cas correspond à un test automatique. « Réussi » veut dire que le programme a comparé la vraie réponse au résultat attendu et qu'elles sont égales. La colonne reprend les valeurs vérifiées.

**Environnement de la campagne C1** : code de `main` (commit `6a2f38c`), PHP 8.3.6, PostgreSQL 16.16, hors Docker. Le projet utilise PHP 8.4 et PostgreSQL 18 dans Docker : tous les cas y ont été rejoués avec succès par Alexandre le 31 décembre 2026 (campagne C4).

**Rejouer** toute la suite, ou un seul test avec `FILTRE` :

```bash
docker compose exec api php game/api/tests/run.php
docker compose exec -e FILTRE=CON- api php game/api/tests/run.php
```

**Le temps n'est pas attendu pour de vrai.** Pour tester la fin d'un minuteur, le test recule l'heure de fin en base. **Les actions simultanées, elles, sont réelles** : plusieurs processus PHP, chacun avec sa connexion, bloqués ensemble puis libérés.

**Limite** : les requêtes traversent toute l'application (middlewares, routeur, contrôleur, base), mais pas le réseau. Le trajet complet depuis un navigateur est vérifié par la recette.

## Vue d'ensemble

| ID | Objectif | Statut |
|---|---|---|
| JEU-01 | Lancement de la partie | Réussi |
| JEU-02 | Égalité en mode Collectif | Réussi |
| JEU-03 | Bonus de rapidité | Réussi |
| JEU-04 | Manche Éliminatoire | Réussi |
| JEU-05 | Égalité en fin de partie | Réussi |
| JEU-06 | Trop peu de joueurs connectés | Réussi |
| JEU-07 | Poser la carte d'un autre joueur | Réussi |
| JEU-08 | Le juge essaie de poser | Réussi |
| JEU-09 | Un joueur choisit à la place du juge | Réussi |
| JEU-10 | Voter pour soi | Réussi |
| JEU-11 | Poser après la fin du temps | Réussi |
| JEU-12 | Espionner les cartes des autres | Réussi |
| JEU-13 | Un inconnu agit dans la partie | Réussi |
| JEU-14 | 6 joueurs pour 2 places | Réussi |
| JEU-15 | Le temps expire pendant qu'une pose attend | Réussi |
| JEU-16 | Double clic : deux poses identiques | Réussi |
| JEU-17 | Deux poses différentes au même instant | Réussi |

**17 cas : 17 réussis, 0 échoué, 0 bloqué** (campagne C1, 30 décembre 2026).

## Déroulement et points

### JEU-01 : Lancement de la partie

| Champ | Contenu |
|---|---|
| Objectif | Chaque joueur reçoit sa main et la manche 1 démarre |
| Préconditions | 3 joueurs dans la même room, tous prêts |
| Étapes | 1. L'hôte lance la partie<br>2. Lire l'état, puis la main de chaque joueur |
| Données | 3 joueurs, mode Juge |
| Résultat attendu | 7 cartes chacun, aucune carte en double, manche 1 Classique, l'hôte est juge, fin de pose fixée par le serveur (60 s + 20 s par trou en plus) |
| Résultat obtenu | Conforme, écart d'échéance de 1 s au plus |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-01 |
| Couvre | US03, US13, T3 |

### JEU-02 : Égalité en mode Collectif

| Champ | Contenu |
|---|---|
| Objectif | Départager : majorité, puis voix du juge, puis première carte posée |
| Préconditions | 3 propositions (aucune base nécessaire) |
| Étapes | 1. Donner 1 voix à chacune, le juge ayant voté 30<br>2. Donner 2 voix à 10 et à 20, le juge ayant voté 30 |
| Données | Propositions 10, 20, 30, posées dans cet ordre |
| Résultat attendu | 30 gagne, puis 10 gagne |
| Résultat obtenu | 30, puis 10 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ReglesTest.php`, REG-03 |
| Couvre | US04, F8 |

### JEU-03 : Bonus de rapidité

| Champ | Contenu |
|---|---|
| Objectif | Le premier à poser gagne un bonus seulement si sa carte reçoit une voix |
| Préconditions | 3 propositions (aucune base nécessaire) |
| Étapes | 1. Compter les points quand la première posée a 1 voix, sans gagner<br>2. Refaire avec 0 voix<br>3. Refaire en Éclair, quand le juge la choisit |
| Données | Proposition 10 posée en premier |
| Résultat attendu | +1, puis aucun bonus, puis +2 |
| Résultat obtenu | +1, aucun, +2 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ReglesTest.php`, REG-05 |
| Couvre | US09 |

### JEU-04 : Manche Éliminatoire

| Champ | Contenu |
|---|---|
| Objectif | La pire carte fait perdre 1 point, jamais en dessous de 0 |
| Préconditions | Partie à 4 joueurs en mode Juge |
| Étapes | 1. Jouer 6 manches<br>2. Désigner un joueur à 0 point à la manche 3<br>3. Désigner un joueur qui a des points à la manche 6 |
| Données | Eve à 0 point, Aatish avec des points |
| Résultat attendu | Eve reste à 0, Aatish perd 1 point, aucun bonus |
| Résultat obtenu | Eve 0, Aatish −1, aucun bonus |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-06 |
| Couvre | US04, US05 |

### JEU-05 : Égalité en fin de partie

| Champ | Contenu |
|---|---|
| Objectif | Une manche de départage est jouée par les ex æquo seulement |
| Préconditions | Partie Collectif à 3, limitée à 1 manche |
| Étapes | 1. Voter pour que Axel et Aatish aient 1 point chacun<br>2. Alex, qui n'est pas à égalité, essaie de poser<br>3. Jouer le départage |
| Données | Axel 1 point, Aatish 1 point |
| Résultat attendu | Manche 2 de départage, Alex refusé (403 `NOT_IN_TIEBREAK`), un seul vainqueur, sans bonus |
| Résultat obtenu | 403 `NOT_IN_TIEBREAK`, Axel gagne avec 2 points |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-09 |
| Couvre | US21 |

### JEU-06 : Trop peu de joueurs connectés

| Champ | Contenu |
|---|---|
| Objectif | La partie s'arrête au lieu de rester bloquée |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Rendre 2 joueurs silencieux depuis 2 minutes (heure reculée en base)<br>2. Lire l'état<br>3. Reculer le compteur de 121 s, puis relire l'état |
| Données | 1 joueur connecté sur 3 |
| Résultat attendu | Toujours en cours au début, puis `abandonnee` après 120 s, manche annulée |
| Résultat obtenu | `en_cours`, puis `abandonnee`, manche `annulee` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-12 |
| Couvre | US22, F3, F6 |

## Actions illégales envoyées directement à l'API

### JEU-07 : Poser la carte d'un autre joueur

| Champ | Contenu |
|---|---|
| Objectif | Le serveur vérifie la main, il ne fait pas confiance au navigateur |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Lire la main d'Aatish<br>2. Envoyer ses cartes à `POST …/answers` avec le jeton d'Axel |
| Données | Numéros des cartes d'Aatish |
| Résultat attendu | 422 `CARD_NOT_IN_HAND`, refus écrit dans `journal_action` |
| Résultat obtenu | 422 `CARD_NOT_IN_HAND`, refus journalisé |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-02 |
| Couvre | US03, **F1** |

### JEU-08 : Le juge essaie de poser

| Champ | Contenu |
|---|---|
| Objectif | En mode Juge, le juge ne joue pas de carte |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Envoyer `POST …/answers` avec le jeton du juge |
| Données | Cartes valides du juge |
| Résultat attendu | 403 `JUDGE_CANNOT_ANSWER` |
| Résultat obtenu | 403 `JUDGE_CANNOT_ANSWER` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-02 |
| Couvre | US03, **F1** |

### JEU-09 : Un joueur choisit à la place du juge

| Champ | Contenu |
|---|---|
| Objectif | Seul le juge désigne la carte gagnante |
| Préconditions | Même partie, tous ont posé, manche en vote |
| Étapes | 1. Envoyer `POST …/votes` avec le jeton d'Aatish, qui n'est pas juge |
| Données | Proposition d'Axel |
| Résultat attendu | 403 `NOT_JUDGE` |
| Résultat obtenu | 403 `NOT_JUDGE` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-03 |
| Couvre | US04, **F1** |

### JEU-10 : Voter pour soi

| Champ | Contenu |
|---|---|
| Objectif | En mode Collectif, personne ne vote pour sa propre carte |
| Préconditions | Partie Collectif à 3, tous ont posé |
| Étapes | 1. Alex envoie `POST …/votes` avec sa propre proposition |
| Données | Proposition d'Alex |
| Résultat attendu | 422 `OWN_PROPOSITION` |
| Résultat obtenu | 422 `OWN_PROPOSITION` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-05 |
| Couvre | US04, F8 |

### JEU-11 : Poser après la fin du temps

| Champ | Contenu |
|---|---|
| Objectif | L'heure du serveur décide, pas celle du navigateur |
| Préconditions | Partie à 3, minuteur de pose écoulé (heure reculée en base) |
| Étapes | 1. Aatish envoie sa pose<br>2. Lire l'état |
| Données | Cartes valides d'Aatish |
| Résultat attendu | 409 `TIME_UP`, passage au vote sans sa carte |
| Résultat obtenu | 409 `TIME_UP`, 1 seule proposition au vote |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-04 |
| Couvre | US20, F7, **T3** |

### JEU-12 : Espionner les cartes des autres

| Champ | Contenu |
|---|---|
| Objectif | L'API n'envoie pas ce qu'un joueur ne doit pas savoir |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Axel pose<br>2. Aatish lit l'état pendant la pose<br>3. Tous posent, puis lire l'état pendant le vote |
| Données | État vu par un autre joueur |
| Résultat attendu | Pendant la pose : qui a posé, jamais quoi. Pendant le vote : les cartes, sans auteur |
| Résultat obtenu | Aucune proposition visible en pose ; au vote, seulement `id`, `cartes`, `estLaMienne` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-02 et PAR-03 |
| Couvre | US04, **F2** |

### JEU-13 : Un inconnu agit dans la partie

| Champ | Contenu |
|---|---|
| Objectif | Être connecté ne suffit pas, il faut être membre de la room |
| Préconditions | Partie à 3, plus un compte « Intrus » hors de la partie |
| Étapes | 1. Avec le jeton d'Intrus : lire une main, poser, voter |
| Données | Jeton valide d'un non-membre |
| Résultat attendu | 403 aux trois demandes |
| Résultat obtenu | 403, 403, 403 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-14 |
| Couvre | **F1**, T9 |

## Actions simultanées

### JEU-14 : 6 joueurs pour 2 places

| Champ | Contenu |
|---|---|
| Objectif | La room ne dépasse jamais sa taille |
| Préconditions | Room de 4 places, 2 occupées |
| Étapes | 1. Bloquer la room depuis une autre connexion<br>2. Lancer 6 processus PHP qui rejoignent la room<br>3. Vérifier que les 6 attendent, puis débloquer |
| Données | 6 comptes différents |
| Résultat attendu | 2 entrent (200), 4 refusés (409 `ROOM_FULL`), 4 joueurs en base |
| Résultat obtenu | 2 × 200, 4 × 409 `ROOM_FULL`, 4 joueurs |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `RoomTest.php`, LOB-19 |
| Couvre | US02, **T1** |

### JEU-15 : Le temps expire pendant qu'une pose attend

| Champ | Contenu |
|---|---|
| Objectif | L'heure est vérifiée après l'attente du verrou, pas avant |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Bloquer la room<br>2. Axel pose depuis un second processus, qui attend<br>3. Faire expirer le minuteur, puis débloquer |
| Données | Cartes valides d'Axel |
| Résultat attendu | 409 `TIME_UP`, rien d'enregistré |
| Résultat obtenu | 409 `TIME_UP`, 0 réponse en base |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `PartieTest.php`, PAR-16 |
| Couvre | US20, **T1**, **T3** |

### JEU-16 : Double clic : deux poses identiques

| Champ | Contenu |
|---|---|
| Objectif | Un double envoi ne compte qu'une fois |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Bloquer la room<br>2. Envoyer deux fois la même pose depuis deux processus<br>3. Débloquer |
| Données | Mêmes cartes d'Axel, deux fois |
| Résultat attendu | 201 et 200, même réponse, 1 seule pose en base |
| Résultat obtenu | 201 et 200, réponses identiques, 1 pose |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ConcurrenceTest.php`, CON-01 (ajouté avec ce cahier) |
| Couvre | US03, **T1**, T2 |

### JEU-17 : Deux poses différentes au même instant

| Champ | Contenu |
|---|---|
| Objectif | Impossible de jouer deux fois dans la même manche |
| Préconditions | Partie lancée à 3 joueurs (Alex hôte et juge, Axel, Aatish), mode Juge, manche 1 en pose |
| Étapes | 1. Bloquer la room<br>2. Envoyer deux poses différentes du même joueur depuis deux processus<br>3. Débloquer |
| Données | Deux groupes de cartes de la main d'Axel |
| Résultat attendu | 201 et 409 `ALREADY_ANSWERED`, 1 seule pose en base |
| Résultat obtenu | 201 et 409 `ALREADY_ANSWERED`, 1 pose |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ConcurrenceTest.php`, CON-02 (ajouté avec ce cahier) |
| Couvre | **F1**, **T1** |

## Cas à ajouter à la prochaine campagne

Ces tests ne sont pas dans le code testé par C1 et C4 (`main` au commit `6a2f38c`). Ils ne sont donc pas comptés ici. Les PR 32 et 34 ont été fusionnées depuis, les PR 36 et 38 sont encore ouvertes au 31 décembre.

| PR | Sujet | Tests |
|---|---|---|
| 32 | Avatar | CPT-24 à CPT-27 |
| 34 | Chat : accès, longueur, débit, XSS | CHAT-01 à CHAT-11 |
| 36 | Historique et classement général | HIS-01 à HIS-07, CLG-01 à CLG-05 |
| 38 | Revanche, dont deux clics simultanés (REV-07) | REV-01 à REV-08 |
