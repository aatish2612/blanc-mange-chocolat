# Registre des données personnelles et conformité RGPD

- Ticket : SKO-23 (jalon J2, partie A3 du sujet ; conformité B8)
- Date : 21 décembre 2026
- Responsable du traitement (fictif) : le studio *Blanc Mangé Chocolat*, équipe Alex, Axel, Aatish
- Schéma décrit : migrations `0001` à `0008` de `game/api/database/migrations/` (dont `0006` : plus d'e-mail,
  `0007` : `participation.vu_a`, `0008` : `room.sous_effectif_depuis`)

## 1. En bref

Le RGPD demande de savoir, pour chaque donnée personnelle : **pourquoi** on la garde (finalité), **sur quelle base
légale**, **combien de temps**, **qui y a accès**, et **comment** on la protège. C'est l'objet de ce registre
(article 30 du RGPD).

Le jeu est conçu pour en collecter **le moins possible** (principe de minimisation) :

- **pas d'e-mail, pas de nom, pas de date de naissance** (l'e-mail a été retiré par la migration 0006) ;
- un **pseudonyme** choisi librement (3 à 20 caractères, lettres, chiffres, `_` et `-`) ;
- un **mot de passe** stocké seulement sous forme d'empreinte (et aucun pour un invité) ;
- l'**adresse IP n'est jamais stockée en entier**.

Rappel du sujet : aucune donnée personnelle réelle dans le projet. Les comptes de démonstration et le seed
(60 joueurs, 1 000 parties) sont générés.

## 2. Le registre

Base légale : **exécution du contrat** = les conditions d'utilisation du jeu acceptées à l'inscription (on ne peut pas
jouer sans pseudo ni session) ; **intérêt légitime** = sécurité du service (journal des actions refusées, limitation du
débit, signalements).

