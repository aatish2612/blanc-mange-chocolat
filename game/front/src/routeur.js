/**
 * Table des pages. meta.titre = titre de l'onglet ; meta.entete = afficher l'en-tête.
 *
 * Les gardes évitent d'afficher une page inutile, mais ne protègent RIEN : un tricheur peut
 * modifier ce fichier dans son navigateur. La vraie protection est la 401 de l'API.
 */
import { createRouter } from './framework.js';
import { session } from './services.js';
import { suiteSure } from './session.js';
import { PageAvatar } from './pages/PageAvatar.js';
import { PageConnexion } from './pages/PageConnexion.js';
import { PageCreer } from './pages/PageCreer.js';
import { PageIntrouvable } from './pages/PageIntrouvable.js';
import { PageRejoindre } from './pages/PageRejoindre.js';
import { PageSalle } from './pages/PageSalle.js';
import { PageSalon } from './pages/PageSalon.js';

// Pas connecté → page de connexion, en retenant où le joueur voulait aller (lien d'invitation).
const connecte = ({ path }) => session.estConnecte || `/connexion?suite=${encodeURIComponent(path)}`;

export const routeur = createRouter({
  routes: [
    { path: '/', guard: () => '/salon' },
    {
      path: '/connexion',
      component: PageConnexion,
      guard: ({ query }) => !session.estConnecte || suiteSure(query.suite),
      meta: { titre: 'Connexion' },
    },
    { path: '/avatar', component: PageAvatar, guard: connecte, meta: { titre: 'Choisis ton avatar', entete: true } },
    { path: '/salon', component: PageSalon, guard: connecte, meta: { titre: 'Salon', entete: true } },
    { path: '/creer', component: PageCreer, guard: connecte, meta: { titre: 'Créer une partie', entete: true } },
    { path: '/rejoindre/:code', component: PageRejoindre, guard: connecte, meta: { titre: 'Rejoindre', entete: true } },
    { path: '/salle/:id', component: PageSalle, guard: connecte, meta: { titre: 'Salle d’attente', entete: true } },
  ],
  notFound: PageIntrouvable,
});
