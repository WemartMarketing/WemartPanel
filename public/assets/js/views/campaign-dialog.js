import { api } from '../api.js';
import { busy, field, h, openDialog, showFieldErrors, toast } from '../dom.js';
import { moneyInput, number } from '../format.js';

const LIMITS = [
  ['blue_max', 'Limite da faixa azul'],
  ['green_max', 'Limite da faixa verde'],
  ['yellow_max', 'Limite da faixa amarela'],
];

export const limitFields = (limits, currency = 'BRL') => LIMITS.map(([name, label]) => field({
  label: `${label} (${currency === 'BRL' ? 'R$' : currency})`,
  name,
  type: 'text',
  inputmode: 'decimal',
  autocomplete: 'off',
  required: true,
  value: moneyInput(limits[name]),
}));

export const readLimits = (form) => Object.fromEntries(LIMITS.map(([name]) => [name, form.elements[name].value]));

/** Limites próprios e tipo de resultado de uma campanha. */
export function openCampaignDialog({ accountId, currency, campaign, onSaved }) {
  openDialog('Configurar campanha', (close) => {
    const limits = h('div', { class: 'field-row' }, limitFields(campaign.limits, currency));
    const radio = (value, label, checked) => h('label', { class: 'choice' },
      h('input', { type: 'radio', name: 'mode', value, checked, onchange: sync }), h('span', {}, label));
    const types = h('select', { id: 'result_type', name: 'result_type' },
      h('option', { value: '' }, 'Automático, conforme a campanha'),
      campaign.available_results.map(({ key, label }) => h('option', { value: key, selected: key === campaign.custom_result_type }, label)));
    const submit = h('button', { type: 'submit', class: 'button button-primary' }, 'Salvar');
    const message = h('p', { class: 'form-error', role: 'alert', hidden: true });

    const form = h('form', { class: 'form', novalidate: true },
      h('p', { class: 'dialog-text' }, campaign.name),
      campaign.has_delivery && h('dl', { class: 'mini-metrics' },
        [['Impressões', campaign.impressions], ['Alcance', campaign.reach], ['Cliques no link', campaign.link_clicks]]
          .map(([label, value]) => h('div', {}, h('dt', {}, label), h('dd', {}, number(value))))),
      h('fieldset', { class: 'choices' },
        h('legend', {}, 'Limites de classificação'),
        radio('global', 'Usar os limites globais', !campaign.custom_limits),
        radio('custom', 'Definir limites só para esta campanha', campaign.custom_limits)),
      limits,
      h('div', { class: 'field', 'data-field': 'result_type' },
        h('label', { for: 'result_type' }, 'Tipo de resultado'),
        types,
        h('p', { class: 'field-hint', 'data-hint': 'No modo automático, vale o resultado informado pela Meta para a campanha.' }, 'No modo automático, vale o resultado informado pela Meta para a campanha.')),
      message,
      h('div', { class: 'form-actions' }, h('button', { type: 'button', class: 'button', onclick: close }, 'Cancelar'), submit));

    function sync() {
      limits.hidden = form.elements.mode.value !== 'custom';
    }
    sync();

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      message.hidden = true;
      try {
        await busy(submit, 'Salvando…', () => api.saveCampaign({
          account_id: accountId,
          campaign_id: campaign.id,
          custom_limits: form.elements.mode.value === 'custom',
          ...readLimits(form),
          result_type: types.value,
        }));
        close();
        toast('Configuração da campanha salva.');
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
