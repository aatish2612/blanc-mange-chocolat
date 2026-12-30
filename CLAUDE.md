# CLAUDE.md — Blanc Mangé Chocolat

Instructions pour les assistants de code (Claude Code, Copilot, Codex…) travaillant sur ce dépôt.
Ce fichier est aussi le livrable **Q3** du sujet (« fichier d'instructions du projet, versionné et mis à jour au fil des sprints ») : toute décision d'équipe qui change une règle ci-dessous doit être reportée ici dans la même PR.

Dernière mise à jour : 16 décembre 2026 — sources : sujet « Projet Semestriel S1 3A » (Decode), cahier des charges v1.1 (Axel Dabadie) et décisions du groupe des 1er et 16 décembre 2026 (voir section 7).

---

## 1. Le projet en bref

- **Contexte** : projet semestriel PS1 3A, Decode, RNCP42200 Bloc 2. Groupe de 3 étudiants = équipe technique d'un studio de jeux web fictif.
- **Jeu** : *Blanc Mangé Chocolat*, jeu de cartes d'humour multijoueur inspiré de Blanc Manger Coco. Une carte noire (phrase à 1–3 trous) est tirée, les joueurs répondent avec leurs cartes blanches, la meilleure proposition gagne 1 point.
- **Angle retenu : B (temps limité)**, voir sections 6 et 7.
- **Livrable technique** : trois frameworks maison (PHP API, JS à états type « mini-React », SASS), puis le jeu construit avec eux, sans aucun rechargement de page, + outils internes no code + une brique d'IA (génération des cartes).
- **Dates fixes** : rendus le **mardi 19 janvier 2027**, soutenance le **mardi 26 janvier 2027** (10 min collectif + 20 min individuel par étudiant).

## 2. Règle d'or : le framework ne connaît pas le jeu

- Le code de `frameworks/` ne contient **aucune notion du jeu** : ni carte, juge, manche, room, main, joueur, score, partie (ni leurs équivalents anglais : card, judge, round, room, hand, player, score, game).
- Le sens de dépendance est toujours **jeu → framework**, jamais l'inverse.
- Si une fonctionnalité du jeu semble demander une modification du framework, elle doit être formulée de façon générique (ex. « store avec abonnements » et non « état de la manche »).
- Un test automatisé de généricité (recherche de termes interdits dans `frameworks/`) fait échouer la CI. Attention aux faux positifs (`main.js`, `point` dans `breakpoint`) : chercher par mots entiers.

## 3. Stack imposée — interdits absolus

| Domaine | Autorisé | Interdit |
|---|---|---|
| Back-end | PHP ≥ 8.2, POO, `declare(strict_types=1)`, PSR-4, Composer **uniquement** pour l'autoload et les outils de dev (analyse statique) | Symfony, Laravel, Slim, toute bibliothèque tierce à l'exécution |
| BDD | PostgreSQL (proposé par le CDC v1.1), MySQL ou MariaDB — choix tracé dans un ADR | ORM tiers |
| Front-end | JavaScript natif ES6, modules, framework maison | React, Vue, Angular, Svelte, jQuery, toute bibliothèque, tout task-runner/bundler |
| Styles | SASS (Dart Sass) + framework maison | Bootstrap, Tailwind, tout framework CSS |
| Synchro | Interrogation courte, longue ou Server-Sent Events, implémentée dans les frameworks maison | WebSocket (seulement en fonctionnalité supplémentaire) |
| No code | Une plateforme (n8n, Make…) reliée **uniquement** par l'API et les webhooks | Accès direct de l'outil no code à la base |
| Secrets | Clés côté serveur, `.env` local, `.env.example` versionné | Tout secret dans le dépôt ou côté client |

**Ne jamais proposer d'ajouter une dépendance** sans que l'équipe l'ait explicitement demandé. Si une bibliothèque semble utile, l'expliquer et laisser l'équipe décider.

## 4. Arborescence du dépôt (proposition, à confirmer dans l'ADR « structure du dépôt »)

```
frameworks/
  php/        # framework API : routeur, conteneur DI, Request/Response, validation, DAO, CLI
  js/         # framework front : composants, DOM virtuel, store, routeur, client HTTP, type_checker
  sass/       # tokens, mixins, fonctions, grille, composants, thèmes
game/
  api/        # application PHP du jeu (contrôleurs, services, règles, repositories)
  front/      # application JS du jeu (pages, composants du jeu, styles du jeu)
no-code/n8n/  # workflows n8n exportés (sans secret), script d'import, démo
demo-app/     # mini-application de preuve de généricité (< 300 lignes)
docs/
  adr/        # décisions d'architecture (ADR-01…)
  openapi.yaml
  ai-journal/ # journal des sessions IA (livrable Q3)
docker-compose.yml
.env.example
```

Mettre à jour cette section dès que la structure réelle diffère.

## 5. Exigences par framework (périmètre minimal du sujet)

**PHP (B1, B2)**
- Point d'entrée unique, objets Request/Response, réponses **exclusivement JSON** avec un **format d'erreur unique** (`code`, `message`, `details`).
- Routeur : méthodes HTTP, paramètres typés, groupes/préfixes, 404 et 405.
- Corps JSON, CORS, authentification, limitation du débit pris en charge par le framework.
- Conteneur d'injection de dépendances avec autowiring par Reflection.
- Exceptions centralisées, config `.env`, validateur (≥ 8 règles), ≥ 4 patrons de conception **documentés dans le code**, CLI ≥ 3 commandes (migrations, seed, liste des routes).
- PDO, **requêtes préparées exclusivement**, query builder, Repository, hydratation, migrations versionnées, seed : ≥ 50 joueurs et 1 000 parties terminées.
- Transactions sur toute action de jeu touchant plusieurs tables ; concurrence gérée par transaction + numéro de version.

**JavaScript (B3)**
- Composants : props, état local, cycle de vie (montage, mise à jour, démontage) avec **nettoyage des écouteurs et minuteurs**.
- DOM virtuel avec comparaison : **interdit de reconstruire toute la page** à chaque changement.
- Échappement systématique des données affichées (XSS). Jamais de `innerHTML` avec une donnée non échappée.
- Routeur côté client (History API), gardes d'accès, page 404.
- Client HTTP à base de Promises : timeout, nouvelles tentatives, erreurs, états de chargement exposés.
- Validation des props via le `type_checker` (v3 minimum, basé sur notre TP), aussi sur les constructeurs.
- Gestion du focus après rendu et régions ARIA live intégrées au framework.
- Synchro : pause quand l'onglet est masqué (Page Visibility API), fréquence adaptative.

**SASS (B5)**
- Architecture 7-1 ou ITCSS, nommage BEM.
- Tokens en maps SASS exposés en propriétés personnalisées CSS.
- ≥ 5 mixins (dont points de rupture) et ≥ 3 fonctions documentés ; utilitaires générés par `@each`/`@for`.
- Grille responsive, ≥ 12 composants, thèmes clair/sombre, `prefers-reduced-motion`, guide de style.

## 6. Règles du jeu à respecter côté serveur

- **Le serveur est l'arbitre** : toute règle est vérifiée côté serveur. Le client peut prévisualiser, jamais décider.
- Une action illégale envoyée directement à l'API est **refusée et journalisée** (horodatage, joueur, partie, action, motif, IP anonymisée).
- Codes proposés par le CDC v1.1 : 403 non-membre, 409 mauvaise étape / vote en double / version dépassée, 422 carte absente de la main ou utilisée deux fois, 429 débit dépassé.
- Les cartes des autres joueurs ne sont **jamais** renvoyées avant la révélation. L'auteur d'une proposition n'est révélé qu'après l'attribution des points.
- Minuteurs portés par le serveur (date limite stockée) ; le client calcule son compte à rebours à partir de l'heure serveur.
- Idempotence : une même action envoyée deux fois (réseau lent) ne s'applique qu'une fois.
- Mots de passe (comptes et rooms) hachés, jamais renvoyés par l'API. Jetons à durée limitée.

**Exigences propres à l'angle B (acté le 1er décembre 2026)**
- Au moins **6 joueurs possibles** dans une même partie (le CDC prévoit 3 à 8), jouable dès 3.
- Au moins **3 types de manches différents**. Le mode Juge ou Collectif s'applique à toute la room : il ne compte pas comme un type de manche. Les types restent à définir par l'équipe.
- **Compte à rebours synchronisé par le serveur**, avec moins de 1 s d'écart entre les joueurs.
- **Réponses horodatées par le serveur** à la réception ; aucune réponse n'est acceptée après la fin de la manche. L'heure du client n'est jamais utilisée pour une décision.
- **Bonus de rapidité calculé côté serveur** (règle exacte à définir par l'équipe).
- Pose simultanée des cartes par tous les joueurs concernés, dans le temps imparti.

Valeurs par défaut du CDC v1.1 (**à valider en groupe**, ne pas les traiter comme définitives) : 3 à 8 joueurs, main de 7 cartes, 1 à 3 trous, pose 60 s (+20 s par trou supplémentaire), vote 45 s, reconnexion 60 s, pause de 120 s sous 3 joueurs.

## 7. Décisions

### 7.1 Décisions actées (par les 3 membres du groupe, dates indiquées par décision ; 1er décembre 2026 sauf mention)

1. **Angle B (temps limité).** C'était l'angle prévu au départ ; il avait été laissé ouvert par erreur dans le CDC v1.1. Le maximum de 8 joueurs du CDC est compatible avec l'angle B. Exigences : voir section 6.
2. **Rooms : un seul type pour l'instant.** Un joueur crée la partie ; une room est générée avec un **code (ou un lien)** qu'il partage à ses amis pour qu'ils la rejoignent. Il n'y a pas, pour l'instant, de choix « publique ou privée » à la création.
   - ⚠️ **À vérifier avant le J3** : le sujet (B4) est cité dans nos documents comme exigeant une création « publique ou privée (code d'invitation) ». La formulation exacte n'a pas été retrouvée dans le sujet officiel : la relire. Si la conformité l'exige, prévoir le champ de visibilité dans le modèle de données dès maintenant (recommandation, pas encore une décision d'équipe).
   - Le code de room est un secret : s'il est stocké haché côté serveur (règle du CDC), il n'est affiché en clair qu'à la création. À trancher dans le modèle de données : comment l'hôte retrouve-t-il le lien d'invitation ?
3. **Mode Collectif : une seule proposition élue par manche.** En cas d'égalité des votes, la voix du juge départage (règle du CDC).
4. **Fin de partie et égalité** (décidé le 16 décembre 2026, ticket SKO-7). L'hôte choisit à la création le critère de fin : nombre de manches ou nombre de points. Un seul joueur marque par manche. En cas d'égalité en fin de partie (possible avec la fin par nombre de manches), une **manche de départage** est jouée entre les ex æquo uniquement.

### 7.2 Décisions encore ouvertes — ne rien trancher à la place de l'équipe

Si une tâche dépend d'un de ces points, **le signaler et demander** au lieu de supposer :

1. **Types de manches** (au moins 3 requis par l'angle B), règle exacte du bonus de rapidité, durées des minuteurs.
2. Plateforme no code, service d'IA et budget, mécanisme de synchro (le CDC propose l'interrogation courte adaptative), choix de la base de données.

## 8. Workflow Git (livrable Q2)

- Branche `main` protégée. Une branche par fonctionnalité : `feat/…`, `fix/…`, `docs/…`, `refactor/…`.
- **Conventional Commits** (`feat(php-router): add route groups`, `fix(game): reject vote on own proposal`). Jamais de `update`, `fix`, `changes` seuls.
- Toute PR est relue par un autre membre avant fusion et liée à un ticket.
- **Le code généré par IA est signalé dans la PR** (exigence du sujet).
- SemVer par framework : ≥ 3 tags chacun (`php-v0.1.0`…), un `CHANGELOG.md` par framework. v0.1.0 fin du sprint 1, v1.0.0 au gel (J5).
- Ne jamais lancer de commande Git destructrice (`reset --hard`, `push --force`, suppression de branche) sans l'expliquer et obtenir l'accord.

## 9. Qualité, sécurité, accessibilité

- Lancement complet (API + BDD + front) en **une commande** Docker Compose, documenté dans le README.
- Tests : ≥ 15 cas PHP, 15 cas JS, 15 cas de règles du jeu (dont actions illégales et simultanées), 5 scénarios de recette (dont 2 no code). Format unique : ID, objectif, préconditions, étapes, données, attendu, obtenu, statut, date, testeur.
- Sécurité : requêtes préparées, échappement, limitation du débit, contrôle des droits sur chaque action, CSRF, aucune donnée sensible renvoyée.
- Accessibilité RGAA : jouable au clavier, focus visible, ARIA live sans rafale (minuteur annoncé à 30/10/5 s seulement), info jamais portée par la couleur seule, contrastes ≥ 4,5, cibles tactiles ≥ 44 px.
- Jeu utilisable en « 3G lente » : états de chargement visibles, boutons désactivés pendant l'envoi.
- RGPD : aucune donnée réelle, données minimisées vers l'IA (pseudonymes uniquement), export et suppression du compte.
- Webhooks signés HMAC (horodatage + identifiant d'événement, rejet des rejeux) sur ≥ 3 événements ; routes d'admin protégées par une clé à portée limitée.

## 10. Comment l'IA doit travailler avec nous

Le sujet exige que **chaque étudiant puisse expliquer ligne par ligne le cœur des frameworks** (rendu, routeur, client HTTP, conteneur) devant un jury externe. Un seul « non acquis » invalide le bloc RNCP. En conséquence :

- Sur le **cœur des frameworks**, privilégier l'explication, le pseudo-code et la revue de notre code plutôt que de livrer une implémentation complète, sauf demande explicite.
- Expliquer **pourquoi** une solution est choisie et quelles alternatives existent. Ne pas présenter une supposition comme une certitude.
- Si une demande contredit ce fichier, le sujet ou le CDC, **le dire** avant de coder.
- Modifications ciblées : ne pas réécrire plusieurs fichiers quand un changement local suffit. Inspecter l'existant avant de modifier.
- Ne pas affirmer que « ça marche » sans l'avoir testé ; proposer la commande de vérification.
- Pas d'architecture pour des problèmes hypothétiques : simple, lisible, évolutif.
- À la fin d'une session significative, proposer un résumé au format du **journal IA** (`docs/ai-journal/`) : objectif, prompt, résultat, corrections apportées, analyse critique (erreurs, hallucinations, failles). Il en faut au moins 5 au rendu.

## 11. Documents de référence

- Sujet officiel : `2026-2027_3A_Projet Semestriel S1.pdf`
- Cahier des charges : v1.1 du 1er décembre 2026 (Axel Dabadie), à mettre à jour avec les décisions de la section 7.1
- Contrat d'API : `docs/openapi.yaml` (source de vérité entre front et back)
- ADR : `docs/adr/`
