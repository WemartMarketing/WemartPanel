import { api } from './api.js';
import { h } from './dom.js';
import { setAccounts } from './store.js';
import { renderAccounts } from './views/accounts.js';
import { renderClassification } from './views/classification.js';
import { renderCustomize } from './views/customize.js';
import { renderDashboard } from './views/dashboard.js';

const VIEWS = { painel: renderDashboard, contas: renderAccounts, classificacao: renderClassification, personalizar: renderCustomize };
const content = document.getElementById('conteudo');
let leave = null;
let current = 0;

function errorState(error) {
  return h('section', { class: 'empty' },
    h('h1', {}, 'O painel não pôde ser carregado'),
    h('p', {}, error.message),
    h('button', { type: 'button', class: 'button button-primary', onclick: show }, 'Tentar novamente'));
}

async function show() {
  const turn = ++current;
  const name = location.hash.slice(1);
  const view = name in VIEWS ? name : 'painel';
  for (const link of document.querySelectorAll('.nav a')) {
    if (link.hash === `#${view}`) {
      link.setAttribute('aria-current', 'page');
      link.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }
    else link.removeAttribute('aria-current');
  }
  leave?.();
  leave = null;
  if (!content.hasChildNodes()) content.append(h('p', { class: 'loading' }, 'Carregando o painel…'));
  try {
    const accounts = await api.accounts();
    if (turn !== current) return;
    setAccounts(accounts);
    const cleanup = await VIEWS[view](content);
    if (turn === current) leave = cleanup ?? null;
    else cleanup?.();
  } catch (error) {
    if (turn === current) content.replaceChildren(errorState(error));
  }
}

addEventListener('hashchange', (event) => {
  if (new URL(event.newURL).hash === '#conteudo') return;
  show().then(() => scrollTo(0, 0));
});
show();
