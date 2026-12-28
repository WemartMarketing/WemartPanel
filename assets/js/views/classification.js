import { api } from '../api.js';
import { busy, h, icon, showFieldErrors, toast } from '../dom.js';
import { money } from '../format.js';
import { store } from '../store.js';
import { limitFields, openCampaignDialog, readLimits } from './campaign-dialog.js';

const ranges = (limits, currency) => [
  ['blue', 'Azul', 'Custo baixo', `menor que ${money(limits.blue_max, currency)}`],
  ['green', 'Verde', 'Na média para baixo', `de ${money(limits.blue_max, currency)} até menos de ${money(limits.green_max, currency)}`],
  ['yellow', 'Amarelo', 'Na média para alto', `de ${money(limits.green_max, currency)} até menos de ${money(limits.yellow_max, currency)}`],
  ['red', 'Vermelho', 'Custo alto', `a partir de ${money(limits.yellow_max, currency)}`],
];

const scale = (limits) => h('ul', { class: 'scale' }, ranges(limits).map(([level, name, meaning, text]) => h('li', { class: `scale-${level}` },
  h('strong', {}, name), h('span', {}, meaning), h('span', { class: 'scale-range' }, text))));

const compact = (limits, currency) => [limits.blue_max, limits.green_max, limits.yellow_max].map((value) => money(value, currency)).join(' · ');

export async function renderClassification(content) {
  const { global, campaigns } = await api.classification();
  const reload = () => renderClassification(content);

  let view = scale(global);
  const submit = h('button', { type: 'submit', class: 'button button-primary' }, 'Salvar limites');
  const message = h('p', { class: 'form-error', role: 'alert', hidden: true });
  const form = h('form', { class: 'form', novalidate: true },
    h('div', { class: 'field-row' }, limitFields(global)),
    message,
    h('div', { class: 'form-actions form-actions-start' }, submit));
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    message.hidden = true;
    try {
      const limits = await busy(submit, 'Salvando…', () => api.saveClassification(readLimits(form)));
      showFieldErrors(form);
      const updated = scale(limits);
      view.replaceWith(updated);
      view = updated;
      toast('Limites globais salvos.');
      reload();
    } catch (error) {
      showFieldErrors(form, error.fields);
      message.textContent = error.message;
      message.hidden = false;
    }
  });

  const edit = (campaign) => {
    const loaded = store.dashboards.get(campaign.account_id)?.data?.campaigns.find(({ id }) => id === campaign.id);
    openCampaignDialog({ accountId: campaign.account_id, currency: campaign.currency, campaign: { ...loaded, ...campaign, available_results: loaded?.available_results ?? campaign.available_results }, onSaved: reload });
  };

  const table = campaigns.length === 0
    ? h('p', { class: 'muted' }, 'As campanhas ativas aparecem aqui depois que o painel carrega os dados de uma conta.')
    : h('div', { class: 'table-wrap' }, h('table', { class: 'table' },
      h('thead', {}, h('tr', {}, ['Campanha', 'Conta', 'Limites em uso', 'Azul · Verde · Amarelo', ''].map((title) => h('th', { scope: 'col' }, title || h('span', { class: 'sr-only' }, 'Ações'))))),
      h('tbody', {}, campaigns.map((campaign) => h('tr', {},
        h('td', { class: 'cell-main' }, campaign.name || campaign.id, !campaign.active && h('span', { class: 'sub' }, 'Não está ativa agora')),
        h('td', { 'data-label': 'Conta' }, campaign.account_name),
        h('td', { 'data-label': 'Limites em uso' }, h('span', { class: `tag ${campaign.custom_limits ? 'tag-blue' : ''}` }, campaign.custom_limits ? 'Personalizados' : 'Globais')),
        h('td', { 'data-label': 'Azul · Verde · Amarelo', class: 'num-text' },
          campaign.currency !== 'BRL' && !campaign.custom_limits ? `Defina limites em ${campaign.currency}` : compact(campaign.limits, campaign.custom_limits ? campaign.currency : 'BRL')),
        h('td', { class: 'cell-actions' }, h('button', { type: 'button', class: 'button button-small', 'aria-label': `Configurar ${campaign.name}`, onclick: () => edit(campaign) }, icon('sliders'), 'Configurar')))))));

  content.replaceChildren(
    h('div', { class: 'page-head' }, h('div', {}, h('h1', {}, 'Configurações de classificação'),
      h('p', { class: 'muted' }, 'A cor de cada campanha depende do custo por resultado no período selecionado no painel.'))),
    h('section', { class: 'panel' },
      h('h2', {}, 'Limites globais'),
      h('p', { class: 'muted' }, 'Valem para todas as campanhas em reais que não têm limites próprios. A faixa vermelha começa onde a amarela termina.'),
      view, form),
    h('section', { class: 'panel' },
      h('h2', {}, 'Limites por campanha'),
      h('p', { class: 'muted' }, 'Limites personalizados têm prioridade sobre os globais.'),
      table),
  );
}
