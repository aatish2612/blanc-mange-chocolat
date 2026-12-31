# Cahier de tests : framework PHP

Ticket : SKO-54. Règles de remplissage, codes des risques (F1, T1…) et campagnes : [stratégie de tests](strategie-tests.md).

**Comment lire le résultat obtenu.** Chaque cas correspond à un test automatique. « Réussi » veut dire que le programme a comparé la vraie réponse au résultat attendu et qu'elles sont égales. La colonne reprend les valeurs vérifiées.

**Environnement de la campagne C1** : code de `main` (commit `6a2f38c`), PHP 8.3.6, PostgreSQL 16.16, hors Docker. Le projet utilise PHP 8.4 et PostgreSQL 18 dans Docker : tous les cas y ont été rejoués avec succès par Alexandre le 31 décembre 2026 (campagne C4).

**Rejouer** (le lanceur affiche une ligne par test) :

```bash
docker compose exec api php frameworks/php/tests/run.php
```

## Vue d'ensemble

| ID | Objectif | Statut |
|---|---|---|
| PHP-01 | Un paramètre typé devient un nombre | Réussi |
| PHP-02 | Un paramètre du mauvais type est refusé | Réussi |
| PHP-03 | Bonne adresse, mauvaise méthode | Réussi |
| PHP-04 | Groupes de routes imbriqués | Réussi |
| PHP-05 | Construire toute une chaîne de dépendances | Réussi |
| PHP-06 | Un service est partagé | Réussi |
| PHP-07 | Dépendance circulaire détectée | Réussi |
| PHP-08 | Les champs inattendus sont retirés | Réussi |
| PHP-09 | Champ obligatoire absent | Réussi |
| PHP-10 | Aucune conversion de type cachée | Réussi |
| PHP-11 | Longueurs et valeurs limites | Réussi |
| PHP-12 | Requête préparée : écrire puis relire | Réussi |
| PHP-13 | Injection SQL sans effet | Réussi |
| PHP-14 | Transaction annulée en cas d'erreur | Réussi |
| PHP-15 | Écriture sur une version dépassée | Réussi |

**15 cas : 15 réussis, 0 échoué, 0 bloqué** (campagne C1, 30 décembre 2026).

## Routeur

### PHP-01 : Un paramètre typé devient un nombre

| Champ | Contenu |
|---|---|
| Objectif | Le contrôleur reçoit un entier, pas un texte |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Déclarer `GET /articles/{id:int}`<br>2. Envoyer `GET /articles/42` |
| Données | `42` |
| Résultat attendu | Réponse `{"id":42}`, sans guillemets autour de 42 |
| Résultat obtenu | `{"id":42}` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `RouterTest.php`, « convertit un paramètre {id:int} en entier » |
| Couvre | T9 |

### PHP-02 : Un paramètre du mauvais type est refusé

| Champ | Contenu |
|---|---|
| Objectif | Une adresse mal formée n'atteint jamais le contrôleur |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Déclarer `GET /articles/{id:int}`<br>2. Envoyer `GET /articles/abc` |
| Données | `abc` |
| Résultat attendu | Erreur 404 |
| Résultat obtenu | Erreur 404 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `RouterTest.php`, « refuse un texte pour un paramètre {id:int} (404) » |
| Couvre | T9 |

### PHP-03 : Bonne adresse, mauvaise méthode

| Champ | Contenu |
|---|---|
| Objectif | Distinguer « n'existe pas » (404) et « méthode interdite » (405) |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Déclarer `GET` et `POST /articles`<br>2. Envoyer `DELETE /articles` |
| Données | Méthode `DELETE` |
| Résultat attendu | Erreur 405 avec les méthodes permises : `GET`, `POST` |
| Résultat obtenu | Erreur 405, `allowed` = `GET`, `POST` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `RouterTest.php`, « renvoie 405 avec les méthodes permises » |
| Couvre | Contrat d'API |

### PHP-04 : Groupes de routes imbriqués

