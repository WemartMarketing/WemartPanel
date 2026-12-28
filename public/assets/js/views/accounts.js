import { api } from '../api.js';
import { busy, confirmDialog, field, h, icon, openDialog, showFieldErrors, toast } from '../dom.js';
import { formatDateTime } from '../format.js';
import { setAccounts, store } from '../store.js';

export const STATUS = {
  connected: ['Conectada', 'ok'],
  auth_error: ['Token inválido', 'bad'],
  permission_error: ['Sem permissão', 'bad'],
  rate_limited: ['Limite da Meta', 'warn'],
  error: ['Falha temporária', 'warn'],
};

export const statusTag = (status) => {
  const [label, tone] = STATUS[status] ?? STATUS.error;
  return h('span', { class: `status status-${tone}` }, label);
};

function expiryNote(account) {
  if (!account.token_expires_at || account.status === 'auth_error') return null;
  const days = Math.floor((new Date(account.token_expires_at) - Date.now()) / 86400000);
  if (days > 14) return null;
  return h('span', { class: 'sub sub-warn' }, days < 0 ? 'O acesso deste token já venceu' : `Token vence em ${formatDateTime(account.token_expires_at)}`);
}

export function openAccountForm(account, onSaved) {
  openDialog(account ? 'Editar conta' : 'Adicionar conta', (close) => {
    const submit = h('button', { type: 'submit', class: 'button button-primary' }, account ? 'Salvar alterações' : 'Adicionar conta');
    const message = h('p', { class: 'form-error', role: 'alert', hidden: true });
    const form = h('form', { class: 'form', novalidate: true, autocomplete: 'off' },
      field({ label: 'Nome personalizado da conta', name: 'name', type: 'text', maxlength: '120', required: true, value: account?.name ?? '', placeholder: 'Clínica Exemplo' }),
      account
        ? h('p', { class: 'static-field' }, h('span', {}, 'ID da conta de anúncios'), h('strong', {}, account.meta_id))
        : field({ label: 'ID da conta de anúncios da Meta', name: 'meta_id', type: 'text', required: true, placeholder: 'act_123456789', hint: 'Está na URL do Gerenciador de Anúncios, depois de act=.' }),
      field({
        label: account ? 'Novo token de acesso da Meta' : 'Token de acesso da Meta',
        name: 'token',
        type: 'password',
        autocomplete: 'new-password',
        required: !account,
        hint: account ? 'Deixe em branco para manter o token atual, que nunca é exibido.' : 'Precisa da permissão ads_read. Ele é guardado criptografado e não volta a ser exibido.',
      }),
      message,
      h('div', { class: 'form-actions' }, h('button', { type: 'button', class: 'button', onclick: close }, 'Cancelar'), submit));

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      message.hidden = true;
      const token = form.elements.token.value;
      if (account && token && !await confirmDialog({
        title: 'Substituir o token?',
        message: `O token atual de ${account.name} será trocado pelo novo, se a Meta o aceitar.`,
        confirmLabel: 'Substituir token',
      })) return;
      const data = { name: form.elements.name.value, token };
      try {
        await busy(submit, account && !token ? 'Salvando…' : 'Validando na Meta…', () => (account
          ? api.updateAccount({ id: account.id, ...data })
          : api.createAccount({ meta_id: form.elements.meta_id.value, ...data })));
        form.elements.token.value = '';
        close();
        toast(account ? 'Conta atualizada.' : 'Conta conectada.');
        onSaved();
      } catch (error) {
        showFieldErrors(form, error.fields);
        message.textContent = error.message;
        message.hidden = false;
      }
    });
    return form;
  });
}