| Donnée | Table, colonne | Finalité | Base légale | Durée de conservation | Qui y accède | Mesures |
|---|---|---|---|---|---|---|
| Pseudonyme | `joueur.pseudo` | Identifier le joueur dans le jeu, le classement, le salon | Contrat | Jusqu'à la suppression du compte ; **12 mois d'inactivité** (règle du CDC) | Tous les joueurs (public dans les rooms et le classement) ; API | Format contrôlé (CHECK + validateur) ; unicité sans la casse |
| Avatar | `joueur.avatar` (numéro d'une image dessinée, jamais une photo) | Reconnaître le joueur dans la partie | Contrat | Comme le pseudo ; choix effacé à la suppression du compte | Membres de la room ; API | Numéro contrôlé (CPT-25), aucun envoi d'image |
| Type de compte | `joueur.type_compte` | Distinguer invité et compte | Contrat | Comme le pseudo | API | — |
| Empreinte du mot de passe | `joueur.mot_de_passe_hash` | Authentifier le joueur | Contrat | Comme le pseudo | API uniquement, **jamais renvoyée** | `password_hash()` PHP = **bcrypt** (sel aléatoire, lent par conception) ; test CPT-02 ; jamais dans une réponse (CPT-01) |
| Date d'inscription | `joueur.cree_a` | Statistiques, support | Contrat | Comme le pseudo | API | — |
| Session (jeton) | `session.jeton_hash`, `expire_a`, `cree_a` | Garder le joueur connecté | Contrat | **8 heures**, puis jeton refusé | API | Jeton aléatoire de 32 octets ; en base seulement son **SHA-256** (une fuite de la base ne donne aucun jeton utilisable) ; supprimée à la déconnexion et avec le compte |
| Participation | `participation.*` (rooms rejointes, hôte, prêt, dates, `vu_a`) | Faire fonctionner la partie, détecter les déconnexions | Contrat | Comme le compte (voir écart E2) | Membres de la room (pseudo, prêt, connecté, score) ; API | `vu_a` ne sert qu'à « connecté / déconnecté » (60 s) |
| Coups joués | `reponse`, `reponse_carte`, `vote`, `main_carte` | Déroulé et arbitrage de la partie | Contrat | Comme le compte (voir écart E2) | Membres de la room ; l'**auteur** d'une proposition n'est révélé qu'après l'attribution des points | Cartes des autres jamais envoyées avant la révélation |
| Points | `score` | Classement, statistiques du profil | Contrat | Comme le compte | Tous (classement) | Totaux calculés (vue `classement`), jamais stockés |
| Signalement | `signalement.auteur_id`, motif, statut | Modération des cartes et propositions | Intérêt légitime (sécurité, contenu illicite) | Tant que le compte existe (voir écart E5) | Modérateurs (routes admin), outil no code via l'API | Routes pas encore codées (SKO-37) : ne jamais montrer l'auteur du signalement à la personne signalée |
| Journal des actions refusées | `journal_action.joueur_id`, `room_id`, `action`, `motif`, `ip_anonymisee`, `cree_a` | Détecter la triche et les abus | Intérêt légitime (sécurité) | **6 mois** (règle du CDC, voir écart E1) | Équipe technique / admin | **IP tronquée** avant écriture (IPv4 /24 : `203.0.113.57` → `203.0.113.0` ; IPv6 /48), vérifiée par un CHECK en base ; `joueur_id` mis à NULL si le compte est supprimé (`ON DELETE SET NULL`) |
| Compteurs de débit | Fichiers dans le dossier temporaire du serveur | Limiter le débit (429) | Intérêt légitime (sécurité) | La durée de la fenêtre (1 min ou 1 h), voir écart E6 | Serveur seulement | Nom de fichier = SHA-256 de la clé, l'IP n'apparaît pas en clair sur le disque |
| Consentement contenu « hard » | Champ `avertissementHardAccepte` de `POST /api/rooms` | Avertissement 18+ avant une room au contenu adulte | Contrat | **Non stocké** (vérifié puis jeté) | — | Room hard refusée (422) sans la case cochée (LOB-02) |

Chat de partie (migration 0012, SKO-42) : table `message` (auteur, room, texte libre, date). Finalité : discuter pendant la partie. Base légale : contrat. Conservation : **30 jours** (règle du CDC) ; un message plus vieux n'est plus lisible, puis il est effacé à l'envoi suivant. Accès : membres de la room seulement. Effacé avec le compte (CHAT-10). Un message refusé est journalisé sans son texte.

Données **non personnelles** : cartes (`carte`, `carte_secours`), réglages des rooms, manches. Le nom d'une room est
libre : un joueur pourrait y écrire une information personnelle (risque faible, couvert par le signalement).

## 3. Destinataires et services tiers

| Destinataire | Ce qu'il reçoit | Ce qu'il ne reçoit jamais | État |
|---|---|---|---|
| Les autres joueurs | Pseudo, statut prêt/connecté, score, propositions après révélation | Mot de passe, jeton, IP, code d'une room privée (sauf l'hôte) | Codé |
| Service d'IA (génération et modération des cartes, SKO-34) | Le **texte** des cartes et des réglages (contenu classique ou hard) | Aucun pseudo, aucun identifiant de joueur, aucune IP ; la **clé d'API reste côté serveur** | Pas encore codé : règle à respecter |
| Plateforme no code n8n (webhooks et routes admin, SKO-36 à 38) | Identifiants techniques et pseudos nécessaires à l'automatisation (ex. carte signalée, partie terminée) | Pas d'e-mail (il n'y en a pas), pas d'IP, pas de mot de passe ni de jeton ; **aucun accès direct à la base** (règle du sujet) | Contrat webhooks en cours (SKO-36) : y reporter cette liste |
| Hébergement | Toute la base | — | Local (Docker) pour le projet : aucun hébergeur tiers |

Règle à suivre pour les tiers : **envoyer le minimum**. Si un webhook a besoin de désigner un joueur, envoyer son
identifiant ou son pseudo, jamais plus.

## 4. Mesures de sécurité (résumé)

- Mots de passe : bcrypt via `password_hash()` (`PASSWORD_DEFAULT`), 8 caractères minimum ; même message d'erreur pour
  « pseudo inconnu » et « mauvais mot de passe » (CPT-08), pour ne pas révéler quels pseudos existent.
- Jetons : opaques, aléatoires (`random_bytes`), durée 8 h, stockés en SHA-256 (ADR-0004). Pas de cookie, donc pas de
  CSRF possible sur l'API.
- Requêtes préparées partout (pas d'injection SQL) ; réponses exclusivement JSON ; secrets dans `.env` (non versionné).
- Base exposée seulement sur `127.0.0.1` dans Docker.
- Limitation du débit sur la connexion, l'inscription et le code d'invitation (voir `docs/concurrence.md`, section 6).
- IP anonymisée dans `journal_action`.

## 5. Droits des joueurs

| Droit | Comment | État |
|---|---|---|
| Accès et portabilité (articles 15 et 20) | `GET /api/me` (profil et statistiques) ; `GET /api/me/export` : toutes ses données en JSON | `/me` codé ; **`/me/export` prévu dans l'OpenAPI mais pas codé** (écart E3) |
| Rectification (article 16) | `PATCH /api/me` : changer de pseudo ou d'avatar | Codé (CPT-17, CPT-24) |
| Effacement (article 17) | `DELETE /api/me` : supprime le compte et ses sessions (le jeton devient invalide) ; refusé avec `409 IN_GAME` pendant une partie, pour ne pas casser celle des autres | Codé (CPT-18, CPT-19, LOB-18), mais **échoue pour un joueur qui a déjà été juge** (écart E2) |
| Information (articles 12 à 14) | Page de confidentialité claire, avertissement d'âge | **Pas encore écrite** (écart E4) |

## 6. Écarts à corriger

Ces écarts sont signalés volontairement : un registre qui décrit ce qui n'est pas fait serait faux.

| # | Écart | Pourquoi c'est un problème | Correction proposée | Ticket |
|---|---|---|---|---|
| E1 | **Aucune purge automatique** : sessions expirées, comptes inactifs 12 mois, journal de plus de 6 mois, invités | Les durées de conservation du CDC ne sont pas appliquées (le sujet exige une « durée de conservation appliquée ») | Commande CLI `purge` (le framework doit avoir une CLI) lancée chaque jour : `DELETE FROM session WHERE expire_a < now()`, journal > 6 mois, invités sans session, comptes inactifs | À créer (lié à SKO-27, CLI) |
| E2 | **La suppression du compte ne marche pas correctement.** Cas 1 : si le joueur a déjà été **juge** d'une manche, la base **refuse** la suppression (clé étrangère `manche_juge_meme_room` sans `ON DELETE`), donc `DELETE /api/me` échoue (vérifié en SQL le 22 déc.). Cas 2 : sinon, `ON DELETE CASCADE` sur `participation.joueur_id` efface aussi l'historique des parties | Cas 1 : le droit à l'effacement n'est pas respecté pour presque tous les joueurs qui ont fini une partie. Cas 2 : les parties passées des autres perdent une ligne, un classement terminé change après coup ; le CDC demande que « les parties passées soient anonymisées » | **Anonymiser au lieu de supprimer** (règle les deux cas) : garder la ligne `joueur` en remplaçant le pseudo par `supprime-<id>`, effacer le mot de passe et les sessions, marquer le compte supprimé. Nouvelle migration (ne pas modifier 0001). Ajouter un test « suppression d'un ancien juge » | À créer, **prioritaire** |
| E3 | **`GET /api/me/export` pas codé** | Droit d'accès et de portabilité exigé par le sujet (B8) | Route qui renvoie profil, historique, propositions, votes et signalements du joueur en JSON | À créer (avec SKO-29) |
| E4 | **Pas de page de confidentialité** ni d'avertissement d'âge à l'inscription | Information des joueurs exigée par le sujet et le CDC | Page front reprenant ce registre en langage simple ; lien depuis l'inscription | Front (SKO-32) |
| E5 | **Les signalements disparaissent avec leur auteur** (`ON DELETE CASCADE` sur `signalement.auteur_id`) | Un joueur peut effacer la trace de ses signalements, et la modération perd l'historique | Passer à `ON DELETE SET NULL` dans une migration, comme `journal_action` | À discuter |
| E6 | **Fichiers de compteurs de débit jamais supprimés** ; le SHA-256 d'une IPv4 se retrouve facilement par essai des 4 milliards d'adresses | L'IP n'est pas vraiment anonyme sur le disque, et sans durée de vie réelle | Supprimer les fichiers expirés (dans la purge E1) ou tronquer l'IP avant de calculer l'empreinte | Framework PHP |
| E7 | **Pas de colonne « dernière activité » sur `joueur`** | Impossible de savoir qui est inactif depuis 12 mois (E1) sans elle ; `session` est purgée | Ajouter `joueur.vu_a`, mis à jour à la connexion | Avec E1 |
| E8 | Commentaire faux dans la migration 0001 : « Argon2id » | Le code utilise `PASSWORD_DEFAULT` = **bcrypt** (test CPT-02) | Corriger le commentaire dans une prochaine migration ou dans `docs/modele-donnees.md` | Mineur |
| E9 | Le pseudo d'un invité reste pris après l'expiration de sa session | Donnée gardée sans finalité | Couvert par la purge des invités (E1) | Avec E1 |

## 7. Ce que je dois savoir expliquer à l'oral

1. Ce qu'est la minimisation et comment on l'applique (pas d'e-mail depuis 0006, pseudonyme, IP tronquée).
2. La différence entre **chiffrer** (réversible avec une clé) et **hacher** (irréversible) : on hache le mot de passe
   (bcrypt, lent exprès contre la force brute) et le jeton (SHA-256, rapide, suffisant car le jeton est déjà long et aléatoire).
3. Pourquoi une IP tronquée à /24 n'identifie plus une machine, mais un réseau de 256 adresses.
4. Les durées de conservation du CDC (12 mois, 30 jours pour le chat, 6 mois pour le journal) et le fait qu'elles ne
   sont **pas encore appliquées** (E1) : le dire plutôt que de le cacher.
5. Pourquoi supprimer ≠ anonymiser : aujourd'hui la suppression échoue pour un ancien juge et efface l'historique des autres ; l'anonymisation règle les deux (E2).
6. Ce que reçoivent l'IA et n8n, et ce qu'ils ne reçoivent jamais.
