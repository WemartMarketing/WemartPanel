import { api } from '../api.js';
import { h, icon, toast } from '../dom.js';
import { formatRange, formatShortDateTime, money, number, plural } from '../format.js';
import { LEVELS, levelLabel, summarize } from '../kpis.js';
import { PRESETS, periodLabel, rangeOf, todayInPanel } from '../period.js';
import { savePreferences, selectedAccounts, store } from '../store.js';
import { openAccountForm, statusTag } from './accounts.js';
import { openCampaignDialog } from './campaign-dialog.js';

const AUTO_REFRESH_MS = 15 * 60 * 1000;
const PARALLEL_ACCOUNTS = 3;

// Filtros da tabela valem até recarregar a página.
const filters = { level: null, search: '', group: null, sort: { by: 'spend', desc: true } };

export async function renderDashboard(content) {
  if (store.accounts.length === 0) {
    content.replaceChildren(h('section', { class: 'empty' },
      h('h1', {}, 'Conecte a primeira conta de anúncios'),
      h('p', {}, 'Com o ID da conta e um token de acesso da Meta, as campanhas ativas aparecem aqui com investimento, resultados e custo por resultado.'),
      h('button', { type: 'button', class: 'button button-primary', onclick: () => openAccountForm(null, () => location.reload()) }, icon('plus'), 'Adicionar conta')));
    return null;
  }

  let controller = new AbortController();
  const toolbar = h('div', { class: 'toolbar' });
  const kpis = h('section', { class: 'kpis', 'aria-label': 'Indicadores gerais' });
  const levels = h('div', { class: 'levels', role: 'group', 'aria-label': 'Filtrar por desempenho' });
  const search = h('input', { type: 'search', id: 'busca', placeholder: 'Buscar campanha', 'aria-label': 'Buscar campanha', value: filters.search, oninput: (event) => { filters.search = event.target.value; drawSections(); } });
  const sections = h('div', { class: 'sections' });
  content.replaceChildren(h('h1', { class: 'sr-only' }, 'Painel de campanhas'), toolbar, kpis,
    h('div', { class: 'filterbar' }, levels, h('div', { class: 'search' }, icon('search'), search)), sections);

  const entry = (id) => store.dashboards.get(id) ?? { data: null, loading: false, failure: null };
  const setEntry = (id, change) => store.dashboards.set(id, { ...entry(id), ...change });
  const loadedData = () => selectedAccounts().map(({ id }) => entry(id).data).filter(Boolean);

  // ---------- Carregamento ----------

  async function loadAccount(id, refresh, signal) {
    setEntry(id, { loading: true, failure: null });
    draw();
    try {
      const data = await api.dashboard(id, store.period, refresh, signal);
      if (signal.aborted) return;
      setEntry(id, { data, loading: false });
      const index = store.accounts.findIndex((account) => account.id === id);
      if (index >= 0) store.accounts[index] = data.account;
      if (data.notice && refresh) toast(`${data.account.name}: ${data.notice}`, 'info');
    } catch (error) {
      if (error.name === 'AbortError' || signal.aborted) return;
      setEntry(id, { loading: false, failure: error.message });
    }
    draw();
  }

  /** Cada conta é uma requisição própria: a falha de uma não afeta as outras. */
  async function load({ refresh = false, ids = selectedAccounts().map(({ id }) => id) } = {}) {
    const { signal } = controller;
    const queue = [...ids];
    ids.forEach((id) => setEntry(id, { loading: true }));
    draw();
    await Promise.all(Array.from({ length: PARALLEL_ACCOUNTS }, async () => {
      while (queue.length > 0 && !signal.aborted) await loadAccount(queue.shift(), refresh, signal);
    }));
  }

  function restart() {
    controller.abort();
    controller = new AbortController();
    store.dashboards.clear(); // nunca mostrar números de outro período enquanto carrega
    savePreferences();
    load();
  }

  // ---------- Barra superior ----------

  function popover(label, build) {
    const details = h('details', { class: 'popover' }, h('summary', { class: 'button' }, label, icon('chevron')));
    const close = () => { details.open = false; };
    details.append(h('div', { class: 'popover-body' }, build(close)));
    details.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { close(); details.querySelector('summary').focus(); }
    });
    return details;
  }

  function periodControl() {
    const range = rangeOf(store.period);
    return popover([icon('calendar'), h('span', { class: 'period-name' }, periodLabel(store.period)), h('span', { class: 'period-range' }, formatRange(range.since, range.until))], (close) => {
      const choose = (period) => { close(); store.period = period; drawToolbar(); restart(); };
      const message = h('p', { class: 'form-error', role: 'alert', hidden: true });
      const date = (name, label, value) => h('div', { class: 'field' }, h('label', { for: name }, label), h('input', { type: 'date', id: name, name, value, max: todayInPanel(), required: true }));
      const form = h('form', { class: 'custom-period', novalidate: true },
        h('p', { class: 'popover-title' }, 'Período personalizado'),
        h('div', { class: 'field-row' }, date('since', 'Data inicial', range.since), date('until', 'Data final', range.until)),
        message,
        h('button', { type: 'submit', class: 'button button-primary' }, 'Aplicar período'));
      form.addEventListener('submit', (event) => {
        event.preventDefault();
        const since = form.elements.since.value;
        const until = form.elements.until.value;
        const problem = !since || !until ? 'Informe a data inicial e a data final.'
          : since > until ? 'A data inicial deve ser anterior ou igual à data final.'
            : until > todayInPanel() ? 'A data final não pode estar no futuro.' : null;
        message.textContent = problem ?? '';
        message.hidden = !problem;
        if (!problem) choose({ preset: 'custom', since, until });
      });
      return [h('div', { class: 'preset-list' }, PRESETS.map(([preset, label]) => h('button', {
        type: 'button', 'aria-pressed': String(store.period.preset === preset), onclick: () => choose({ preset }),
      }, label))), form];
    });
  }

  function accountControl() {
    const count = selectedAccounts().length;
    const label = store.selected === null ? 'Todas as contas' : count === 1 ? selectedAccounts()[0].name : `${count} contas`;
    return popover([icon('accounts'), h('span', { class: 'ellipsis' }, label)], (close) => {
      const boxes = store.accounts.map(({ id, name }) => h('label', { class: 'choice' },
        h('input', { type: 'checkbox', value: String(id), checked: store.selected === null || store.selected.includes(id) }), h('span', {}, name)));
      const inputs = boxes.map((box) => box.querySelector('input'));
      const all = h('input', { type: 'checkbox', checked: store.selected === null, onchange: () => { inputs.forEach((input) => { input.checked = all.checked; }); update(); } });
      const apply = h('button', { type: 'button', class: 'button button-primary', onclick: () => {
        const ids = inputs.filter((input) => input.checked).map((input) => Number(input.value));
        store.selected = ids.length === inputs.length ? null : ids;
        savePreferences();
        close();
        drawToolbar();
        load({ ids: selectedAccounts().map(({ id }) => id).filter((id) => !entry(id).data && !entry(id).loading) });
      } }, 'Aplicar');
      const update = () => {
        const checked = inputs.filter((input) => input.checked).length;
        all.checked = checked === inputs.length;
        all.indeterminate = checked > 0 && checked < inputs.length;
        apply.disabled = checked === 0;
      };
      inputs.forEach((input) => input.addEventListener('change', update));
      update();
      return [h('div', { class: 'choice-list' }, h('label', { class: 'choice choice-all' }, all, h('span', {}, 'Todas as contas')), boxes), apply];
    });
  }

  const updatedLabel = h('span', { class: 'updated' });
  const refreshButton = h('button', { type: 'button', class: 'button button-primary', onclick: () => load({ refresh: true }) }, icon('refresh'), h('span', {}, 'Atualizar dados'));

  function drawToolbar() {
    toolbar.replaceChildren(h('div', { class: 'toolbar-group' }, periodControl(), accountControl()), h('div', { class: 'toolbar-group' }, updatedLabel, refreshButton));
  }

  function drawStatus() {
    const loading = selectedAccounts().filter(({ id }) => entry(id).loading).length;
    const times = loadedData().map((data) => data.updated_at).filter(Boolean).sort();
    refreshButton.disabled = loading > 0;
    refreshButton.classList.toggle('is-loading', loading > 0);
    refreshButton.querySelector('span').textContent = loading > 0 ? 'Atualizando…' : 'Atualizar dados';
    updatedLabel.textContent = times.length > 0 ? `Última atualização: ${formatShortDateTime(times[0])}` : '';
  }

  // ---------- Indicadores ----------

  function drawKpis() {
    const accounts = selectedAccounts();
    const data = loadedData();
    const waiting = data.length < accounts.length && accounts.some(({ id }) => entry(id).loading);
    const missing = accounts.filter(({ id }) => !entry(id).loading && !entry(id).data?.has_metrics).length;
    const summary = summarize(data.filter((item) => item.has_metrics));
    const active = data.filter((item) => item.has_campaign_data).reduce((total, item) => total + item.campaigns.length, 0);
    const group = summary.groups.find(({ id }) => id === filters.group) ?? summary.groups[0];
    const connected = accounts.filter(({ status }) => status === 'connected').length;
    const hasGroups = summary.groups.length > 0;
    const mixedCurrency = new Set(summary.groups.map(({ currency }) => currency)).size > 1;
    const label = (item) => item.label + (mixedCurrency ? ` (${item.currency})` : '');

    const typePicker = summary.groups.length > 1
      ? h('select', { class: 'kpi-select', 'aria-label': 'Tipo de resultado dos indicadores', onchange: (event) => { filters.group = event.target.value; drawKpis(); } },
        summary.groups.map((item) => h('option', { value: item.id, selected: item === group }, label(item))))
      : h('span', { class: 'kpi-note' }, group ? label(group) : 'Nenhum resultado identificado');

    const card = (title, value, note) => h('div', { class: 'kpi' }, h('h2', {}, title),
      waiting && data.length === 0 ? h('span', { class: 'skeleton skeleton-value' }) : h('p', { class: 'kpi-value' }, value),
      typeof note === 'string' ? h('span', { class: 'kpi-note' }, note) : note);
    const noMetrics = data.every((item) => !item.has_metrics);
    const [main, ...others] = summary.spend;

    kpis.replaceChildren(...[
      card('Investimento total', noMetrics ? '–' : money(main?.total ?? 0, main?.currency ?? 'BRL'),
        others.length > 0 ? `Mais ${others.map((item) => money(item.total, item.currency)).join(' e ')}` : 'Campanhas ativas no período'),
      card('Total de resultados', hasGroups ? number(group.results) : noMetrics ? '–' : 'Sem resultados', typePicker),
      card(group?.per_mille ? 'Custo médio por mil' : 'Custo médio por resultado', group?.cost != null ? money(group.cost, group.currency) : 'N/A',
        group ? `${money(group.spend, group.currency)} em ${plural(group.campaigns, 'campanha', 'campanhas')}` : 'Sem resultados no período'),
      card('Campanhas ativas', data.some((item) => item.has_campaign_data) ? number(active) : '–', summary.untyped > 0 ? `${summary.untyped} sem tipo de resultado definido` : 'Ativas na Meta agora'),
      card('Contas conectadas', String(connected), connected === accounts.length ? 'Todas funcionando' : `de ${accounts.length} selecionadas`),
      summary.groups.length > 1 && h('p', { class: 'kpis-foot' }, 'Há tipos de resultado diferentes. Eles não são somados: escolha o tipo em "Total de resultados".'),
      missing > 0 && h('p', { class: 'kpis-foot kpis-foot-warn' }, `${plural(missing, 'conta sem dados ficou', 'contas sem dados ficaram')} fora dos totais.`),
    ].filter(Boolean));
  }

  function drawLevels() {
    const campaigns = loadedData().flatMap((data) => data.campaigns);
    const button = (level, label, count) => h('button', {
      type: 'button', 'aria-pressed': String(filters.level === level), onclick: () => { filters.level = level; drawLevels(); drawSections(); },
    }, level && h('span', { class: `dot dot-${level}`, 'aria-hidden': 'true' }), label, h('span', { class: 'count' }, number(count)));
    levels.replaceChildren(button(null, 'Todas', campaigns.length),
      ...LEVELS.map(([level, label]) => button(level, label, campaigns.filter(({ classification }) => classification === level).length)));
  }

  // ---------- Contas e campanhas ----------

  const sortValue = { name: (item) => item.name.toLocaleLowerCase('pt-BR'), spend: (item) => item.spend, results: (item) => item.results, cost_per_result: (item) => item.cost_per_result };

  function visibleCampaigns(campaigns) {
    const term = filters.search.trim().toLocaleLowerCase('pt-BR');
    const { by, desc } = filters.sort;
    return campaigns
      .filter((item) => (filters.level === null || item.classification === filters.level) && item.name.toLocaleLowerCase('pt-BR').includes(term))
      .sort((a, b) => {
        const [x, y] = [sortValue[by](a), sortValue[by](b)];
        if (x === null || y === null) return (x === null) - (y === null); // sem dados sempre no fim
        return (typeof x === 'string' ? x.localeCompare(y, 'pt-BR') : x - y) * (desc ? -1 : 1);
      });
  }

  function header(key, label, numeric) {
    const sorted = filters.sort.by === key;
    return h('th', { scope: 'col', class: numeric ? 'num' : '', 'aria-sort': sorted ? (filters.sort.desc ? 'descending' : 'ascending') : 'none' },
      h('button', { type: 'button', class: 'sort', onclick: () => { filters.sort = { by: key, desc: sorted ? !filters.sort.desc : key !== 'name' }; drawSections(); } }, label));
  }

  function resultCells(item, currency) {
    const cell = (label, value, note) => h('td', { class: 'num', 'data-label': label }, h('span', { class: /^(Sem|N)/.test(value) ? 'muted' : '' }, value), note && h('span', { class: 'sub' }, note));
    if (!item.metrics_known) return [cell('Investimento', '–'), cell('Resultados', '–'), cell('Custo por resultado', '–')];
    if (!item.has_delivery) return [cell('Investimento', 'Sem veiculação'), cell('Resultados', 'Sem resultados'), cell('Custo por resultado', 'N/A')];
    return [
      cell('Investimento', money(item.spend, currency)),
      cell('Resultados', item.results === null ? 'N/A' : item.results > 0 ? number(item.results) : 'Sem resultados'),
      cell('Custo por resultado', item.cost_per_result === null ? 'N/A' : money(item.cost_per_result, currency), item.cost_per_result !== null && item.result_type.per_mille && 'por mil'),
    ];
  }

  function campaignRow(item, data) {
    const { account } = data;
    const reason = item.currency_not_comparable ? `Defina limites em ${account.currency} para classificar esta campanha` : levelLabel(item.classification);
    const type = item.result_type?.label ?? (item.result_ambiguous ? 'Vários tipos' : 'Não identificado');
    return h('tr', {},
      h('td', { class: 'cell-main' }, h('div', { class: 'campaign' },
        h('span', { class: `dot dot-${item.classification}`, role: 'img', 'aria-label': reason, title: reason }),
        h('span', {}, item.name, item.custom_limits && h('span', { class: 'sub' }, 'Limites personalizados'), item.currency_not_comparable && h('span', { class: 'sub' }, `Defina limites em ${account.currency} para classificar`)))),
      h('td', { 'data-label': 'Status' }, h('span', { class: 'status status-ok' }, 'Ativa'), item.status === 'active_no_adsets' && h('span', { class: 'sub' }, 'Sem conjunto ativo')),
      h('td', { 'data-label': 'Tipo de resultado' }, type, !item.result_type && h('span', { class: 'sub' }, 'Escolha em Configurar')),
      resultCells(item, account.currency),
      h('td', { class: 'num-text nowrap', 'data-label': 'Atualização' }, formatShortDateTime(data.updated_at)),
      h('td', { class: 'cell-actions' }, h('button', {
        type: 'button', class: 'icon-button', 'aria-label': `Configurar ${item.name}`, title: 'Configurar limites e tipo de resultado',
        onclick: () => openCampaignDialog({ accountId: account.id, currency: account.currency, campaign: item, onSaved: () => load({ ids: [account.id] }) }),
      }, icon('sliders'), h('span', { class: 'only-mobile' }, 'Configurar'))));
  }

  function sectionBody({ data, loading, failure }) {
    if (!data) {
      if (loading) return h('div', { class: 'skeleton-rows', role: 'status', 'aria-label': 'Carregando campanhas' }, Array.from({ length: 3 }, () => h('span', { class: 'skeleton' })));
      return h('p', { class: 'notice notice-error' }, failure ?? 'Os dados ainda não foram carregados.');
    }
    const parts = [];
    if (failure) parts.push(h('p', { class: 'notice notice-error' }, failure));
    if (data.error) {
      const fixable = ['auth_error', 'permission_error'].includes(data.error.status);
      parts.push(h('div', { class: `notice ${data.stale ? 'notice-warn' : 'notice-error'}` },
        h('p', {}, data.stale && h('strong', {}, `Dados desatualizados, de ${formatShortDateTime(data.updated_at)}. `), data.error.message),
        fixable && h('button', { type: 'button', class: 'button button-small', onclick: () => openAccountForm(data.account, () => load({ ids: [data.account.id], refresh: true })) }, 'Substituir token')));
    }
    if (!data.has_campaign_data) return parts;
    if (data.campaigns.length === 0) return [...parts, h('p', { class: 'section-empty' }, 'Nenhuma campanha ativa nesta conta agora.')];
    const visible = visibleCampaigns(data.campaigns);
    if (visible.length === 0) return [...parts, h('p', { class: 'section-empty' }, 'Nenhuma campanha desta conta corresponde aos filtros.')];
    if (data.has_metrics && data.campaigns.every((item) => !item.has_delivery)) parts.push(h('p', { class: 'section-empty' }, 'As campanhas ativas não tiveram veiculação neste período.'));
    return [...parts, h('div', { class: 'table-wrap', tabindex: '0', role: 'region', 'aria-label': `Campanhas de ${data.account.name}` }, h('table', { class: 'table table-campaigns' },
      h('thead', {}, h('tr', {}, header('name', 'Campanha'), h('th', { scope: 'col' }, 'Status'), h('th', { scope: 'col' }, 'Tipo de resultado'),
        header('spend', 'Investimento', true), header('results', 'Resultados', true), header('cost_per_result', 'Custo por resultado', true),
        h('th', { scope: 'col' }, 'Atualização'), h('th', { scope: 'col' }, h('span', { class: 'sr-only' }, 'Ações')))),
      h('tbody', {}, visible.map((item) => campaignRow(item, data)))))];
  }

  function drawSections() {
    const panelRange = rangeOf(store.period);
    sections.replaceChildren(...selectedAccounts().map((account) => {
      const state = entry(account.id);
      const range = state.data?.period;
      const otherDates = range && (range.since !== panelRange.since || range.until !== panelRange.until);
      const spend = state.data?.has_metrics ? state.data.campaigns.reduce((total, item) => total + (item.spend ?? 0), 0) : null;
      return h('section', { class: `panel panel-flush account ${state.loading ? 'is-loading' : ''}`, 'aria-busy': String(state.loading) },
        h('header', { class: 'account-head' },
          h('div', {}, h('h2', {}, account.name),
            h('p', { class: 'account-meta' }, h('span', {}, account.meta_id), account.status !== 'connected' && statusTag(account.status),
              otherDates && h('span', {}, `Datas no fuso da conta: ${formatRange(range.since, range.until)}`))),
          h('div', { class: 'account-side' },
            spend !== null && h('p', { class: 'account-spend' }, h('strong', {}, money(spend, account.currency)), h('span', {}, plural(state.data.campaigns.length, 'campanha ativa', 'campanhas ativas'))),
            h('button', { type: 'button', class: 'icon-button', disabled: state.loading, 'aria-label': `Atualizar ${account.name}`, title: 'Atualizar esta conta', onclick: () => load({ ids: [account.id], refresh: true }) }, icon('refresh')))),
        sectionBody(state));
    }));
  }

  function draw() {
    drawStatus();
    drawKpis();
    drawLevels();
    drawSections();
  }

  const closePopovers = (event) => {
    for (const details of toolbar.querySelectorAll('details[open]')) if (!details.contains(event.target)) details.open = false;
  };
  document.addEventListener('click', closePopovers);
  // Atualização automática leve: só com a aba visível e respeitando o cache do servidor.
  const timer = setInterval(() => { if (!document.hidden && !document.querySelector('dialog[open]')) load(); }, AUTO_REFRESH_MS);

  store.dashboards.clear();
  drawToolbar();
  load();
  return () => {
    controller.abort();
    clearInterval(timer);
    document.removeEventListener('click', closePopovers);
  };
}