| Champ | Contenu |
|---|---|
| Objectif | Le préfixe d'un groupe s'applique à toutes ses routes |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Créer un groupe `/api`, et dedans un groupe `/articles`<br>2. Envoyer `GET /api/articles/5`, puis `GET /api/health` |
| Données | `5` |
| Résultat attendu | `{"id":5}`, puis `{"ok":true}` |
| Résultat obtenu | `{"id":5}`, puis `{"ok":true}` |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `RouterTest.php`, « applique le préfixe d'un groupe, même imbriqué » |
| Couvre | Contrat d'API |

## Conteneur d'injection de dépendances

### PHP-05 : Construire toute une chaîne de dépendances

| Champ | Contenu |
|---|---|
| Objectif | Demander un service suffit, le conteneur crée le reste |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Lier l'interface de l'horloge à une horloge fixe<br>2. Demander le service, qui a besoin du journal, qui a besoin de l'horloge |
| Données | Horloge fixe qui répond `42` |
| Résultat attendu | L'horloge répond 42 à travers le service, et la valeur par défaut (10) est gardée |
| Résultat obtenu | 42 et 10 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ContainerTest.php`, « autowiring : construit toute la chaîne de dépendances » |
| Couvre | ADR-0003 |

### PHP-06 : Un service est partagé

| Champ | Contenu |
|---|---|
| Objectif | Une seule instance par requête, par exemple une seule connexion à la base |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Demander deux fois le même service |
| Données | Service de test |
| Résultat attendu | Les deux demandes donnent le même objet |
| Résultat obtenu | Même objet |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ContainerTest.php`, « un service est partagé par défaut (même instance) » |
| Couvre | ADR-0003 |

### PHP-07 : Dépendance circulaire détectée

| Champ | Contenu |
|---|---|
| Objectif | Une erreur claire au lieu d'une boucle infinie |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Créer A, qui a besoin de B, qui a besoin de A<br>2. Demander A |
| Données | `CycleATest`, `CycleBTest` |
| Résultat attendu | `ContainerException` qui montre la boucle |
| Résultat obtenu | `ContainerException` avec « CycleATest → CycleBTest → CycleATest » |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ContainerTest.php`, « une dépendance circulaire est détectée » |
| Couvre | ADR-0003 |

## Validation

### PHP-08 : Les champs inattendus sont retirés

| Champ | Contenu |
|---|---|
| Objectif | Un client ne peut pas s'ajouter un droit en glissant un champ en plus |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Définir des règles pour `pseudo` et `age`<br>2. Valider des données qui contiennent aussi `is_admin` |
| Données | `pseudo` = `alex_91`, `age` = 20, `is_admin` = true |
| Résultat attendu | Seuls `pseudo` et `age` sont renvoyés |
| Résultat obtenu | `pseudo` et `age` seulement |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ValidatorTest.php`, « des données valides sont renvoyées, sans les champs inattendus » |
| Couvre | F1, T9 |

### PHP-09 : Champ obligatoire absent

| Champ | Contenu |
|---|---|
| Objectif | Le client sait quel champ corriger |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Valider des données vides avec `pseudo` obligatoire |
| Données | `{}` |
| Résultat attendu | Erreur 422 `VALIDATION_FAILED`, détail sur `pseudo` |
| Résultat obtenu | Erreur 422 `VALIDATION_FAILED`, `pseudo` : « est obligatoire » |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ValidatorTest.php`, « champ obligatoire absent → 422 avec le détail par champ » |
| Couvre | US01 |

### PHP-10 : Aucune conversion de type cachée

| Champ | Contenu |
|---|---|
| Objectif | Le texte `"12"` n'est pas accepté comme un nombre |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Valider 4 champs, chacun avec un mauvais type |
| Données | `12` pour un texte, `"12"` pour un entier, `"oui"` pour un booléen, `"x"` pour un tableau |
| Résultat attendu | Les 4 champs sont en erreur |
| Résultat obtenu | Les 4 champs sont en erreur |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ValidatorTest.php`, « types : string, integer, boolean, array » |
| Couvre | F1 |

### PHP-11 : Longueurs et valeurs limites

