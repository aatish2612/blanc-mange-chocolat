/**
 * Objets partagés par toute l'application : session, client de l'API, notification.
 * Créés une seule fois ici, importés par les pages.
 */
import { announce, createHttpClient, createStore } from './framework.js';
import { API_URL } from './config.js';
import { creerSession } from './session.js';

export const session = creerSession(window.sessionStorage);

/** Message temporaire en bas de l'écran (null = rien). Affiché par composants/Notification.js. */
export const notification = createStore({ message: null });

export function notifier(texte, type = 'info') {
  // Nouvel objet à chaque fois : deux messages identiques d'affilée sont bien deux messages.
  notification.setState({ message: { texte, type } });
  announce(texte); // lu par les lecteurs d'écran, sans déplacer le focus
}

/** Nombre de joueurs en ligne, reçu avec la liste du salon et affiché dans l'en-tête. */
export const enLigne = createStore({ total: null });

const http = createHttpClient({
  baseUrl: API_URL,
  // Une fonction, et pas un objet : elle est relue à chaque requête, donc le jeton est toujours le bon.
  headers: () => (session.token ? { Authorization: `Bearer ${session.token}` } : {}),
});

/**
 * Toutes les requêtes passent ici, pour traiter à un seul endroit la session expirée :
 * main.js voit la session se fermer et renvoie vers la connexion.
 * Un mauvais mot de passe est aussi une 401, mais avec un autre code : on ne le confond pas.
 */
async function appeler(methode, chemin, options) {
  const jetonEnvoye = session.token;
  try {
    return await http.request(methode, chemin, options);
  } catch (erreur) {
    // La comparaison évite qu'une vieille réponse ferme une session ouverte entre-temps.
    if (erreur.status === 401 && erreur.code !== 'INVALID_CREDENTIALS' && jetonEnvoye && jetonEnvoye === session.token) {
      session.fermer();
      notifier('Ta session a expiré, reconnecte-toi.', 'warning');
    }
    throw erreur;
  }
}

// Les routes de docs/openapi.yaml utilisées par le front, une fonction par route.
export const api = {
  inscrire: (pseudo, password) => appeler('POST', '/auth/register', { body: { pseudo, password } }),
  connecter: (pseudo, password) => appeler('POST', '/auth/login', { body: { pseudo, password } }),
  inviter: (pseudo) => appeler('POST', '/auth/guest', { body: { pseudo } }),
  deconnecter: () => appeler('POST', '/auth/logout'),

  // retries: 0 → le poller du framework a déjà ses propres nouvelles tentatives (1/2/4/8 s).
  listerRooms: (filtres) => appeler('GET', '/rooms', { query: filtres, retries: 0 }),
  etatRoom: (id, version) => appeler('GET', `/rooms/${encodeURIComponent(id)}/state`, { query: { since: version }, retries: 0 }),

  creerRoom: (reglages) => appeler('POST', '/rooms', { body: reglages }),
  rejoindreRoom: (id) => appeler('POST', `/rooms/${id}/join`),
  rejoindreParCode: (code) => appeler('POST', '/rooms/join', { body: { code } }),
  changerPret: (id, pret) => appeler('PUT', `/rooms/${id}/ready`, { body: { pret } }),
  lancer: (id) => appeler('POST', `/rooms/${id}/start`),
  quitter: (id) => appeler('POST', `/rooms/${id}/leave`),

  // Profil (SKO-41) : { avatar: 0..5 } et/ou { pseudo }
  modifierProfil: (champs) => appeler('PATCH', '/me', { body: champs }),

  // Partie (SKO-33)
  main: (id) => appeler('GET', `/rooms/${id}/hand`),
  poser: (id, mancheId, cartes) => appeler('POST', `/rooms/${id}/rounds/${mancheId}/answers`, { body: { cartes } }),
  voter: (id, mancheId, propositionId) => appeler('POST', `/rooms/${id}/rounds/${mancheId}/votes`, { body: { propositionId } }),
};
