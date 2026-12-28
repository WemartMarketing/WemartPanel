// Estado compartilhado entre as telas. Só preferências de visualização ficam no navegador.
const KEY = 'wsp-preferencias';

function read() {
  try {
    return JSON.parse(localStorage.getItem(KEY)) ?? {};
  } catch {
    return {};
  }
}

const saved = read();
export const store = {
  accounts: [],
  accessProtected: true,
  /** Métricas exibidas, na ordem salva no servidor */
  columns: [],
  period: saved.period?.preset ? saved.period : { preset: 'last_7d' },
  /** null = todas as contas */
  selected: Array.isArray(saved.selected) ? saved.selected : null,
  /** Inclui campanhas inativas com gasto ou resultado no período */
  showInactive: saved.showInactive === true,
  /** Map: id da conta => { data, loading, failure } */
  dashboards: new Map(),
};

export function savePreferences() {
  try {
    localStorage.setItem(KEY, JSON.stringify({ period: store.period, selected: store.selected, showInactive: store.showInactive }));
  } catch { /* navegação privada: as preferências valem só nesta visita */ }
}

export function setAccounts({ accounts, access_protected: accessProtected, columns }) {
  store.columns = columns;
  store.accounts = accounts;
  store.accessProtected = accessProtected;
  if (store.selected) {
    store.selected = store.selected.filter((id) => accounts.some((account) => account.id === id));
    if (store.selected.length === 0 || store.selected.length === accounts.length) store.selected = null;
  }
  for (const id of store.dashboards.keys()) {
    if (!accounts.some((account) => account.id === id)) store.dashboards.delete(id);
  }
}

export const selectedAccounts = () => store.accounts.filter((account) => store.selected === null || store.selected.includes(account.id));
