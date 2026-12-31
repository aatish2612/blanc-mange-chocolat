import {
  h, render, Component, createStore, createRouter, createHttpClient, announce, focusElement,
} from '/frameworks/js/src/index.js';

const api = createHttpClient({ baseUrl: '/api' });
const store = createStore({ taches: [], erreur: null });

/**
 * Exécute une action sur l'API, puis relit la liste : le serveur a toujours le dernier mot.
 * Renvoie true si tout s'est bien passé.
 */
async function agir(action, message) {
  if (api.status.getState().loading) return false; // évite le double envoi
  const actif = document.activeElement;
  try {
    await action?.();
    const { taches } = await api.get('/taches');
    store.setState({ taches, erreur: null });
    if (message) announce(message); // lu par les lecteurs d'écran
    await null; // laisse le framework redessiner
    // Le bouton utilisé a disparu avec sa ligne : sans cela, l'utilisateur au clavier serait perdu.
    if (!actif.isConnected) focusElement(document.querySelector('h1'));
    return true;
  } catch (erreur) {
    // 422 : le serveur dit quel champ est invalide. Sinon, on affiche son message général.
    const detail = erreur.details?.fields?.titre?.[0];
    store.setState({ erreur: detail ? `Le titre ${detail}.` : erreur.message });
    return false;
  }
}

class Formulaire extends Component {
  constructor(props) {
    super(props);
    this.state = { titre: '' };
  }

  async envoyer(evenement) {
    evenement.preventDefault(); // sinon le navigateur recharge la page
    const { titre } = this.state;
    if (await agir(() => api.post('/taches', { body: { titre } }), 'Tâche ajoutée')) this.setState({ titre: '' });
  }

  render() {
    return h('form', { className: 'l-stack', onSubmit: (e) => this.envoyer(e) },
      h('div', { className: 'c-field' },
        h('label', { className: 'c-field__label', for: 'titre' }, 'Nouvelle tâche'),
        h('input', {
          className: 'c-field__input', id: 'titre', value: this.state.titre, required: true, maxlength: 80,
          autocomplete: 'off', onInput: (e) => this.setState({ titre: e.target.value }),
        })),
      h('button', { className: 'c-button' }, 'Ajouter'));
  }
}

class Tache extends Component {
  static props = { tache: { type: 'object', required: true } }; // vérifié par le framework

  render() {
    const { id, titre, faite } = this.props.tache;
    return h('li', { className: 'c-list__item' },
      h('label', { className: `c-choice tache ${faite ? 'tache--faite' : ''}` },
        h('input', {
          className: 'c-choice__input', type: 'checkbox', checked: faite,
          onChange: (e) => agir(() => api.patch(`/taches/${id}`, { body: { faite: e.target.checked } })),
        }),
        titre),
      h('button', {
        className: 'c-button c-button--ghost c-button--sm', type: 'button',
        'aria-label': `Supprimer ${titre}`,
        onClick: () => agir(() => api.delete(`/taches/${id}`), `${titre} : supprimée`),
      }, 'Supprimer'));
  }
}

class PageTaches extends Component {
  render() {
    const taches = store.getState().taches.filter(this.props.garder);
    return h('div', { className: 'l-stack' },
      h(Formulaire),
      taches.length === 0
        ? h('p', null, 'Aucune tâche ici.')
        : h('ul', { className: 'c-list c-list--divided' }, taches.map((tache) => h(Tache, { tache }))));
  }
}

class PageIntrouvable extends Component {
  render() {
    return h('p', null, 'Cette page n’existe pas.');
  }
}

const routes = [
  { path: '/', component: PageTaches, meta: { titre: 'Toutes', garder: () => true } },
  { path: '/a-faire', component: PageTaches, meta: { titre: 'À faire', garder: (t) => !t.faite } },
  { path: '/faites', component: PageTaches, meta: { titre: 'Faites', garder: (t) => t.faite } },
];
const routeur = createRouter({ routes, notFound: PageIntrouvable });

class App extends Component {
  constructor(props) {
    super(props);
    this.state = { page: routeur.current() };
  }

  onMount() {
    this.subscribe(store); // se redessine quand la liste ou l'erreur change
    this.addCleanup(routeur.subscribe((page) => {
      this.setState({ page });
      store.setState({ erreur: null }); // l'erreur de la page précédente n'a plus de sens
    }));
    agir(); // premier chargement
  }

  onUpdate(anciennesProps, ancienEtat) {
    // Nouvelle page : le focus va sur le titre, comme après un vrai chargement.
    if (ancienEtat.page !== this.state.page) focusElement(document.querySelector('h1'));
  }

  render() {
    const { path, component: Page, route } = this.state.page;
    const { erreur } = store.getState();
    return h('main', { className: 'l-container l-container--narrow l-stack l-stack--6 u-mt-4' },
      h('h1', null, `Mes tâches : ${route?.meta.titre ?? 'page introuvable'}`),
      h('nav', { className: 'l-cluster', 'aria-label': 'Filtres' }, routes.map((r) => h('a', {
        className: `c-button c-button--sm ${r.path === path ? '' : 'c-button--ghost'}`,
        href: r.path, 'data-link': true, 'aria-current': r.path === path ? 'page' : null,
      }, r.meta.titre))),
      h('div', { role: 'alert' }, erreur && h('div', { className: 'c-notification c-notification--danger' },
        h('p', { className: 'c-notification__title' }, erreur))),
      h(Page, route?.meta));
  }
}

routeur.start();
render(h(App), document.getElementById('app'));