async function openHistory(account) {
  const log = await api.accountLog(account.id);
  openDialog('Histórico de atualizações', () => h('div', {},
    h('p', { class: 'dialog-text' }, account.name),
    log.length === 0
      ? h('p', { class: 'muted' }, 'Nenhum registro ainda.')
      : h('ul', { class: 'log' }, log.map((entry) => h('li', { class: entry.level === 'error' ? 'is-error' : '' },
        h('time', { datetime: entry.created_at }, formatDateTime(entry.created_at)),
        h('span', {}, entry.message, entry.error_code && ` (código ${entry.error_code})`))))));
}

export async function renderAccounts(content) {
  const reload = async () => {
    setAccounts(await api.accounts());
    renderAccounts(content);
  };
  const report = (error) => toast(error.message, 'error');

  const check = async (account, button) => {
    try {
      await busy(button, 'Testando…', () => api.checkAccount(account.id));
      toast(`${account.name}: conexão confirmada pela Meta.`);
    } catch (error) {
      report(error);
    }
    await reload().catch(report);
  };
  const remove = async (account) => {
    if (!await confirmDialog({
      title: 'Remover esta conta?',
      message: `${account.name} (${account.meta_id}) sairá do painel, com o token, os dados em cache e os limites das campanhas. Nada muda na Meta.`,
      confirmLabel: 'Remover conta',
      danger: true,
    })) return;
    try {
      await api.deleteAccount(account.id);
      toast('Conta removida.');
      await reload();
    } catch (error) {
      report(error);
    }
  };
  const add = () => openAccountForm(null, () => reload().catch(report));

  const rows = store.accounts.map((account) => h('tr', {},
    h('td', { class: 'cell-main' }, account.name, h('span', { class: 'sub' }, account.meta_id)),
    h('td', { 'data-label': 'Situação' }, statusTag(account.status),
      account.last_error && h('span', { class: 'sub' }, account.last_error), expiryNote(account)),
    h('td', { 'data-label': 'Última atualização', class: 'num-text' }, account.last_synced_at ? formatDateTime(account.last_synced_at) : 'Ainda não atualizada'),
    h('td', { class: 'cell-actions' }, h('div', { class: 'actions' },
      h('button', { type: 'button', class: 'button button-small', onclick: () => openAccountForm(account, () => reload().catch(report)) }, 'Editar'),
      h('button', { type: 'button', class: 'button button-small', onclick: (event) => check(account, event.currentTarget) }, 'Atualizar conexão'),
      h('button', { type: 'button', class: 'button button-small', onclick: () => openHistory(account).catch(report) }, 'Histórico'),
      h('button', { type: 'button', class: 'button button-small button-quiet-danger', onclick: () => remove(account) }, 'Remover')))));

  content.replaceChildren(...[
    h('div', { class: 'page-head' },
      h('div', {}, h('h1', {}, 'Contas de anúncios'), h('p', { class: 'muted' }, 'Cada conta usa um token da Meta com acesso a ela.')),
      store.accounts.length > 0 && h('button', { type: 'button', class: 'button button-primary', onclick: add }, icon('plus'), 'Adicionar conta')),
    !store.accessProtected && h('p', { class: 'notice notice-warn' }, 'Qualquer pessoa com o endereço deste site consegue abrir o painel. Ative a proteção por senha descrita no README.'),
    store.accounts.length === 0
      ? h('section', { class: 'empty' }, h('h2', {}, 'Nenhuma conta cadastrada'),
        h('p', {}, 'Adicione uma conta com o ID e um token de acesso. O painel confirma tudo com a Meta antes de salvar.'),
        h('button', { type: 'button', class: 'button button-primary', onclick: add }, icon('plus'), 'Adicionar conta'))
      : h('section', { class: 'panel panel-flush' }, h('div', { class: 'table-wrap' }, h('table', { class: 'table' },
        h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Conta'), h('th', { scope: 'col' }, 'Situação da conexão'), h('th', { scope: 'col' }, 'Última atualização'), h('th', { scope: 'col' }, h('span', { class: 'sr-only' }, 'Ações')))),
        h('tbody', {}, rows)))),
  ].filter(Boolean));
}
