/**
 * Petits morceaux d'interface réutilisés par plusieurs pages.
 * De simples fonctions qui renvoient un vnode : pas d'état, donc pas besoin d'un Component.
 */
import { h } from '../framework.js';
import { CONTENUS, MODES, texteFin } from '../textes.js';

/** Icône décorative (assets/icones/<nom>.svg), colorée comme le texte voisin. Voir styles/_elements.scss. */
export const icone = (nom) => h('span', { className: `j-icone j-icone--${nom}`, 'aria-hidden': 'true' });

/**
 * Bouton avec état « envoi en cours ».
 * aria-disabled plutôt que disabled : un bouton « disabled » perd le focus clavier au moment
 * du clic. En échange, le clic arrive encore : c'est ici qu'on l'ignore.
 */
export function bouton({ texte, icone: nom, variante = '', occupe = false, inactif = false, onClick, type = 'button', ...reste }) {
  const bloque = occupe || inactif;
  return h('button', {
    type,
    className: `c-button ${variante}`.trim(),
    'aria-busy': occupe ? 'true' : null,
    'aria-disabled': bloque ? 'true' : null,
    onClick: (event) => {
      if (bloque) event.preventDefault(); // bloque aussi l'envoi du formulaire (type submit)
      else onClick?.(event);
    },
    ...reste,
  }, nom && icone(nom), h('span', null, texte));
}

/** Champ texte avec libellé, aide et erreur reliées pour les lecteurs d'écran. */
export function champ({ id, label, aide, erreur, ...attributs }) {
  const description = [aide && `${id}-aide`, erreur && `${id}-erreur`].filter(Boolean).join(' ');
  return h('div', { className: 'c-field' },
    h('label', { className: 'c-field__label', for: id }, label),
    h('input', {
      id,
      className: 'c-field__input',
      type: 'text',
      'aria-invalid': erreur ? 'true' : null,
      'aria-describedby': description || null,
      ...attributs,
    }),
    aide && h('p', { className: 'c-field__hint', id: `${id}-aide` }, aide),
    erreur && h('p', { className: 'c-field__error', id: `${id}-erreur` }, erreur),
  );
}

/** Liste déroulante. options : [[valeur, texte], …] */
export function liste({ id, label, options, valeur, onChange }) {
  return h('div', { className: 'c-field' },
    h('label', { className: 'c-field__label', for: id }, label),
    h('select', { id, className: 'c-field__input', onChange: (event) => onChange(event.target.value) },
      // « selected » sur l'option, et pas « value » sur <select> : au premier rendu, value
      // serait appliquée avant que les options existent, donc ignorée par le navigateur.
      options.map(([v, texte]) => h('option', { value: v, selected: v === valeur }, texte))),
  );
}

// Avatar choisi par le joueur (SKO-41) : un numéro de 0 à 5, comme le nom de l'image.
// Attention, 0 est un avatar valable : on teste « est-ce un entier », jamais « if (avatar) ».
// Repli sur l'id pour une donnée ancienne qui n'aurait pas encore d'avatar.
export const NB_AVATARS = 6;

export const numeroAvatar = ({ id, avatar: numero }) =>
  (Number.isInteger(numero) ? numero : id % NB_AVATARS);

export const avatar = (joueur, taille = '') =>
  h('span', { className: `c-avatar ${taille}`.trim() },
    h('img', { className: 'c-avatar__image', src: `/assets/avatars/${numeroAvatar(joueur)}.webp`, alt: '' }));

/** Étiquettes d'une partie : mode, contenu, fin. */
export const etiquettes = (room) =>
  h('div', { className: 'l-cluster' },
    h('span', { className: 'c-badge' }, MODES[room.mode]),
    h('span', { className: `c-badge ${room.contenu === 'hard' ? 'j-badge--hard' : ''}`.trim() },
      room.contenu === 'hard' && icone('attention'), CONTENUS[room.contenu]),
    h('span', { className: 'c-badge' }, texteFin(room)));

/** Bandeau affiché pendant une coupure ; la place reste réservée dans le DOM virtuel. */
export const bandeauReconnexion = (visible) =>
  h('div', { role: 'status' }, visible && h('p', { className: 'j-bandeau' }, 'Connexion perdue. Reconnexion…'));