| Champ | Contenu |
|---|---|
| Objectif | `min` et `max` comptent des lettres pour un texte, une valeur pour un nombre |
| Préconditions | Aucune (pas besoin de base) |
| Étapes | 1. Valider `été` avec exactement 3 caractères<br>2. Valider `6` avec un maximum de 5 |
| Données | `été`, `6`, liste d'un seul élément (minimum 2) |
| Résultat attendu | `été` accepté (un accent compte une fois), `6` et la liste refusés |
| Résultat obtenu | `été` accepté ; « doit valoir au plus 5 » ; « doit contenir au moins 2 éléments » |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `ValidatorTest.php`, « min et max : longueur pour un texte… » |
| Couvre | US01, US24 |

## Accès aux données

### PHP-12 : Requête préparée : écrire puis relire

| Champ | Contenu |
|---|---|
| Objectif | La couche d'accès rend ce qui a été écrit, avec les bons types |
| Préconditions | PostgreSQL joignable (variables `DB_*`), table temporaire `t_test` vide |
| Étapes | 1. Insérer une ligne avec des paramètres nommés<br>2. La relire par son `id` |
| Données | `id` = 1, `nom` = `Alex` |
| Résultat attendu | La ligne complète, `id` et `version` en entiers |
| Résultat obtenu | `id` 1, `nom` Alex, `version` 1 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `DatabaseTest.php`, « requête préparée : insertion puis lecture » |
| Couvre | T9 |

### PHP-13 : Injection SQL sans effet

| Champ | Contenu |
|---|---|
| Objectif | Un texte malveillant reste un simple texte |
| Préconditions | PostgreSQL joignable (variables `DB_*`), table temporaire `t_test` vide |
| Étapes | 1. Insérer un nom qui contient du SQL<br>2. Compter les lignes de la table |
| Données | `x'); DROP TABLE t_test; --` |
| Résultat attendu | La table existe toujours et contient 1 ligne |
| Résultat obtenu | La table existe, 1 ligne |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `DatabaseTest.php`, « une valeur malveillante reste une simple valeur » |
| Couvre | **T9** |

### PHP-14 : Transaction annulée en cas d'erreur

| Champ | Contenu |
|---|---|
| Objectif | Tout ou rien : pas de données à moitié écrites |
| Préconditions | PostgreSQL joignable (variables `DB_*`), table temporaire `t_test` vide |
| Étapes | 1. Ouvrir une transaction et insérer une ligne<br>2. Lancer une exception avant la fin<br>3. Chercher la ligne |
| Données | `id` = 3, `nom` = `fantôme` |
| Résultat attendu | Aucune ligne trouvée |
| Résultat obtenu | Aucune ligne trouvée |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `DatabaseTest.php`, « transaction annulée si une exception survient » |
| Couvre | **T1** |

### PHP-15 : Écriture sur une version dépassée

| Champ | Contenu |
|---|---|
| Objectif | Deux modifications parties de la même version : la seconde ne remplace pas la première |
| Préconditions | PostgreSQL joignable (variables `DB_*`), table temporaire `t_test` vide |
| Étapes | 1. Insérer une ligne en version 1<br>2. La modifier « si version = 1 »<br>3. Refaire la même modification « si version = 1 » |
| Données | `version` = 1 deux fois |
| Résultat attendu | 1 ligne modifiée, puis 0 |
| Résultat obtenu | 1, puis 0 |
| Statut | Réussi |
| Date | 30 décembre 2026 |
| Testeur | Claude (IA) |
| Test automatique | `DatabaseTest.php`, « verrou optimiste : une version dépassée modifie 0 ligne » |
| Couvre | **T1** |

## Autres tests du framework

Le sujet demande 15 cas sur ces quatre briques. Le framework a 77 tests automatiques en tout : authentification, middlewares, CORS, limitation du débit, webhooks signés et généricité sont aussi couverts, dans `frameworks/php/tests/`.

**À ajouter après la fusion de la PR 39** : le constructeur de requêtes (`QueryBuilderTest.php`, 12 tests) fait partie de la couche d'accès aux données. Il n'est pas encore dans `main`.
