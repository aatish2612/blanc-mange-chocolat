/** Connexion, inscription et accès invité. */
import { announce, Component, focusElement, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, notifier, session } from '../services.js';
import { suiteSure } from '../session.js';
import { erreursParChamp, messageErreur } from '../textes.js';
import { bouton, champ } from '../composants/elements.js';

const ONGLETS = [['connexion', 'Connexion'], ['inscription', 'Inscription']];

export class PageConnexion extends Component {
  constructor(props) {
    super(props);
    // envoi : null, 'compte' (bouton orange) ou 'invite' → un seul envoi à la fois.
    this.state = { onglet: 'connexion', pseudo: '', motDePasse: '', erreurs: {}, envoi: null };
  }

  async envoyer(envoi, requete) {
    if (this.state.envoi) return;
    this.setState({ envoi, erreurs: {} });
    try {
      session.ouvrir(await requete());
      // Choix de l'avatar avant d'entrer dans une salle (sinon les autres verraient l'ancien).
      const suite = suiteSure(this.props.query.suite);
      aller(`/avatar?suite=${encodeURIComponent(suite)}`, { remplacer: true });
    } catch (erreur) {
      this.setState({ envoi: null, erreurs: this.trierErreur(erreur) });
    }
  }

  /** Place chaque erreur sous le champ concerné ; sinon, message général. */
  trierErreur(erreur) {
    if (erreur.code === 'INVALID_CREDENTIALS') return { password: messageErreur(erreur) };
    if (erreur.code === 'IDENTIFIER_TAKEN') return { pseudo: messageErreur(erreur) };
    const erreurs = erreursParChamp(erreur);
    if (Object.keys(erreurs).length === 0) notifier(messageErreur(erreur), 'danger');
    return erreurs;
  }

  onUpdate(_, avant) {
    const { erreurs } = this.state;
    if (erreurs === avant.erreurs) return;
    const premier = erreurs.pseudo ? this.champPseudo : erreurs.password ? this.champMotDePasse : null;
    if (premier) {
      focusElement(premier);
      announce(erreurs.pseudo ?? erreurs.password);
    }
  }

  valider = (event) => {
    event.preventDefault(); // sinon le navigateur recharge la page
    const { onglet, pseudo, motDePasse } = this.state;
    const action = onglet === 'inscription' ? api.inscrire : api.connecter;
    this.envoyer('compte', () => action(pseudo.trim(), motDePasse));
  };

  jouerEnInvite = () => {
    // L'invité n'a besoin que du pseudo : on ne vérifie que ce champ, pas tout le formulaire.
    if (!this.champPseudo.reportValidity()) return;
    this.envoyer('invite', () => api.inviter(this.state.pseudo.trim()));
  };

  changerOnglet(onglet) {
    this.setState({ onglet, erreurs: {} });
  }

  /** Onglets au clavier : les flèches passent de l'un à l'autre (motif ARIA « tabs »). */
  clavierOnglets = (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    const suivant = this.state.onglet === 'connexion' ? 'inscription' : 'connexion';
    this.changerOnglet(suivant);
    document.getElementById(`onglet-${suivant}`).focus();
  };

  render() {
    const { onglet, pseudo, motDePasse, erreurs, envoi } = this.state;
    const inscription = onglet === 'inscription';

    return h('div', { className: 'j-connexion' },
      h('div', { className: 'j-connexion__accueil' },
        h('img', { src: '/assets/images/logo.webp', alt: 'Blanc Mangé Chocolat', className: 'j-connexion__logo' }),
        h('h1', null, 'Riez, répondez, désignez !')),
      h('section', { className: 'c-panel j-connexion__panneau', 'aria-label': 'Accès au jeu' },
        h('div', { className: 'c-panel__body l-stack' },
          h('div', { className: 'c-tabs__list', role: 'tablist', 'aria-label': 'Accès', onKeydown: this.clavierOnglets },
            ONGLETS.map(([id, texte]) => h('button', {
              type: 'button',
              id: `onglet-${id}`,
              className: 'c-tabs__tab',
              role: 'tab',
              'aria-selected': String(onglet === id),
              'aria-controls': 'panneau-compte',
              tabindex: onglet === id ? '0' : '-1',
              onClick: () => this.changerOnglet(id),
            }, texte))),
          h('form', {
            id: 'panneau-compte',
            className: 'l-stack',
            role: 'tabpanel',
            'aria-labelledby': `onglet-${onglet}`,
            onSubmit: this.valider,
          },
            champ({
              id: 'pseudo',
              label: 'Pseudo',
              aide: '3 à 20 caractères : lettres sans accent, chiffres, _ et\u00A0-',
              erreur: erreurs.pseudo,
              value: pseudo,
              onInput: (e) => this.setState({ pseudo: e.target.value }),
              ref: (element) => { this.champPseudo = element; },
              // Contrôles du navigateur : réponse immédiate. Le serveur revérifie tout.
              required: true,
              minlength: 3,
              maxlength: 20,
              pattern: '[A-Za-z0-9_\\-]+',
              title: 'Lettres sans accent, chiffres, _ et -',
              autocomplete: 'username',
              autocapitalize: 'none',
              spellcheck: 'false',
            }),
            champ({
              id: 'mot-de-passe',
              label: 'Mot de passe',
              aide: inscription ? '8 caractères au moins' : null,
              erreur: erreurs.password,
              type: 'password',
              value: motDePasse,
              onInput: (e) => this.setState({ motDePasse: e.target.value }),
              ref: (element) => { this.champMotDePasse = element; },
              required: true,
              minlength: inscription ? 8 : null,
              // Dit au gestionnaire de mots de passe s'il doit en proposer un ou en créer un.
              autocomplete: inscription ? 'new-password' : 'current-password',
            }),
            bouton({
              texte: inscription ? 'Créer mon compte' : 'Se connecter',
              type: 'submit',
              variante: 'c-button--block',
              occupe: envoi === 'compte',
              inactif: envoi !== null,
            })),
          h('p', { className: 'j-separateur' }, 'ou'),
          bouton({
            texte: 'Jouer en invité',
            variante: 'j-button--chocolat c-button--block',
            occupe: envoi === 'invite',
            inactif: envoi !== null,
            'aria-describedby': 'aide-invite',
            onClick: this.jouerEnInvite,
          }),
          h('p', { id: 'aide-invite', className: 'j-petit' },
            'Invité : choisis juste un pseudo. Aucun e-mail demandé. Jeu réservé aux 18 ans et plus.'))),
    );
  }
}
