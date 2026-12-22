# Journal IA : contrat webhooks API ↔ n8n (SKO-36)

- **Date** : 21 décembre 2026
- **Outil** : Claude (Claude Code), à la demande d'Alexandre
- **Objectif** : écrire le contrat entre l'API PHP (Alexandre) et n8n (Axel) : événements, format JSON, signature HMAC-SHA256 dans les deux sens, anti-rejeu, réessais, codes de réponse, secrets.

## Prompt (résumé)

Rédiger un document de contrat (pas de code de production) aligné sur le sujet B7, le CDC 5.3, l'OpenAPI et le schéma de signalement, avec un exemple de signature côté n8n et côté PHP qu'Axel puisse appliquer seul, et une explication simple de HMAC et de l'anti-rejeu.

## Résultat

- `docs/contrat-webhooks.md` : 3 événements exigés (`carte.signalee`, `partie.terminee`, `joueur.inscrit`) + `ping` de test, enveloppe commune, signature `v1=HMAC(secret, horodatage.corps)`, fenêtre de 300 s, anti-doublon sur l'identifiant d'événement, calendrier de réessais, routes admin avec clé dédiée + signature (méthode et chemin signés), codes d'erreur au format du framework.
- `.env.example` : `WEBHOOK_URL`, `ADMIN_API_KEY`, `ADMIN_SIGNING_SECRET` (sans valeur).
- Vecteurs de test : mêmes signatures obtenues avec PHP, Node.js et openssl. Fonction PHP de vérification testée (8 cas : valide, corps modifié, mauvais secret, trop vieux, sans horodatage…). Code du nœud n8n testé hors n8n, dans Node.js, avec un faux `this.helpers` (4 cas).

## Corrections apportées pendant la session

- Premier horodatage de test faux (1798459200 ne correspondait pas au 21 décembre 2026) : recalculé avec `date -u`, vecteurs régénérés.
- Première idée : vérifier dans n8n avec le nœud Crypto seul. Abandonnée comme méthode principale : d'après le forum n8n, ce nœud ne sait pas facilement concaténer l'horodatage et le corps brut binaire, et reconstruire le JSON (`toJsonString()`) peut changer les octets signés. Remplacée par la lecture du corps brut dans un nœud Code.

## Analyse critique

- Le code n8n n'a **pas** été exécuté dans un vrai n8n (connecteur n8n indisponible pendant la session). Deux points dépendent de l'installation d'Axel et sont signalés « à vérifier » : l'autorisation du module `crypto` dans le nœud Code et l'accès à `$env`.
- La comparaison du nœud IF (option B) n'est pas en temps constant : risque faible mais réel, écrit dans le contrat.
- Les routes admin n'ont pas de liste de requêtes déjà vues : choix assumé parce que les actions sont idempotentes. À revoir si une route admin non idempotente apparaît.
- Les routes `ping` et `stats` sont des propositions de l'IA, pas des exigences du sujet : à valider par l'équipe.
