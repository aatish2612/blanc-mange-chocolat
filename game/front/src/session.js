/**
 * Session du joueur : son jeton, son identité et la salle où il se trouve.
 *
 * Où garder le jeton ? Choix : sessionStorage.
 *   - en mémoire seulement : le plus sûr, mais recharger la page déconnecte. Un INVITÉ n'a
 *     pas de mot de passe : il perdrait son compte et sa place dans la partie pour un F5 ;
 *   - localStorage : le jeton resterait sur l'ordinateur après la fermeture du navigateur
 *     (gênant sur un poste partagé) ;
 *   - sessionStorage : survit au rechargement, effacé à la fermeture de l'onglet.
 *
 * Compromis assumé : un script malveillant exécuté DANS notre page (faille XSS) pourrait le
 * lire. Trois protections : le framework n'utilise jamais innerHTML, la règle CSP
 * d'index.html refuse les scripts extérieurs, et le jeton expire au bout de 8 h.
 *
 * Effet utile : chaque onglet a sa propre session, donc trois onglets = trois joueurs.
 */
import { createStore } from './framework.js';

const CLE = 'bmc.session';
const VIDE = { token: null, joueur: null, salleId: null };

/** Lit la session enregistrée. Un contenu illisible ou incomplet compte comme « pas connecté ». */
function lire(stockage) {
  try {
    const { token, joueur, salleId } = JSON.parse(stockage.getItem(CLE)) ?? {};
    if (typeof token !== 'string' || typeof joueur?.pseudo !== 'string') return VIDE;
    return { token, joueur, salleId: salleId ?? null };
  } catch {
    return VIDE;
  }
}

/** @param {Storage} stockage  passé en paramètre pour pouvoir le remplacer dans les tests */
export function creerSession(stockage) {
  const store = createStore(lire(stockage), {
    ouvrir: (_, { token, joueur }) => ({ token, joueur, salleId: null }),
    fermer: () => VIDE,
    // Sert à proposer « Retourner dans ma salle » quand le joueur revient au salon.
    entrerDansSalle: (_, salleId) => ({ salleId }),
    sortirDeSalle: () => ({ salleId: null }),
    // Après PATCH /api/me : sans ça, l'en-tête garderait l'ancien pseudo ou l'ancien avatar.
    majJoueur: ({ joueur }, profil) => ({
      joueur: { ...joueur, id: profil.id ?? joueur.id, pseudo: profil.pseudo ?? joueur.pseudo, avatar: profil.avatar ?? joueur.avatar },
    }),
  });

  // Un seul endroit écrit dans le stockage : il ne peut pas être en retard sur le store.
  store.subscribe((etat) => {
    try {
      if (etat.token) stockage.setItem(CLE, JSON.stringify(etat));
      else stockage.removeItem(CLE);
    } catch {
      // Stockage bloqué par le navigateur : la session vit en mémoire jusqu'au rechargement.
    }
  });

  return {
    ...store.actions,
    subscribe: store.subscribe,
    select: store.select,
    get token() { return store.getState().token; },
    get joueur() { return store.getState().joueur; },
    get salleId() { return store.getState().salleId; },
    get estConnecte() { return store.getState().token !== null; },
  };
}

/**
 * Page où aller après la connexion (paramètre ?suite=…).
 * N'importe qui peut fabriquer un lien : on n'accepte que NOS adresses internes. Sans ce
 * contrôle, « //site-pirate.fr » enverrait le joueur ailleurs juste après sa connexion.
 */
export function suiteSure(suite) {
  return typeof suite === 'string' && /^\/(salon|creer|avatar|salle\/\d+|rejoindre\/[A-Za-z0-9]{6})$/.test(suite)
    ? suite
    : '/salon';
}
