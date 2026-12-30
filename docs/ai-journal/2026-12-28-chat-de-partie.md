# Journal IA — Chat de partie côté serveur (28 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : coder les deux routes du chat du contrat OpenAPI, avec limitation du débit et refus des messages vides ou trop longs (cahier des charges).

## Prompt (résumé)

« Oui » à la proposition de coder le chat côté serveur. Le front n'est pas touché.

## Résultat

- Migration 0012 (table `message`), `Chat/MessageRepository` (SQL seul), `Chat/ChatService` (règles), `Chat/ChatController` (2 routes), 11 tests (`ChatTest.php`).
- Contrat complété : `dernierMessageId` dans les deux réponses de `GET /state`, 100 messages au plus par réponse, codes 422 et 429 sur la lecture.

## Corrections apportées pendant la session

- LOB-16 vérifie la liste exacte des champs de la réponse minimale de `/state` : il a échoué à l'ajout de `dernierMessageId`, et a été mis à jour.

## Analyse critique

- **À savoir expliquer** : pourquoi un message n'augmente pas `room.version` ; pourquoi l'envoi verrouille la room ; pourquoi le texte est stocké brut et échappé à l'affichage ; pourquoi la limite est par joueur et pas par IP.
- **Choix faits sans décision d'équipe** : 5 messages par 10 s, 280 caractères (contrat), chat ouvert aussi en salle d'attente et après la partie, messages effacés avec le compte.
- **Limites** : un message envoyé deux fois (réseau lent) est enregistré deux fois ; pas de signalement de message ; l'effacement à 30 jours se fait à l'envoi suivant, pas à heure fixe (la lecture les ignore déjà).
- **Mise à jour du 30 décembre 2026** : la PR 22 anonymise le compte au lieu de l'effacer. Les messages ne partaient donc plus en cascade, et CHAT-10 l'a détecté pendant la fusion d'essai. `JoueurRepository::anonymize()` les efface maintenant.
