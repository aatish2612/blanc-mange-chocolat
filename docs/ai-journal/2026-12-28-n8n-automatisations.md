# Journal IA : automatisations et outil de modération n8n (SKO-38)

- **Date** : 28 décembre 2026
- **Outil** : Claude (Claude Code), à la demande d'Alexandre
- **Objectif** : livrer la partie n8n du livrable B7 à partir du contrat SKO-36 et du code SKO-37.

## Prompt (résumé)

Faire SKO-38 : deux automatisations et l'outil de modération, sous forme de fichiers importables sans secret, testés si possible dans un n8n local. Rester économe.

## Résultat

- 4 workflows : réception des événements (automatisation 1), récapitulatif du lundi (automatisation 2), outil de modération, et un sous-workflow partagé qui signe les appels admin.
- Services Docker `n8n`, `n8n-import` et `mailpit` dans le profil `n8n`, script de démo, documentation `docs/no-code.md`.

## Corrections apportées pendant la session

- L'appel `GET` signé était refusé par l'API (« Le corps JSON doit être un objet ») : n8n envoie un contenu même quand le corps est vide. Lecture et écriture ont maintenant chacune leur nœud.
- n8n ne démarrait pas sur une machine sans IPv6 : adresse d'écoute fixée.
- Le script de démo continuait après une erreur de l'API, cachée derrière un « | » : la réponse est maintenant gardée avant d'être lue.
- Contrastes du formulaire n8n insuffisants : couleurs corrigées.

## Analyse critique

- Le déclenchement réel du lundi à 9 h n'a pas été observé, seulement l'exécution manuelle.
- L'image PHP du projet n'a pas pu être construite dans l'environnement de l'IA (réseau restreint) : l'API tournait en PHP 8.3 sur la machine. Le lancement complet avec Docker reste à vérifier par un membre du groupe.
- Le choix de n8n n'est pas encore acté par un ADR (SKO-12).
