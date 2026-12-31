/**
 * Choix de l'avatar (SKO-41), juste après la connexion et avant d'entrer dans une salle.
 *
 * Accessibilité : de vrais boutons radio dans un <fieldset>. Le clavier marche sans code en
 * plus (Tab pour entrer dans le groupe, flèches pour changer), et le lecteur d'écran annonce
 * « Avatar 3, bouton radio, 3 sur 6 ». L'image est décorative (alt vide) : le texte suffit.
 */
import { announce, Component, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, notifier, session } from '../services.js';
import { suiteSure } from '../session.js';
import { messageErreur } from '../textes.js';
import { bouton, NB_AVATARS, numeroAvatar } from '../composants/elements.js';

export class PageAvatar extends Component {
  constructor(props) {
    super(props);
    this.state = { choix: session.joueur ? numeroAvatar(session.joueur) : 0, envoi: false };
  }

  /** Où aller après « Continuer » : la suite demandée, sinon la salle du joueur, sinon le salon. */
  suite() {
    const demandee = this.props.query?.suite;
    if (demandee) return suiteSure(demandee);
    return session.salleId !== null ? `/salle/${session.salleId}` : '/salon';
  }

  valider = async (event) => {
    event.preventDefault();
    if (this.state.envoi) return;
    const { choix } = this.state;
    // Rien n'a changé : pas besoin d'appeler le serveur.
    if (session.joueur?.avatar === choix) {
      aller(this.suite(), { remplacer: true });
      return;
    }
    this.setState({ envoi: true });
    try {
      const profil = await api.modifierProfil({ avatar: choix });
      session.majJoueur(profil);
      announce('Avatar enregistré');
      aller(this.suite(), { remplacer: true });
    } catch (erreur) {
      this.setState({ envoi: false });
      notifier(messageErreur(erreur), 'danger');
    }
  };

  render() {
    const { choix, envoi } = this.state;
    const numeros = Array.from({ length: NB_AVATARS }, (_, i) => i);
    const enPartie = session.salleId !== null;

    return h('section', { className: 'c-panel j-page--etroite', 'aria-labelledby': 'titre-avatar' },
      h('form', { className: 'c-panel__body l-stack l-stack--5', onSubmit: this.valider, noValidate: true },
        h('div', { className: 'l-stack l-stack--2' },
          h('h1', { id: 'titre-avatar' }, 'Choisis ton avatar'),
          h('p', null, `C’est le visage que verront les autres joueurs, ${session.joueur?.pseudo ?? ''}.`)),
        enPartie && h('p', { className: 'j-info', role: 'status' },
          'Tu es dans une salle : les autres verront ton nouvel avatar à leur prochain rafraîchissement.'),
        h('fieldset', { className: 'j-avatars' },
          h('legend', { className: 'u-visually-hidden' }, 'Avatars proposés'),
          numeros.map((n) => h('label', { className: `j-avatars__choix${n === choix ? ' j-avatars__choix--actif' : ''}` },
            h('input', {
              type: 'radio',
              name: 'avatar',
              value: String(n),
              className: 'u-visually-hidden',
              checked: n === choix,
              onChange: () => this.setState({ choix: n }),
            }),
            h('img', { src: `/assets/avatars/${n}.webp`, alt: '', width: 112, height: 112, className: 'j-avatars__image' }),
            h('span', { className: 'j-avatars__nom' }, `Avatar ${n + 1}`)))),
        bouton({ texte: 'Continuer', type: 'submit', variante: 'c-button--lg c-button--block', occupe: envoi, inactif: envoi })));
  }
}
