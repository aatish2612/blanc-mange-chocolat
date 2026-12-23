# Journal IA — Stratégie de concurrence et registre RGPD, SKO-23 (21 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.5), à la demande d'Alex.
- **Objectif** : rédiger les deux sections A3 du dossier de conception : la stratégie de gestion des actions concurrentes (justifiée) et le registre des données personnelles (finalité, durée, destinataires dont les services tiers).

## Prompt (résumé)

« Oui tu peux » (lancer SKO-23). Consigne : décrire ce qui est **réellement codé** sur les branches SKO-29, 30 et 31, citer les tests qui le prouvent, ajouter deux schémas de séquence, et signaler les écarts au lieu de les masquer.

## Résultat

- `docs/concurrence.md` : verrou pessimiste `SELECT … FOR UPDATE` sur la room, comparaison avec le verrou optimiste, codes 409, minuteurs à échéance en base avancés à la requête suivante (horloge PostgreSQL), idempotence, limitation du débit, tableau des tests, deux schémas Mermaid (dernière place, échéance d'un minuteur).
- `docs/registre-donnees-personnelles.md` : registre donnée par donnée, destinataires (joueurs, IA, n8n), mesures, droits des personnes et 9 écarts à corriger.
- Nouveau test **LOB-19** : 6 vrais processus PHP demandent les 2 dernières places en même temps ; exactement 2 entrent, 4 reçoivent `409 ROOM_FULL`. 61 tests verts.
- `docs/modele-donnees.md` : la phrase sur la concurrence décrivait un verrou optimiste qui n'existe pas ; corrigée.

## Corrections apportées pendant la session

- Le test « 6 joueurs pour 2 places » cité dans la consigne **n'existait pas** (LOB-09 teste une room pleine, mais une requête après l'autre). Il a été écrit, puis vérifié par une contre-épreuve : sans `FOR UPDATE`, LOB-19 et PAR-16 échouent.
- La consigne parlait de « room.version et erreurs 409 » comme d'un verrou optimiste. En lisant le code : `room.version` ne sert qu'à la synchronisation ; les 409 viennent des règles métier vérifiées sous verrou. Le document le dit, et liste les trois textes qui affirment le contraire (migration 0002, ADR-0001, CLAUDE.md).
- Le commentaire de la migration 0001 annonce Argon2id, alors que le code utilise bcrypt (`PASSWORD_DEFAULT`). Signalé (écart E8).

## Analyse critique

- **Risque d'hallucination évité** : un registre RGPD écrit « de mémoire » aurait annoncé l'export, la purge et l'anonymisation comme faits. Le code montre qu'ils ne le sont pas (écarts E1 à E3). Toujours vérifier dans le code avant d'affirmer.
- **À vérifier par Alex** : la base légale (contrat / intérêt légitime) est un choix raisonnable pour un service fictif, pas un avis juridique.
- **Limites** : pas de test de deux votes simultanés ; les règles pour l'IA et n8n sont des engagements (pas encore de code), à reporter dans le contrat webhooks (SKO-36).
