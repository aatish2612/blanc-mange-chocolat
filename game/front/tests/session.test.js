import { test } from 'node:test';
import assert from 'node:assert/strict';
import { creerSession, suiteSure } from '../src/session.js';

/** Faux sessionStorage : une simple Map. */
function fauxStockage(contenu) {
  const donnees = new Map(contenu ? [['bmc.session', contenu]] : []);
  return {
    donnees,
    getItem: (cle) => donnees.get(cle) ?? null,
    setItem: (cle, valeur) => donnees.set(cle, valeur),
    removeItem: (cle) => donnees.delete(cle),
  };
}

const REPONSE = { token: 'abc', expiresAt: '2026-12-28T20:00:00Z', joueur: { id: 7, pseudo: 'Lina' } };

test('FR-01 la session survit à un rechargement de page', () => {
  const stockage = fauxStockage();
  const session = creerSession(stockage);
  session.ouvrir(REPONSE);
  session.entrerDansSalle(12);

  const apresRechargement = creerSession(stockage);
  assert.equal(apresRechargement.estConnecte, true);
  assert.equal(apresRechargement.joueur.pseudo, 'Lina');
  assert.equal(apresRechargement.salleId, 12);
});

test('FR-02 fermer la session efface le jeton du navigateur', () => {
  const stockage = fauxStockage();
  const session = creerSession(stockage);
  session.ouvrir(REPONSE);
  session.fermer();
  assert.equal(session.estConnecte, false);
  assert.equal(stockage.donnees.size, 0);
});

test('FR-03 un stockage illisible ou incomplet compte comme « pas connecté »', () => {
  for (const contenu of ['{pas du json', 'null', '{"token":42}', '{"token":"abc"}']) {
    assert.equal(creerSession(fauxStockage(contenu)).estConnecte, false, contenu);
  }
});

test('FR-04 un stockage bloqué par le navigateur ne casse pas la connexion', () => {
  const refuse = () => { throw new Error('SecurityError'); };
  const session = creerSession({ getItem: refuse, setItem: refuse, removeItem: refuse });
  session.ouvrir(REPONSE);
  assert.equal(session.token, 'abc');
});

test('FR-05 après la connexion, seules nos pages sont acceptées comme destination', () => {
  assert.equal(suiteSure('/rejoindre/K7P2QX'), '/rejoindre/K7P2QX');
  assert.equal(suiteSure('/salle/12'), '/salle/12');
  for (const piege of ['//site-pirate.fr', 'https://site-pirate.fr', 'javascript:alert(1)', '/connexion', undefined]) {
    assert.equal(suiteSure(piege), '/salon', String(piege));
  }
});

test('FR-10 majJoueur met à jour l’avatar gardé en session, y compris l’avatar 0', () => {
  const stockage = fauxStockage();
  const session = creerSession(stockage);
  session.ouvrir({ ...REPONSE, joueur: { id: 7, pseudo: 'Lina', avatar: 4 } });
  session.majJoueur({ id: 7, pseudo: 'Lina', avatar: 0 });
  assert.equal(session.joueur.avatar, 0);
  assert.equal(creerSession(stockage).joueur.avatar, 0, 'survit au rechargement');
});

test('FR-11 suiteSure accepte la page d’avatar', () => {
  assert.equal(suiteSure('/avatar'), '/avatar');
});
