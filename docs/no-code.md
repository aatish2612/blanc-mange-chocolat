# Outils internes no code (SKO-38)

- **Date** : 28 décembre 2026
- **Sujet** : livrable B7. Contrat technique : `docs/contrat-webhooks.md` (SKO-36), code de l'API : SKO-37.
- **Plateforme** : n8n 2.49.9 auto-hébergé. La décision est dans l'ADR-0006 (SKO-12), la grille de comparaison et la veille dans `docs/choix-plateforme-no-code.md`.
- **Fichiers** : `no-code/n8n/workflows/` (export des 4 scénarios, sans aucun secret).

## 1. Lancer

Dans `.env` : mettre `WEBHOOK_URL=http://n8n:5678/webhook/bmc` et remplir `WEBHOOK_SECRET`, `ADMIN_API_KEY`, `ADMIN_SIGNING_SECRET` et `MODERATION_PASSWORD` avec quatre valeurs différentes (`openssl rand -hex 32`).

```bash
docker compose --profile n8n up --build -d
```

| Adresse | Rôle |
|---|---|
| http://localhost:5678 | éditeur n8n (compte local à créer à la première visite) |
| http://localhost:5678/form/moderation | outil de modération (`MODERATION_USER` / `MODERATION_PASSWORD`) |
| http://localhost:8025 | Mailpit, fausse boîte mail : rien ne part sur Internet |

Les workflows sont importés au premier démarrage seulement. Pour les remplacer par ceux du dépôt (**les modifications faites dans l'éditeur sont perdues**) :

```bash
docker compose --profile n8n stop n8n
docker compose --profile n8n run --rm n8n-import force
docker compose --profile n8n up -d
```

Pour versionner une modification : menu « … » du workflow, *Download*, puis remplacer le fichier du dépôt en gardant le même `id`.

## 2. Les automatisations

| | Déclencheur | Condition | Action | Gain visé |
|---|---|---|---|---|
| **1. Carte signalée** | Webhook `carte.signalee` | 3 signalements ouverts ou plus | Masquer la carte par l'API, puis e-mail au modérateur | Une carte choquante disparaît en quelques secondes, même si personne n'est devant l'écran |
| **2. Récapitulatif** | Chaque lundi à 9 h | Au moins un événement en 7 jours | E-mail à l'équipe : parties, manches, durée moyenne, nouveaux joueurs | Plus de requêtes SQL à la main |

Une carte masquée l'est aussi dans les autres parties en cours et dans les suivantes (table `carte_retiree`, SKO-37).

Si le masquage échoue (API arrêtée, erreur), le modérateur reçoit un e-mail « À traiter » : un échec n'est jamais silencieux.

![Réception des événements : vérification de la signature, tri, puis automatisation 1 en haut et statistiques en bas](captures-n8n/reception.png)

![Récapitulatif du lundi, exécuté avec des données](captures-n8n/recapitulatif.png)

Les chiffres viennent des webhooks `partie.terminee` et `joueur.inscrit`, rangés dans une table interne de n8n (`bmc_evenements`). La route `GET /api/admin/stats` proposée au contrat n'est donc pas nécessaire. Limite : si n8n reste arrêté plus de 2 h 36 (les 5 tentatives d'envoi), l'événement est perdu pour les statistiques. Acceptable pour un récapitulatif, pas pour une facture.

## 3. L'outil de modération : note d'amélioration

**Avant.** Pour voir les cartes signalées, il fallait ouvrir la base PostgreSQL et écrire du SQL : lire `signalement`, retrouver la carte, modifier deux tables sans se tromper. Seul un développeur pouvait le faire, avec un accès complet aux données.

**Maintenant.** Un formulaire en trois écrans : ouvrir, choisir une carte, décider (masquer ou garder).

