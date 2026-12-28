import { api } from '../api.js';
import { busy, h, icon, toast } from '../dom.js';
import { describeMetric, isNumeric, metricHelp } from '../metrics.js';
import { defaultOrder, move, sameList } from '../ordering.js';
import { store } from '../store.js';

/** Campanha real já carregada no painel, com mais dados preenchidos, para a prévia. */
function sampleCampaign() {
  const options = [...store.dashboards.values()].flatMap(({ data }) => (data?.has_metrics
    ? [...data.campaigns, ...(data.inactive_campaigns ?? [])].map((campaign) => ({ campaign, currency: data.account.currency })) : []));
  options.sort((a, b) => Object.keys(b.campaign.metrics).length - Object.keys(a.campaign.metrics).length);
  return options[0] ?? null;
}

export async function renderCustomize(content) {
  const { catalog, selected, defaults } = await api.panel();
  const metrics = new Map(catalog.map((metric) => [metric.id, metric]));
  const sample = sampleCampaign();
  let saved = selected;
  let draft = [...selected];
  let term = '';

  const list = h('ol', { class: 'order-list' });
  const catalogBox = h('div', { class: 'catalog' });
  const preview = h('div', { class: 'table-wrap', tabindex: '0', role: 'region', 'aria-label': 'Prévia das colunas' });
  const status = h('p', { class: 'muted' });
  const announce = h('p', { class: 'sr-only', 'aria-live': 'polite' });
  const save = h('button', { type: 'button', class: 'button button-primary', onclick: submit }, 'Salvar');
  const discard = h('button', { type: 'button', class: 'button', onclick: () => change([...saved]) }, 'Descartar alterações');

  function change(next) {
    draft = next;
    draw();
  }

  // Arrastar funciona com mouse e toque (Pointer Events), sem bibliotecas.
  function startDrag(event, id) {
    if (event.button !== 0) return;
    event.preventDefault();
    const { pointerId } = event;
    const item = event.currentTarget.closest('li');
    item.classList.add('is-dragging');
    // Os eventos ficam no documento: mover o item no DOM encerraria uma captura feita nele.
    const onMove = ({ clientY, pointerId: current }) => {
      if (current !== pointerId) return;
      const siblings = [...list.children].filter((other) => other !== item);
      const next = siblings.find((other) => {
        const box = other.getBoundingClientRect();
        return clientY < box.top + box.height / 2;
      }) ?? null;
      if (item.nextElementSibling !== next) list.insertBefore(item, next);
    };
    const finish = ({ pointerId: current }) => {
      if (current !== pointerId) return;
      document.removeEventListener('pointermove', onMove);
      document.removeEventListener('pointerup', finish);
      document.removeEventListener('pointercancel', finish);
      change([...list.children].map((element) => element.dataset.id));
      announce.textContent = `${metrics.get(id).label}: posição ${draft.indexOf(id) + 1} de ${draft.length}`;
    };
    document.addEventListener('pointermove', onMove);
    document.addEventListener('pointerup', finish);
    document.addEventListener('pointercancel', finish);
  }

  function shift(id, step) {
    change(move(draft, id, draft.indexOf(id) + step));
    announce.textContent = `${metrics.get(id).label}: posição ${draft.indexOf(id) + 1} de ${draft.length}`;
    const item = list.querySelector(`[data-id="${CSS.escape(id)}"]`);
    (item.querySelector(`[data-step="${step}"]:not(:disabled)`) ?? item.querySelector('[data-step]:not(:disabled)'))?.focus();
  }

  function toggle(id, on) {
    change(on ? [...draft, id] : draft.filter((item) => item !== id));
  }

  function drawList() {
    const step = (id, amount, name, label, disabled) => h('button', {
      type: 'button', class: 'icon-button', 'data-step': String(amount), disabled, 'aria-label': `Mover ${label} para ${amount < 0 ? 'cima' : 'baixo'}`, onclick: () => shift(id, amount),
    }, icon(name));
    list.replaceChildren(...draft.map((id, index) => {
      const { label } = metrics.get(id);
      return h('li', { 'data-id': id },
        h('span', { class: 'drag-handle', title: 'Arraste para reordenar', 'aria-hidden': 'true', onpointerdown: (event) => startDrag(event, id) }, icon('grip')),
        h('span', { class: 'order-name' }, label),
        step(id, -1, 'up', label, index === 0),
        step(id, 1, 'chevron', label, index === draft.length - 1),
        h('button', { type: 'button', class: 'icon-button', disabled: draft.length === 1, 'aria-label': `Remover ${label}`, title: 'Remover', onclick: () => toggle(id, false) }, icon('close')));
    }));
  }

  function drawCatalog() {
    const matches = catalog.filter((metric) => `${metric.label} ${metric.description}`.toLocaleLowerCase('pt-BR').includes(term));
    const groups = Map.groupBy ? Map.groupBy(matches, ({ group }) => group) : matches.reduce((map, metric) => map.set(metric.group, [...(map.get(metric.group) ?? []), metric]), new Map());
    catalogBox.replaceChildren(...(matches.length === 0 ? [h('p', { class: 'muted' }, 'Nenhuma métrica encontrada.')] : [...groups].map(([group, items]) => h('fieldset', { class: 'catalog-group' },
      h('legend', {}, group),
      items.map((metric) => {
        const on = draft.includes(metric.id);
        return h('label', { class: 'catalog-item' },
          h('input', { type: 'checkbox', value: metric.id, checked: on, disabled: on && draft.length === 1, onchange: (event) => { toggle(metric.id, event.target.checked); catalogBox.querySelector(`input[value="${CSS.escape(metric.id)}"]`)?.focus({ preventScroll: true }); } }),
          h('span', {}, h('strong', {}, metric.label), h('span', { class: 'sub' }, metricHelp(metric))));
      })))));
  }

  function drawPreview() {
    const columns = draft.map((id) => metrics.get(id));
    const table = h('table', { class: 'table table-campaigns' },
      h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'Campanha'), columns.map((metric) => h('th', { scope: 'col', class: isNumeric(metric) ? 'num' : '' }, metric.label)))),
      h('tbody', {}, h('tr', {},
        h('td', { class: 'cell-main' }, h('div', { class: 'campaign' }, h('span', { class: `dot dot-${sample?.campaign.classification ?? 'none'}` }), sample?.campaign.name ?? 'Nome da campanha')),
        columns.map((metric) => {
          const cell = sample ? describeMetric(metric, sample.campaign, sample.currency) : { text: '–', muted: true };
          return h('td', { class: isNumeric(metric) ? 'num' : '', 'data-label': metric.label }, h('span', { class: cell.muted ? 'muted' : '' }, cell.text), cell.note && h('span', { class: 'sub' }, cell.note));
        }))));
    table.style.setProperty('--columns', String(columns.length));
    preview.replaceChildren(table);
  }

  function draw() {
    const changed = !sameList(draft, saved);
    save.disabled = !changed;
    discard.disabled = !changed;
    status.textContent = changed ? 'Há alterações que ainda não foram salvas.' : `${draft.length} ${draft.length === 1 ? 'métrica em exibição' : 'métricas em exibição'}.`;
    drawList();
    drawCatalog();
    drawPreview();
  }

  async function submit() {
    try {
      const columns = await busy(save, 'Salvando…', () => api.savePanel(draft));
      store.columns = columns;
      saved = [...draft];
      draw();
      toast('Personalização salva.');
    } catch (error) {
      toast(error.message, 'error');
    }
  }

  content.replaceChildren(
    h('div', { class: 'page-head' },
      h('div', {}, h('a', { class: 'back', href: '#painel' }, 'Voltar ao painel'), h('h1', {}, 'Personalizar painel'),
        h('p', { class: 'muted' }, 'Escolha as métricas das campanhas e a ordem em que aparecem, em todas as contas.'))),
    h('section', { class: 'panel panel-flush' },
      h('div', { class: 'account-head' }, h('div', {}, h('h2', {}, 'Prévia'),
        h('p', { class: 'account-meta' }, sample ? 'Com uma campanha carregada no painel.' : 'Os valores aparecem depois que o painel carrega uma campanha.'))),
      preview),
    h('div', { class: 'customize' },
      h('section', { class: 'panel' }, h('h2', {}, 'Em exibição'), announce, list,
        h('div', { class: 'restore' },
          h('button', { type: 'button', class: 'button button-small', onclick: () => change(defaultOrder(draft, defaults, catalog.map(({ id }) => id))) }, 'Restaurar ordem padrão'),
          h('button', { type: 'button', class: 'button button-small', onclick: () => change([...defaults]) }, 'Restaurar seleção padrão'))),
      h('section', { class: 'panel' }, h('h2', {}, 'Métricas disponíveis'),
        h('div', { class: 'search' }, icon('search'), h('input', { type: 'search', placeholder: 'Buscar métrica', 'aria-label': 'Buscar métrica', oninput: (event) => { term = event.target.value.trim().toLocaleLowerCase('pt-BR'); drawCatalog(); } })),
        catalogBox)),
    h('div', { class: 'savebar' }, status, h('div', { class: 'actions' }, discard, save)),
  );
  draw();
  const warn = (event) => { if (!sameList(draft, saved)) event.preventDefault(); };
  addEventListener('beforeunload', warn);
  return () => removeEventListener('beforeunload', warn);
}
