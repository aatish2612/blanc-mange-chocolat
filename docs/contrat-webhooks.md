# Contrat webhooks et routes d'administration (SKO-36)

- **Statut** : proposition, à valider par Alexandre (API PHP) et Axel (n8n)
- **Date** : 21 décembre 2026
- **Implémentation** : SKO-37 (API), SKO-38 (n8n)
- **Sources** : sujet B7 (« webhooks signés (HMAC) sur au moins 3 événements » et « routes d'administration protégées par une clé dédiée à portée limitée »), CDC 5.3, `docs/openapi.yaml`, migrations `0004` et `0006`.

Ce document fixe ce que l'API envoie à n8n, ce que n8n peut demander à l'API, et comment chacun prouve qu'il est bien celui qu'il prétend être. Tant qu'il n'est pas validé par les deux, rien n'est figé.

---

## 1. Vue d'ensemble

```
            webhooks signés (WEBHOOK_SECRET)
  API PHP  ───────────────────────────────────▶  n8n (Webhook)
  (Alex)                                          (Axel)
           ◀───────────────────────────────────
            routes /api/admin/* (ADMIN_API_KEY + ADMIN_SIGNING_SECRET)
```

| Sens | Qui appelle | Pourquoi | Protection |
|---|---|---|---|
| Sortant | API → n8n | Prévenir n8n qu'un événement du jeu s'est produit | Signature HMAC + horodatage + identifiant d'événement |
| Entrant | n8n → API | Lire les signalements, masquer ou garder une carte | Clé d'administration + signature HMAC + horodatage |

n8n ne touche **jamais** la base de données (règle du sujet) : tout passe par ces deux canaux.

---

## 2. Comprendre en deux minutes (à savoir expliquer à l'oral)

### Le problème

L'URL d'un webhook n8n est une simple adresse web. N'importe qui qui la connaît peut y envoyer un faux « carte signalée 3 fois » et faire masquer une carte. Il faut que n8n puisse vérifier : 1) que le message vient bien de notre API, 2) qu'il n'a pas été modifié en route, 3) que ce n'est pas un vieux message renvoyé une seconde fois.

### HMAC : une signature avec un secret partagé

HMAC-SHA256 est une fonction qui prend **un secret** et **un message** et produit une empreinte de 64 caractères hexadécimaux.

```
signature = HMAC-SHA256(secret, message)
```

- Sans le secret, impossible de calculer la bonne empreinte.
- Si on change une seule lettre du message, l'empreinte change complètement.
- Le secret ne voyage **jamais** dans la requête : seule l'empreinte voyage.

L'API et n8n connaissent tous les deux le secret. L'API calcule l'empreinte et l'envoie dans un en-tête. n8n la **recalcule** de son côté avec sa copie du secret, puis compare. Si c'est identique, le message vient de quelqu'un qui connaît le secret et il n'a pas été modifié.

Différence avec un simple mot de passe dans un en-tête : un mot de passe intercepté une fois permet d'envoyer n'importe quel message. Une signature interceptée ne vaut que pour **ce** message précis.

### L'anti-rejeu : l'horodatage dans la signature

Il reste une attaque : copier une requête valide et la renvoyer telle quelle plus tard (la signature est toujours juste, puisque le message n'a pas changé). C'est un **rejeu**.

Parade en deux temps :
1. On met l'heure d'envoi (`X-BMC-Timestamp`) **dans le message signé**. Si l'attaquant change l'heure, la signature ne correspond plus.
2. Le destinataire refuse tout message dont l'heure est à plus de **5 minutes** de la sienne.

Un rejeu reste donc possible pendant 5 minutes au maximum. Pour les webhooks, n8n le bloque aussi en retenant les identifiants d'événements déjà traités (section 5.3). Pour les routes admin, les actions sont **idempotentes** (les rejouer ne change rien, section 6.4).

### La comparaison en temps constant

Une comparaison classique (`===`) s'arrête au premier caractère différent. Elle répond donc un tout petit peu plus vite quand le début est faux. En mesurant ces écarts sur des milliers d'essais, un attaquant pourrait deviner la signature caractère par caractère. `hash_equals()` (PHP) et `crypto.timingSafeEqual()` (Node) comparent toujours **toute** la chaîne, quel que soit le résultat.

---

## 3. Événements

Le sujet en demande au moins 3. On en retient 3, plus un événement de test.

| Type | Quand | Sert à | Démo J4 |
|---|---|---|---|
| `carte.signalee` | Un joueur signale une carte (`POST /api/cards/{cardId}/reports` renvoie 201) | Automatisation 1 : 3 signalements → masquage + alerte du modérateur | **Oui** (automatisation montrée au J4) |
| `partie.terminee` | Une room passe à `terminee` ou `abandonnee` | Automatisation 2 : récapitulatif hebdomadaire | Non (J5) |
| `joueur.inscrit` | Création d'un compte ou d'un invité | Statistiques (nouveaux joueurs de la semaine) | Non |
| `ping` | Appel de `POST /api/admin/webhooks/ping` | Vérifier la configuration (secret, URL) sans jouer une partie | Outil de mise au point |

Aucun autre événement tant qu'une automatisation n'en a pas besoin.

### 3.1 Enveloppe commune

Tous les événements ont la même enveloppe. Seul `donnees` change.

```json
{
  "id": "0f8b6c1e-3d4a-4b7e-9a51-2c6d8e9f1a23",
  "type": "carte.signalee",
  "cree_a": "2026-12-21T12:00:00Z",
  "version": 1,
  "donnees": { }
}
```

| Champ | Type | Règle |
|---|---|---|
| `id` | UUID v4 (texte) | Unique par événement. **Identique** à chaque nouvelle tentative d'envoi : c'est la clé d'anti-doublon de n8n. |
| `type` | texte | Une des valeurs du tableau ci-dessus. |
| `cree_a` | date ISO 8601 UTC | Moment où l'événement s'est produit dans le jeu (pas le moment de l'envoi). |
| `version` | entier | Version du format de `donnees`. Passe à 2 seulement si on casse la compatibilité. |
| `donnees` | objet | Contenu propre au type. |

Règles de format (côté API) : JSON en UTF-8, sans espaces superflus, encodé avec `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR`. n8n doit tolérer l'ajout de nouveaux champs (on peut ajouter, pas retirer ni renommer sans changer `version`).

### 3.2 `carte.signalee`

```json
{
  "id": "0f8b6c1e-3d4a-4b7e-9a51-2c6d8e9f1a23",
  "type": "carte.signalee",
  "cree_a": "2026-12-21T12:00:00Z",
  "version": 1,
  "donnees": {
    "signalement_id": 42,
    "carte": { "id": 318, "couleur": "blanche", "room_id": 57 },
    "motif": "haineux",
    "signalements_ouverts": 3
  }
}
```

| Champ | Règle |
|---|---|
| `motif` | `haineux`, `sexuel`, `violent`, `personne_reelle` ou `autre` (CHECK de la migration 0006, enum de l'OpenAPI). |
| `signalements_ouverts` | Nombre de signalements au statut `ouvert` pour cette carte, **celui-ci compris**, calculé dans la même transaction que l'insertion. C'est la valeur que teste la condition n8n (« ≥ 3 »). |
| `carte.couleur` | `noire` ou `blanche`. |

**Ce qui n'est pas envoyé, volontairement** :
- le **texte de la carte** : il peut être choquant et n8n n'en a pas besoin pour décider. Le modérateur le voit dans l'outil interne, via `GET /api/admin/reports` (moins d'exposition aux contenus pénibles, demandé par le CDC 5.3) ;
- l'**auteur du signalement** : inutile pour l'automatisation (minimisation RGPD).

Le **seuil de 3** est porté par n8n (c'est la « condition » de l'automatisation exigée par B7), pas par l'API. L'API se contente de donner le compte.

Seules les cartes sont concernées : la table `signalement` accepte aussi une proposition (`reponse_id`), mais aucune route ne permet encore de signaler une proposition. Si on l'ajoute, ce sera un nouvel événement `proposition.signalee`.

### 3.3 `partie.terminee`

```json
{
  "id": "6a1d2f0b-8c7e-4e3a-b5d9-1f2e3a4b5c6d",
  "type": "partie.terminee",
  "cree_a": "2026-12-21T12:24:10Z",
  "version": 1,
  "donnees": {
    "room_id": 57,
    "statut": "terminee",
    "mode": "juge",
    "contenu": "classique",
    "fin_type": "manches",
    "fin_valeur": 10,
    "debut_a": "2026-12-21T12:02:31Z",
    "duree_s": 1299,
    "manches_jouees": 10,
    "classement": [
      { "rang": 1, "joueur_id": 12, "pseudo": "Alexandre", "points": 5 },
      { "rang": 2, "joueur_id": 7, "pseudo": "Axel", "points": 3 },
      { "rang": 2, "joueur_id": 31, "pseudo": "Aatish", "points": 3 }
    ],
    "vainqueurs": [12]
  }
}
```

| Champ | Règle |
|---|---|
| `statut` | `terminee` (fin normale) ou `abandonnee` (room vidée, moins de 3 joueurs trop longtemps). Une partie abandonnée a `vainqueurs: []`. |
| `mode`, `contenu`, `fin_type`, `fin_valeur` | Valeurs des colonnes de `room` (migration 0002). |
| `debut_a` | Début de la première manche. `null` si la partie n'a jamais commencé. |
| `manches_jouees` | Manches terminées ; les manches annulées et de départage ne sont pas comptées. |
| `classement` | Trié par rang. Deux joueurs à égalité ont le même rang. |
| `vainqueurs` | Liste (et non un seul identifiant) : une victoire partagée est possible après deux départages annulés (machine à états). |

`pseudo` est un pseudonyme public, déjà affiché dans le classement du jeu : aucune donnée réelle.

### 3.4 `joueur.inscrit`

```json
{
  "id": "c3d4e5f6-a7b8-4c9d-8e1f-2a3b4c5d6e7f",
  "type": "joueur.inscrit",
  "cree_a": "2026-12-21T11:58:02Z",
  "version": 1,
  "donnees": { "joueur_id": 12, "pseudo": "Alexandre", "type_compte": "compte" }
}
```

`type_compte` : `compte` ou `invite` (colonne `joueur.type_compte`). Pas de mot de passe ni d'IP, bien sûr.

### 3.5 `ping`

```json
{
  "id": "9e8d7c6b-5a4f-4e3d-8c2b-1a0f9e8d7c6b",
  "type": "ping",
  "cree_a": "2026-12-21T12:00:00Z",
  "version": 1,
  "donnees": { "message": "Test de configuration" }
}
```

---

## 4. Webhooks sortants (API → n8n)

### 4.1 Requête

```
POST {WEBHOOK_URL}
Content-Type: application/json
User-Agent: BMC-Webhooks/1
X-BMC-Event: carte.signalee
X-BMC-Event-Id: 0f8b6c1e-3d4a-4b7e-9a51-2c6d8e9f1a23
X-BMC-Timestamp: 1797854400
X-BMC-Attempt: 1
X-BMC-Signature: v1=b410a44ed3b1c784a15ee9f7d60ed21eec1cebb18e2c105de94c32ceffc75e5f

{"id":"0f8b6c1e-...", ...}
```

- **Une seule URL** pour tous les événements. n8n aiguille avec un nœud Switch sur `type`. Une seule URL = un seul secret et une seule vérification à maintenir.
- `X-BMC-Event` et `X-BMC-Event-Id` répètent `type` et `id` pour qu'on puisse les lire sans ouvrir le corps. Ils ne sont pas signés : **seules les valeurs du corps font foi**.
- `X-BMC-Timestamp` : secondes depuis le 1er janvier 1970 (heure Unix), au moment de **cette** tentative.
- `X-BMC-Attempt` : numéro de tentative (1 à 5), utile pour déboguer.

### 4.2 Calcul de la signature

```
message   = X-BMC-Timestamp + "." + corps_brut
signature = "v1=" + hex( HMAC-SHA256(WEBHOOK_SECRET, message) )
```

- `corps_brut` = les octets exacts envoyés, pas un JSON reconstruit. Si n8n re-sérialise le JSON (ordre des clés, échappement de `/` ou des accents), l'empreinte change. D'où l'option **Raw Body** côté n8n (section 5).
- Le préfixe `v1=` permet de changer d'algorithme plus tard sans ambiguïté.

### 4.3 Réponses attendues de n8n et nouvelles tentatives

L'envoi est **« au moins une fois »** : un même événement peut arriver deux fois (réponse perdue, réessai). C'est pour cela que n8n déduplique sur `id`.

| Réponse de n8n | Ce que fait l'API |
|---|---|
| `2xx` | Livré. Fin. |
| Délai dépassé (5 s), erreur réseau, `408`, `429`, `5xx` | Nouvelle tentative selon le calendrier ci-dessous. |
| Autre `4xx` (dont `401`, `403`, `404`) | Pas de nouvelle tentative : c'est un problème de configuration (mauvais secret, mauvaise URL, workflow inactif). Événement marqué en échec et journalisé. |

Calendrier : tentative 1 immédiate, puis **+1 min, +5 min, +30 min, +2 h** (5 tentatives au total). Ensuite l'événement est marqué en échec. Chaque tentative garde le **même `id` et le même corps**, mais reçoit un **nouvel horodatage et une nouvelle signature** (sinon les tentatives après 5 minutes seraient refusées par la fenêtre anti-rejeu).

L'ordre d'arrivée n'est pas garanti : n8n doit se fier à `cree_a`, pas à l'ordre de réception.

**Règle pour SKO-37** : un webhook ne fait **jamais** échouer ni ralentir une action de jeu. Si n8n est arrêté, le signalement est quand même enregistré et le joueur reçoit son 201. Piste d'implémentation (à décider dans SKO-37) : une table « boîte d'envoi » remplie dans la même transaction que l'action, vidée par une commande CLI. Le sujet demande que ce soit le **framework PHP** qui émette les webhooks : l'émetteur (signature, envoi, réessais) va dans `frameworks/php` sans aucun mot du jeu, les types d'événements restent dans `game/api`.

### 4.4 Ce que n8n doit répondre

n8n répond `200` dès que la signature est vérifiée, **avant** de lancer les actions longues (Webhook node réglé sur « Respond: Immediately », ou nœud « Respond to Webhook » placé juste après la vérification). En cas de signature invalide : `401`, et le workflow s'arrête.

---

## 5. Côté n8n (Axel) : vérifier un webhook

### 5.1 Nœud Webhook

- Méthode : `POST`, chemin au choix (exemple : `bmc`). L'URL de **production** (pas celle de test) va dans `WEBHOOK_URL` du `.env` de l'API.
- **Options → Raw Body : activé.** n8n ajoute alors le corps exact en données binaires (propriété `data`), en plus du JSON.
- Authentification du nœud : `None` (c'est la signature qui authentifie).

### 5.2 Vérification : deux façons de faire

**Option A, recommandée : un nœud Code** (tout en un, comparaison en temps constant). Il faut que le module `crypto` soit autorisé dans le nœud Code. Sur une instance auto-hébergée, c'est la variable `NODE_FUNCTION_ALLOW_BUILTIN=crypto` (sur l'instance, ou sur les *task runners* s'il y en a). À vérifier sur votre installation : sinon, `require('crypto')` échoue avec « Cannot find module ».

```js
// Nœud Code, mode « Run Once for All Items », juste après le Webhook (Raw Body activé).
const crypto = require('crypto');
const SECRET = $env.WEBHOOK_SECRET;   // voir 5.4 pour où ranger le secret
const TOLERANCE = 300;                // secondes

const entree = $input.first();
const h = entree.json.headers;        // n8n met les noms d'en-têtes en minuscules
const horodatage = h['x-bmc-timestamp'];
const signature = h['x-bmc-signature'] ?? '';

// Le corps EXACT reçu, octet pour octet (pas entree.json.body, qui a été re-parsé).
const brut = (await this.helpers.getBinaryDataBuffer(0, 'data')).toString('utf8');

if (!/^\d+$/.test(horodatage ?? '')) throw new Error('Horodatage absent');
if (Math.abs(Date.now() / 1000 - Number(horodatage)) > TOLERANCE) throw new Error('Requête trop ancienne');

const attendue = 'v1=' + crypto.createHmac('sha256', SECRET).update(`${horodatage}.${brut}`, 'utf8').digest('hex');
const a = Buffer.from(attendue), b = Buffer.from(signature);
if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) throw new Error('Signature invalide');

return [{ json: JSON.parse(brut) }];
```

En cas d'erreur, le nœud échoue et rien d'autre ne s'exécute. Pour renvoyer proprement un `401`, régler le Webhook sur « Respond: Using 'Respond to Webhook' Node » et brancher la sortie d'erreur du nœud Code (Settings → On Error → Continue (using error output)) sur un « Respond to Webhook » code 401.

**Option B, sans `crypto` dans le Code : nœud Crypto.**
1. Nœud Code (sans `require`) qui prépare le message :
   ```js
   const brut = (await this.helpers.getBinaryDataBuffer(0, 'data')).toString('utf8');
   const h = $input.first().json.headers;
   return [{ json: { message: `${h['x-bmc-timestamp']}.${brut}`, horodatage: h['x-bmc-timestamp'], signature: h['x-bmc-signature'], brut } }];
   ```
2. Nœud **Crypto** : Action `Hmac`, Type `SHA256`, Value `{{ $json.message }}`, Secret = le secret, Encoding `hex`, Property Name `attendue`.
3. Nœud **IF** : `{{ 'v1=' + $json.attendue }}` égal à `{{ $json.signature }}` **et** `{{ Math.abs($now.toSeconds() - Number($json.horodatage)) }}` inférieur ou égal à `300`.

Limite honnête de l'option B : la comparaison du nœud IF n'est pas en temps constant. Le risque réel est faible (mesurer des microsecondes à travers Internet jusqu'à n8n est très difficile), mais il faut savoir le dire à l'oral. Préférer A si `crypto` est disponible.

### 5.3 Anti-doublon

Juste après la vérification : nœud **Remove Duplicates**, opération « Remove Items Processed in Previous Executions », Keep Items Where « Value Is New », Value to Dedupe On `{{ $json.id }}`. Un événement déjà traité (réessai, rejeu dans la fenêtre de 5 minutes) est alors ignoré. Documenté depuis n8n 1.64.

### 5.4 Où ranger les secrets dans n8n

- Jamais en clair dans un workflow **exporté et versionné** dans le dépôt : vider le champ avant l'export.
- `$env.WEBHOOK_SECRET` suppose que n8n a cette variable d'environnement et qu'il autorise sa lecture dans les nœuds (`N8N_BLOCK_ENV_ACCESS_IN_NODE`). À vérifier sur votre installation ; sinon, coller la valeur dans le nœud (option B) et ne pas exporter le secret.

---

## 6. Routes d'administration (n8n → API)

### 6.1 Routes

Les deux premières existent déjà dans `docs/openapi.yaml`. Les deux suivantes sont **proposées** par ce contrat (à ajouter à l'OpenAPI dans SKO-37 si on les valide).

| Méthode et chemin | Rôle | Statut |
|---|---|---|
| `GET /api/admin/reports?statut=ouvert` | Lister les cartes signalées, avec leur texte et le nombre de signalements | Dans l'OpenAPI |
| `PUT /api/admin/cards/{cardId}/moderation` | Décider : `masquer` (carte désactivée, signalements → `traite`) ou `rejeter` (carte gardée, signalements → `rejete`) | Dans l'OpenAPI |
| `POST /api/admin/webhooks/ping` | Faire envoyer l'événement `ping` | Proposée |
| `GET /api/admin/stats?depuis=2026-12-14T00:00:00Z&jusqua=2026-12-21T00:00:00Z` | Chiffres de la période pour le récapitulatif du lundi (parties terminées et abandonnées, joueurs inscrits, durée moyenne, cartes masquées) | Proposée, utile au J5 seulement |

Pourquoi une route de statistiques plutôt que de compter les événements `partie.terminee` dans n8n : n8n n'a pas de base de données à lui (et il n'a pas le droit de lire la nôtre), et un événement perdu fausserait le récapitulatif. L'API, elle, a les vrais chiffres.

### 6.2 En-têtes obligatoires

```
X-Admin-Key: <ADMIN_API_KEY>
X-BMC-Timestamp: 1797854400
X-BMC-Signature: v1=<hex>
Content-Type: application/json        (si corps)
```

Deux protections différentes, cumulées (le sujet demande au moins 2 mécanismes de sécurité de l'intégration) :
- **`X-Admin-Key`** : la « clé dédiée à portée limitée » du sujet. Elle n'ouvre **que** `/api/admin/*`, ne correspond à aucun joueur et ne permet pas de jouer. Inversement, un jeton de joueur (Bearer) n'ouvre pas `/api/admin/*`.
- **Signature** : empêche de modifier une requête interceptée ou de la rejouer plus tard. Secret **différent** de celui des webhooks : si l'un fuit, l'autre sens reste protégé.

### 6.3 Calcul de la signature

```
message   = X-BMC-Timestamp + "." + MÉTHODE + "." + chemin_avec_requête + "." + corps_brut
signature = "v1=" + hex( HMAC-SHA256(ADMIN_SIGNING_SECRET, message) )
```

- `MÉTHODE` en majuscules (`GET`, `PUT`, `POST`).
- `chemin_avec_requête` exactement comme envoyé, sans le domaine : `/api/admin/reports?statut=ouvert`.
- `corps_brut` vide pour un `GET` (le message se termine alors par un point).
- La méthode et le chemin sont signés pour qu'on ne puisse pas réutiliser la signature d'un `rejeter` sur la carte 318 pour un `masquer` sur une autre carte.

### 6.4 Anti-rejeu côté API

- Fenêtre de **300 secondes**, comme pour les webhooks.
- Pas de liste de requêtes déjà vues côté API : ce serait une table de plus à purger. On s'appuie sur le fait que les actions sont **idempotentes** : rejouer `masquer` sur une carte déjà masquée ne change rien, et un `GET` ne modifie rien. Si on ajoute un jour une route admin non idempotente, il faudra ajouter un en-tête `X-BMC-Request-Id` mémorisé 10 minutes.

### 6.5 Réponses et erreurs

Format d'erreur unique du framework : `{ "code", "message", "details" }`.

| Statut | `code` | Quand |
|---|---|---|
| `200` | | Succès. `PUT …/moderation` renvoie `{ "carte_id": 318, "decision": "masquer", "signalements_traites": 3 }`. |
| `202` | | `POST /api/admin/webhooks/ping` : événement mis en file d'envoi, `{ "evenement_id": "…" }`. |
| `401` | `UNAUTHENTICATED` | `X-Admin-Key` absente ou fausse. |
| `401` | `INVALID_SIGNATURE` | Signature absente, mal formée ou fausse. `details.raison` : `absente`, `format` ou `invalide`. |
| `401` | `STALE_REQUEST` | Horodatage absent ou hors de la fenêtre de 300 s. `details.heure_serveur` donne l'heure de l'API pour diagnostiquer un décalage d'horloge. |
| `404` | `NOT_FOUND` | Carte inconnue. |
| `415` | `UNSUPPORTED_MEDIA_TYPE` | Corps envoyé sans `Content-Type: application/json`. |
| `400` | `INVALID_JSON` | Corps illisible. |
| `422` | `VALIDATION_FAILED` | `decision` hors de `masquer` / `rejeter`, `statut` ou dates invalides. |
| `429` | `TOO_MANY_REQUESTS` | Débit dépassé (en-tête `Retry-After`). |
| `500` | `INTERNAL_ERROR` | Erreur de l'API. |

La clé est vérifiée **avant** la signature (le travail le moins coûteux d'abord), et les deux avec `hash_equals()`. Chaque appel admin est **journalisé** (date, route, résultat, IP anonymisée), jamais avec la clé ni la signature.

Réessais côté n8n : sur `429` ou `5xx` seulement (option « Retry On Fail » du nœud HTTP Request, 3 essais espacés de 5 s). Jamais sur `401`, `404` ou `422`, qui ne changeront pas tout seuls.

### 6.6 Côté n8n : signer un appel admin

1. Nœud **Code** qui prépare la requête :
   ```js
   const horodatage = String(Math.floor(Date.now() / 1000));
   const methode = 'PUT';
   const chemin = `/api/admin/cards/${$json.donnees.carte.id}/moderation`;
   const corps = JSON.stringify({ decision: 'masquer' });
   return [{ json: { horodatage, methode, chemin, corps, message: `${horodatage}.${methode}.${chemin}.${corps}` } }];
   ```
2. Nœud **Crypto** : `Hmac`, `SHA256`, Value `{{ $json.message }}`, Secret = `ADMIN_SIGNING_SECRET`, Encoding `hex`, Property Name `signature`. (Ou, si `crypto` est autorisé, le calcul dans le même nœud Code avec `crypto.createHmac`.)
3. Nœud **HTTP Request** :
   - Méthode `{{ $json.methode }}`, URL `{{ 'http://api:8000' + $json.chemin }}` (adresse à adapter, voir 8) ;
   - En-têtes `X-Admin-Key`, `X-BMC-Timestamp: {{ $json.horodatage }}`, `X-BMC-Signature: {{ 'v1=' + $json.signature }}` ;
   - Body : Content Type **Raw**, type `application/json`, contenu `{{ $json.corps }}`.

Le point délicat : envoyer **exactement** la chaîne `corps` qui a été signée. Avec « Body Content Type: JSON », n8n reconstruirait le JSON et la signature pourrait ne plus correspondre. D'où le mode Raw.

---

## 7. Côté PHP (Alexandre) : signer et vérifier

Code de référence, testé (PHP 8.3), à intégrer dans le framework par SKO-37 (noms à adapter, aucun mot du jeu dans `frameworks/`).

```php
<?php
declare(strict_types=1);

/** Signe un message : renvoie la valeur de l'en-tête X-BMC-Signature. */
function signer(string $secret, int $horodatage, string $message): string
{
    return 'v1=' . hash_hmac('sha256', $horodatage . '.' . $message, $secret);
}

/**
 * Vérifie une requête signée. $message = corps brut (webhook)
 * ou "MÉTHODE.chemin.corps" (route admin).
 */
function verifier(string $secret, ?string $horodatage, ?string $signature, string $message, int $tolerance = 300): bool
{
    if ($horodatage === null || $signature === null || !ctype_digit($horodatage)) {
        return false;
    }
    // 1. Anti-rejeu : on refuse une requête trop vieille (ou venant du futur).
    if (abs(time() - (int) $horodatage) > $tolerance) {
        return false;
    }
    // 2. On recalcule la signature attendue avec NOTRE copie du secret.
    $attendue = signer($secret, (int) $horodatage, $message);
    // 3. Comparaison en temps constant : jamais === sur une signature.
    return hash_equals($attendue, $signature);
}
```

Pour une route admin, le message vaut `"{$request->method}.{$cheminAvecRequete}.{$request->body}"` : `Request::$body` contient déjà le corps brut lu depuis `php://input`. Dans la vraie implémentation, distinguer les cas (absente, trop vieille, fausse) pour renvoyer les codes de la section 6.5.

---

## 8. Configuration et secrets

Variables ajoutées à `.env.example` (sans valeur réelle) :

| Variable | Rôle |
|---|---|
| `WEBHOOK_URL` | URL de production du nœud Webhook n8n. Vide = webhooks désactivés (développement sans n8n). |
| `WEBHOOK_SECRET` | Secret HMAC des webhooks sortants (existait déjà). |
| `ADMIN_API_KEY` | Clé d'administration envoyée par n8n dans `X-Admin-Key`. |
| `ADMIN_SIGNING_SECRET` | Secret HMAC des appels n8n → API. |

Générer chaque valeur avec au moins 32 octets aléatoires, une valeur différente par variable :

```bash
openssl rand -hex 32
```

Les secrets se transmettent entre Alex et Axel **hors du dépôt et hors de Linear** (message privé), et on les change si l'un d'eux a été collé par erreur dans un endroit partagé.

**Adresse réseau, à décider ensemble** : si n8n tourne dans le Docker du projet, l'API l'appelle par son nom de service et n8n appelle `http://api:8000`. Si n8n tourne dans le cloud, l'API peut l'appeler, mais n8n ne peut **pas** joindre une API qui tourne sur `localhost` : il faudrait un tunnel. Pour la démo J4, n8n en local (Docker) est le plus simple.

**Horloges** : la fenêtre de 5 minutes suppose que l'API et n8n ont la même heure. Sur la même machine, c'est automatique. Sinon, le `details.heure_serveur` de `STALE_REQUEST` aide à repérer un décalage.

---

## 9. Vecteurs de test

Pour vérifier que le calcul est identique des deux côtés. Secret de test : `secret-de-test-ne-pas-utiliser`. Horodatage : `1797854400` (21 décembre 2026, 12:00:00 UTC).

| Cas | Message signé | Signature attendue |
|---|---|---|
| Webhook | `1797854400.` + le corps compact de l'exemple 3.2 (240 octets, voir ci-dessous) | `v1=b410a44ed3b1c784a15ee9f7d60ed21eec1cebb18e2c105de94c32ceffc75e5f` |
| Admin PUT | `1797854400.PUT./api/admin/cards/318/moderation.{"decision":"masquer"}` | `v1=b09f36e5262de1706571c68f6c0b093b6e940e3c300b0df9169faded23a26302` |
| Admin GET | `1797854400.GET./api/admin/reports?statut=ouvert.` | `v1=4912b3f2f257c345bc78f3171918c222fef698c1277e81730a9baa0ed5bb1daf` |

Corps compact du cas « Webhook » (une seule ligne, sans retour à la ligne final) :

```
{"id":"0f8b6c1e-3d4a-4b7e-9a51-2c6d8e9f1a23","type":"carte.signalee","cree_a":"2026-12-21T12:00:00Z","version":1,"donnees":{"signalement_id":42,"carte":{"id":318,"couleur":"blanche","room_id":57},"motif":"haineux","signalements_ouverts":3}}
```

Ces trois valeurs ont été obtenues à l'identique avec PHP (`hash_hmac`), Node.js (`crypto.createHmac`) et `openssl dgst -sha256 -hmac`. Vérification rapide en ligne de commande :

```bash
printf '%s' '1797854400.GET./api/admin/reports?statut=ouvert.' \
  | openssl dgst -sha256 -hmac 'secret-de-test-ne-pas-utiliser'
```

---

## 10. Ce qui reste à décider

| Point | Proposition | Qui |
|---|---|---|
| Où tourne n8n (Docker local ou cloud) | Docker local pour le J4 | Axel |
| Routes `ping` et `stats` | Les ajouter (SKO-37), `stats` peut attendre le J5 | Alex et Axel |
| Option A (Code + `crypto`) ou B (nœud Crypto) | A si `crypto` est autorisé | Axel |
| Canal d'alerte du modérateur | Au choix d'Axel (e-mail, Discord…), hors de ce contrat | Axel |

## 11. Validation

| Personne | Rôle | Date | Avis |
|---|---|---|---|
| Alexandre | API PHP | | |
| Axel | n8n | | |
