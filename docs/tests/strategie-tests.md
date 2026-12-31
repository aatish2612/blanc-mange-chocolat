# Stratégie de tests

Ticket : SKO-54 (sujet, partie Q1). Rédigé avec l'aide de Claude (IA), à relire par le groupe.

- Cahiers : [framework PHP](cahier-framework-php.md) (15 cas) et [règles du jeu](cahier-regles-jeu.md) (17 cas). Le cahier du framework JavaScript est le ticket SKO-55 (Aatish).
- Cas d'usage (US01…) : [user stories](../user-stories.md).

## 1. Types de tests

Chaque type répond à une question différente. Un seul type ne suffit pas : une règle peut être juste dans le code et mal affichée à l'écran.

| Type | Question | Comment | Cas d'usage | Risques | État au 30 décembre |
|---|---|---|---|---|---|
| Fonctionnel | La règle est-elle bien appliquée ? | Tests des règles sans base (`REG`) et de chaque brique des frameworks | US04, US09, US20, US21 | F4, F6, F7, F8 | Automatique |
| Intégration | L'API et la base marchent-elles ensemble ? | Requêtes à l'application complète, sur une vraie base PostgreSQL de test | US01 à US05, US12, US13, US22 | F3, F5, T1, T3, T8 | Automatique |
| Sécurité | Que se passe-t-il si on triche ? | Actions illégales, injections SQL, jetons faux, trop d'essais | US01, US03, US04, US16 | F1, F2, T9 | Automatique |
| Accessibilité | Tout le monde peut-il jouer ? | Audit RGAA de 5 écrans, clavier seul, lecteur d'écran | US27 | Aucun risque noté en A1 : manque à combler | À faire |
| Recette | Un joueur peut-il aller au bout ? | Scénarios complets, joués à la main dans des navigateurs | US02, US07, US16, US17, US21 | F9, T2, T4 | À faire (SKO-39) |

**Pas encore testé** : la génération des cartes par IA (T5, T6, T7), car elle n'est pas codée (SKO-34). T10 (fuite de secrets) se vérifie en relisant le dépôt, pas par un test automatique. F10 (spam dans le chat) a des tests depuis la PR 34 (`ChatTest.php`), à ajouter au cahier à la prochaine campagne.

### Les risques cités

Analyse complète : ticket SKO-25. Les plus critiques sont en gras.

| Code | Risque | Code | Risque |
|---|---|---|---|
| **F1** | Action illégale envoyée directement à l'API | **T1** | Actions simultanées perdues ou appliquées deux fois |
| **F2** | Lire les cartes des autres | T2 | Réseau lent, double envoi |
| F3 | Joueur déconnecté pendant une manche | **T3** | Comptes à rebours décalés |
| F4 | Juge qui ne choisit pas | T4 | Perte de connexion |
| F5 | L'hôte quitte la partie | **T5** | Service d'IA en panne ou lent |
| F6 | Moins de 3 joueurs actifs | T6 | Cartes d'IA en double |
| F7 | Joueur inactif qui bloque la manche | T7 | Coût de l'IA trop élevé |
| F8 | Vote faussé en mode Collectif | T8 | Trop de requêtes d'interrogation |
| F9 | Contenu choquant | T9 | Injection SQL, XSS, code deviné |
| F10 | Spam dans le chat | T10 | Fuite de secrets |

## 2. Règles communes

- **Format unique** : identifiant, objectif, préconditions, étapes, données, résultat attendu, résultat obtenu, statut, date, testeur.
- **Statuts** : *réussi* (obtenu = attendu), *échoué* (différent), *bloqué* (impossible à exécuter, par exemple parce qu'un autre défaut empêche d'y arriver).
- **On n'écrit que ce qui a été exécuté**, avec le nom de celui qui a lancé le test. Un test lancé par l'IA porte « Claude (IA) ».
- **Base séparée** : les tests de l'API créent et vident `bmc_test`. La base de développement n'est jamais touchée.
- **Un défaut corrigé reçoit un test** qui échoue avant la correction et réussit après. Le défaut ne peut pas revenir sans être vu.

## 3. Campagnes

Une campagne a lieu à la fin de chaque sprint et avant le gel de la version. Après une correction, on rejoue d'abord le cas concerné, puis toute la suite.

```bash
docker compose exec api php frameworks/php/tests/run.php
docker compose exec api php game/api/tests/run.php
(cd frameworks/js && node --test "tests/*.test.js")
(cd game/front && node --test "tests/*.test.js")
```

| N° | Date | Testeur | Code testé | Environnement | Résultat |
|---|---|---|---|---|---|
| C1 | 30 déc. 2026 | Claude (IA) | `main` (`6a2f38c`) + `ConcurrenceTest.php` | PHP 8.3.6, PostgreSQL 16.16, hors Docker | Framework PHP 77/77, API du jeu 92/92, framework JS 45/45, front 11/11 |
| C2 | 30 déc. 2026 | Alexandre | Branche `feat/sko-49-constructeur-requetes` (PR 39) | Docker du projet | Framework PHP 89/89, API du jeu 90/90 |
| C3 | 30 déc. 2026 | Alexandre | Branche `feat/sko-44-45-historique-classement` (PR 36) | Docker du projet | API du jeu 102/102 |
| C4 | 31 déc. 2026 | Alexandre | Branche `docs/sko-54-cahiers-tests` : `main` (`6a2f38c`) + `ConcurrenceTest.php` | Docker du projet | Framework PHP 77/77, API du jeu 92/92 |

