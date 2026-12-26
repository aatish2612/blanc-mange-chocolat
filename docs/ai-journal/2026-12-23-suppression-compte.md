# Journal IA — suppression de compte par anonymisation, SKO-40 (23 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.5), à la demande d'Alex.
- **Objectif** : corriger `DELETE /api/me`, qui échouait (500) pour un joueur ayant déjà été juge, et qui, sinon, effaçait ses participations et cassait les parties des autres.

## Prompt (résumé)

« Je corrige le bug de suppression de compte (le joueur devient « Joueur supprimé », ses parties restent) ? » → « Oui ».

## Résultat

- Migration 0010 : `joueur.supprime_a` ; le pseudo « Joueur supprimé » n'est accepté que pour un compte supprimé ; l'unicité du pseudo ne vaut plus que pour les comptes actifs (l'ancien pseudo est libéré).
- `JoueurRepository::anonymize()` remplace le `DELETE` : pseudo remplacé, mot de passe effacé, toutes les sessions fermées, lien vers le journal des actions refusées retiré. Tout dans une transaction qui verrouille le joueur (il ne peut pas rejoindre une room pendant la vérification).
- Toujours 409 `IN_GAME` si le joueur est dans une room active.
- Tests : CPT-18 réécrit, CPT-21 (le bug : le juge supprime son compte, la partie et les stats des autres restent), CPT-22 (plusieurs comptes supprimés), CPT-23 (journal). 63/63, et 76/76 en simulant la fusion des PR 17 à 21.

## Analyse critique

- **Choix** : anonymiser plutôt qu'effacer. C'est permis par le RGPD si plus rien ne permet de retrouver la personne. L'identifiant reste, mais il n'est relié à aucune donnée personnelle.
- **Limites** : les webhooks déjà envoyés à n8n (PR 19, « joueur.inscrit ») contiennent l'ancien pseudo, dans `webhook_envoi.corps` et dans n8n. À traiter après la fusion de la PR 19. Les signalements faits par le joueur restent (modération).
