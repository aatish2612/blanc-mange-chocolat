/** En-tête des pages connectées : logo, navigation, joueurs en ligne, joueur, déconnexion. */
import { Component, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, enLigne, session } from '../services.js';
import { avatar, bouton, icone } from './elements.js';

export class EnTete extends Component {
  static props = { chemin: 'string' };

  onMount() {
    this.subscribe(enLigne);
  }

  deconnecter = async () => {
    // Quitter d'abord la salle : sinon le joueur y resterait affiché « pas prêt », et les
    // autres ne pourraient plus lancer. Puis le serveur supprime le jeton.
    // S'il ne répond pas, on déconnecte quand même ce navigateur (le jeton expirera seul).
    try {
      if (session.salleId !== null) await api.quitter(session.salleId);
    } catch { /* salle déjà quittée ou serveur injoignable */ }
    api.deconnecter().catch(() => {});
    session.fermer();
    aller('/connexion', { remplacer: true }); // sans ?suite= : départ volontaire
  };

  /** Page où revenir après le choix de l'avatar. */
  retour() {
    if (session.salleId !== null) return `/salle/${session.salleId}`;
    return this.props.chemin && this.props.chemin !== '/avatar' ? this.props.chemin : '/salon';
  }

  render() {
    const { total } = enLigne.getState();
    const { joueur } = session;
    // data-theme="dark" : cet en-tête prend les couleurs sombres de la charte.
    return h('header', { className: 'j-entete', 'data-theme': 'dark' },
      h('a', { href: '/salon', 'data-link': true, className: 'j-entete__logo' },
        h('img', { src: '/assets/images/logo-petit.webp', alt: 'Blanc Mangé Chocolat, retour au salon', width: 118 })),
      h('nav', { 'aria-label': 'Navigation principale', className: 'j-entete__nav' },
        h('a', {
          href: '/salon',
          'data-link': true,
          className: 'j-entete__lien',
          'aria-current': this.props.chemin === '/salon' ? 'page' : null,
        }, icone('accueil'), 'Salon')),
      h('div', { className: 'j-entete__compte' },
        total !== null && h('span', { className: 'c-badge' }, icone('joueurs'),
          String(total), h('span', { className: 'j-entete__detail' }, `${total > 1 ? 'joueurs' : 'joueur'} en ligne`))),
      h('div', { className: 'j-entete__joueur' },
        // Clic sur son avatar : on peut le changer, puis on revient là où on était
        // (sa salle s'il en a une, sinon la page actuelle). suiteSure() filtre l'adresse.
        joueur && h('a', { href: `/avatar?suite=${encodeURIComponent(this.retour())}`, 'data-link': true, className: 'j-entete__profil', 'aria-label': `Changer d'avatar (${joueur.pseudo})` },
          avatar(joueur), h('strong', null, joueur.pseudo))),
      bouton({ texte: 'Se déconnecter', icone: 'sortie', variante: 'c-button--ghost j-entete__sortie', onClick: this.deconnecter }),
    );
  }
}