**C4 rejoue les 32 cas des deux cahiers dans Docker** : tous réussis, comme en C1. Les fiches gardent la date et le testeur de C1, leur premier passage. C2 et C3 portent sur d'autres branches et ne contiennent pas JEU-16 ni JEU-17.

C1 est la première campagne écrite dans ce format. Avant, les tests étaient lancés à chaque PR et notés dans le journal d'IA, sans cahier.

**À prévoir** : une campagne à la fin du sprint, une après la fusion des PR 35, 36, 38 et 39 (les PR 32, 34 et 37 sont fusionnées, mais pas encore couvertes par une campagne), puis une dans Docker au gel de la version 1.0.0.

## 4. Scénarios de recette

Proposition à dérouler sur la version 1.0.0 (SKO-39). **Aucun n'a encore été joué comme recette.**

| N° | Scénario | Déclenchement | Résultat attendu | Critère de réussite |
|---|---|---|---|---|
| R1 | Rejoindre une partie privée | Un hôte crée une partie privée et donne son code | Le joueur entre avec le code, l'hôte le voit arriver | Visible des deux côtés en 5 s au plus, sans recharger |
| R2 | Partie complète à 3 | 3 joueurs prêts dans 3 navigateurs, l'hôte lance | Les manches s'enchaînent jusqu'au classement final | Classement identique sur les 3 écrans, aucun rechargement |
| R3 | Coupure en pleine manche | Le réseau d'un joueur est coupé 20 s, puis rétabli | Message de reconnexion, puis retour dans la partie | Même main et même score qu'avant la coupure |
| R4 (no code) | Masquage automatique | 3 joueurs signalent la même carte, n8n est lancé | La carte est masquée et un e-mail part au modérateur | Carte absente de la partie suivante, 1 seul e-mail |
| R5 (no code) | Modération à la main | Une carte est signalée une fois, le modérateur ouvre l'outil n8n | Il choisit « masquer » et la décision est enregistrée | Carte sortie de la liste à traiter, absente de la partie suivante |

Essai préparatoire de R4 et R5 : le 30 décembre, Alexandre a lancé n8n avec Docker (PR 37). Une carte signalée 3 fois par le script de démonstration a été masquée et l'e-mail est arrivé dans la fausse boîte mail. Il a masqué une autre carte à la main dans l'outil.

## 5. Traiter une anomalie

1. **Ticket** Linear : étapes pour reproduire, attendu, obtenu, cas de test concerné.
2. **Gravité**, selon le tableau ci-dessous.
3. **Correction** dans une branche `fix/…`, avec un test qui reproduit le défaut.
4. **Nouveau passage** du cas, puis de toute la suite.
5. **Clôture** : mise à jour du suivi avec la PR et la date.

| Gravité | Sens | Délai |
|---|---|---|
| Bloquante | On ne peut plus jouer, ou des données sont perdues ou exposées | Tout de suite, aucune version ne sort avec |
| Majeure | Une fonction importante ne marche pas, sans contournement simple | Avant la fin du sprint |
| Moyenne | Une fonction gêne, mais on peut continuer | Avant le gel |
| Mineure | Détail sans effet sur le jeu | Si le temps le permet, sinon notée comme connue |

## 6. Suivi des anomalies

Les gravités n'ont pas été notées à l'époque : elles ont été **proposées après coup**. Alexandre a validé celles de A5 et A6 le 31 décembre 2026 ; les autres restent à valider. Certaines anomalies ont été corrigées sans ticket, avant l'écriture de ce protocole.

| N° | Date de correction | Anomalie | Gravité | Correction | Test qui la surveille | État |
|---|---|---|---|---|---|---|
| A1 | 23 déc. | Supprimer un compte échoue si le joueur a déjà été juge | Majeure (proposée) | Compte anonymisé au lieu d'être effacé (SKO-40, PR 22) | CPT-21 à CPT-23 | Corrigée |
| A2 | 28 déc. | Une carte masquée revient à la partie suivante | Majeure (proposée) | Table des cartes retirées (PR 19) | WH-13 | Corrigée |
| A3 | 28 déc. | Un joueur absent bloque la salle d'attente | Moyenne (proposée) | Absents ignorés après 60 s (PR 25) | ABS-01 à ABS-06 | Corrigée |
| A4 | 28 déc. | Avec un ancien `.env`, le navigateur bloque toutes les réponses de l'API | Majeure (proposée) | Valeur de secours dans `docker-compose.yml` | Aucun | Corrigée, sans test |
| A5 | 29 déc. | Les boucles d'interrogation s'accumulent côté navigateur | Majeure (validée) | Requête programmée annulée (PR 28) | `sync.test.js` | Corrigée |
| A6 | | Le pseudo d'un invité n'est jamais libéré après sa déconnexion : le reprendre donne 409 `IDENTIFIER_TAKEN` (vérifié le 30 déc.) | Moyenne (validée) | À décider | À écrire | **Ouverte**, ticket à créer |
| A7 | | CPT-20 s'appelle « deux inscriptions simultanées », mais lance les deux l'une après l'autre. Il prouve que la base refuse le doublon, pas le cas simultané | Mineure (proposée) | Renommer, ou utiliser deux processus comme `CON-01` | CPT-20 | **Ouverte**, ticket à créer |
