# Choix de la plateforme no code : veille et grille

- **Date** : 30 décembre 2026
- **Sujet** : livrable B7 (grille d'au moins 5 critères, au moins 2 plateformes) et veille (au moins 3 sources)
- **Décision** : n8n auto-hébergé, tracée dans l'ADR-0006. Ce document la justifie.
- **Statut** : notes proposées avec l'aide de l'IA, acceptées par Alexandre le 30 décembre, à relire par Aatish

## 1. Notre besoin

Recevoir les webhooks signés de l'API, rappeler ses routes d'administration, envoyer un e-mail, fournir un petit outil de modération. Le tout doit fonctionner sur nos PC, sans budget et sans mettre le jeu en ligne.

Plateformes comparées : **n8n** (édition Community, installée chez nous) et **Make** (en ligne, offre gratuite).

## 2. Grille

Notes : 0 = ne convient pas, 1 = faible ou non prouvé, 2 = correct, 3 = répond bien au besoin. Tous les critères ont le même poids.

| Critère | n8n Community | Note | Make gratuit | Note |
|---|---|:-:|---|:-:|
| **Fonctionnalités** | Nos 3 scénarios déclenchés et le sous-scénario commun tournent, formulaire de modération compris [essai] | 3 | 2 scénarios actifs au maximum, et module de code absent de l'offre gratuite [1]. Il nous en faut 3 | 1 |
| **Intégration par API** | Webhooks et appels HTTP signés, vérifiés [essai]. n8n est dans le même Docker que l'API : rien à exposer sur Internet | 3 | Webhooks et calcul HMAC-SHA256 disponibles [2] [3]. Mais pour masquer une carte, Make doit appeler notre API, qui devrait donc être publique. L'agent pour réseau local est réservé à l'offre Enterprise [1] | 1 |
| **Accessibilité** | Raccourcis clavier pour ajouter, parcourir et ouvrir un nœud [4]. Mais un utilisateur aveugle signale que l'éditeur est inutilisable avec son lecteur d'écran [5] | 1 | Aucune déclaration d'accessibilité trouvée le 30 décembre. Éditeur visuel lui aussi. Non testé | 1 |
| **Coût** | 0 €. Licence gratuite pour un usage interne ou non commercial [6]. Pas de limite d'exécutions indiquée [7] | 3 | 0 $ pour 1 000 crédits par mois, puis 12 $ par mois affichés pour l'offre Core [1] | 2 |
| **Impact environnemental** | Aucun chiffre officiel trouvé. Image Docker d'environ 2 Go, mais n8n ne tourne que lorsqu'on le lance | 1 | Aucun chiffre officiel trouvé. Rien à télécharger, serveurs partagés chez AWS (Europe ou Amérique du Nord) [1] | 1 |
| **Données et secrets** | Tout reste sur notre machine, secrets dans le coffre chiffré de n8n | 3 | Données et clés confiées à un tiers. Zone européenne possible, avec des exceptions pour certaines fonctions d'IA [8] | 2 |
| **Total sur 18** | | **14** | | **8** |

**Résultat : n8n.** Les deux critères qui décident sont l'intégration par API et les fonctionnalités de l'offre gratuite. L'accessibilité et l'environnement ne départagent pas les deux outils : nous manquons de preuves des deux côtés.

## 3. Ce que ce choix nous coûte

- **Accessibilité de l'éditeur** : c'est le point faible de n8n. Le modérateur n'ouvre jamais l'éditeur, il utilise seulement le formulaire, dont nous avons corrigé les contrastes. Un membre de l'équipe aveugle ne pourrait sans doute pas modifier les scénarios.
- **Mises à jour** : elles sont à notre charge.
- **Licence** : n8n n'est pas un logiciel libre au sens strict, son usage commercial est limité [6].
- **Environnement** : nos choix comptent plus que l'outil (événements plutôt qu'interrogation, filtrage en amont). Voir `docs/no-code.md`, partie 4.

**Quand choisir Make ?** Si l'API était déjà en ligne et que personne dans l'équipe ne voulait gérer de serveur.

## 4. Sources de la veille

Consultées le 30 décembre 2026. Les tarifs et les limites peuvent changer : les revérifier avant la soutenance.

1. Make, tarifs et limites des offres : https://www.make.com/en/pricing
2. Make, webhooks : https://help.make.com/webhooks
3. Make, fonction `sha256` avec clé (HMAC) : https://help.make.com/text-and-binary-functions
4. n8n, raccourcis clavier : https://docs.n8n.io/build/keyboard-shortcuts
5. Forum n8n, témoignage d'un utilisateur de lecteur d'écran (10 janvier 2026) : https://community.n8n.io/t/accessibility-compliance-issues-for-blind-people-using-screen-reader/248003
6. n8n, texte de la licence : https://github.com/n8n-io/n8n/blob/master/LICENSE.md
7. n8n, limites de l'édition Community : https://docs.n8n.io/deploy/host-n8n/community-edition-features
8. Make, zones de données : https://help.make.com/ai-providers-and-data-zones-in-make

**[essai]** : constaté en lançant nos scénarios dans n8n (`docs/no-code.md`, partie 6). Make n'a pas été essayé : ses notes viennent de sa documentation.