![Écran de décision : le texte d'une seule carte et le choix à faire](captures-n8n/outil-decision.png)

![Scénario de l'outil](captures-n8n/outil.png)

| Effet sur le modérateur | Comment |
|---|---|
| Moins de charge de travail | Les cas évidents (3 signalements) sont déjà masqués. La liste est triée, les plus signalées d'abord |
| Moins d'exposition aux contenus pénibles | La liste ne montre que des numéros. Le texte s'affiche après un choix, une carte à la fois, et jamais dans les e-mails |
| Moins de risque d'erreur | L'API fait les deux mises à jour dans une transaction. Pas d'accès à la base |
| Accessibilité | Champs avec étiquettes, contrastes corrigés (couleurs par défaut de n8n trop claires), information jamais portée par la couleur seule |

**Limites connues** : n8n déclare la page en anglais (`lang="en"`) et affiche « Select an option » : un lecteur d'écran lira le français avec une voix anglaise. Ce n'est pas réglable dans le nœud Form. Non testé avec NVDA ou VoiceOver.

## 4. Sobriété

- **Événement plutôt qu'interrogation** : n8n ne demande jamais à l'API « du nouveau ? ». Il ne travaille que lorsqu'il reçoit un webhook.
- **Filtrage en amont** : doublons ignorés, aucun appel à l'API sous 3 signalements, pas d'e-mail si la semaine est vide.
- **Données minimales** : ni texte de carte ni auteur dans le webhook, aucun pseudo dans la table de statistiques, lignes effacées après 35 jours, historique d'exécution après 7 jours.
- Profil Docker à part : l'image n8n (environ 2 Go) n'est téléchargée que par ceux qui en ont besoin.

## 5. Sécurité

| Risque | Protection |
|---|---|
| Faux événement envoyé à l'URL du webhook | Signature HMAC recalculée, sinon `401` |
| Vieux message renvoyé (rejeu) | Horodatage signé, refus au-delà de 5 minutes, et identifiant déjà vu ignoré |
| Appel des routes admin par un inconnu | Clé dédiée **et** signature avec un second secret |
| Accès à l'outil par un joueur | Identifiant et mot de passe, port ouvert sur `127.0.0.1` seulement |
| Secret publié dans le dépôt | Secrets dans `.env`, copiés dans le coffre chiffré de n8n. Les fichiers versionnés ne contiennent que leur nom |
| Texte de carte piégé (XSS) | HTML neutralisé avant affichage |
| Actions non traçables | Refus journalisés par l'API, exécutions visibles 7 jours dans n8n |

Écart avec le contrat (section 5.2) : le secret n'est pas lu par `$env` dans un nœud Code, car cela donnerait accès à toutes les variables d'environnement à tous les workflows. Le nœud Crypto lit le secret dans le coffre, puis un nœud Code compare sans s'arrêter à la première différence.

**Reste à faire hors démo locale** : HTTPS devant n8n, vraie boîte mail, et `task runners` externes (le mode interne est annoncé comme abandonné par n8n).

## 6. Scénarios de recette

Résultats obtenus le 28 décembre 2026 par Claude, avec n8n 2.49.9, PostgreSQL 18 et l'API sous PHP 8.3 lancée hors Docker. NC-01 à NC-06 rejoués le 30 décembre après la fusion de `main` (NC-02 en masquant, NC-05 sans l'API arrêtée, NC-06 avec une vraie partie jouée, sans rejouer la semaine vide) : mêmes résultats. **À rejouer par un membre du groupe** avant de les verser au rapport qualité.

| ID | Préconditions et étapes | Attendu | Obtenu |
|---|---|---|---|
| NC-01 | `sh no-code/n8n/demo-signalement.sh` | « Carte masquée », un e-mail dans Mailpit | Conforme |
| NC-02 | `sh no-code/n8n/demo-signalement.sh 1`, puis traiter la carte dans l'outil | Carte visible, puis décision enregistrée, puis « Rien à traiter » | Conforme (masquer et garder) |
| NC-03 | Envoyer un événement : mauvais secret, corps modifié, sans signature, vieux de 400 s | `401` à chaque fois | Conforme |
| NC-04 | Envoyer deux fois le même événement valide | Une seule action | Conforme |
| NC-05 | Signaler une carte que l'API ne connaît pas ; ouvrir l'outil avec l'API arrêtée | E-mail « À traiter » ; écran « Liste indisponible » | Conforme |
| NC-06 | Dans l'éditeur, bouton *Execute* du récapitulatif, avec puis sans activité | Un e-mail aux chiffres justes, puis aucun e-mail | Conforme |
| NC-07 | Attendre un lundi à 9 h | Le récapitulatif part seul | **Non testé** |
