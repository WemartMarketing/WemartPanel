// node --test tests/js/kpis.test.mjs   (só desenvolvimento; Node não é usado em produção)
import assert from 'node:assert/strict';
import test from 'node:test';
import { formatRange, money, moneyInput } from '../../assets/js/format.js';
import { describeMetric } from '../../assets/js/metrics.js';
import { defaultOrder, move } from '../../assets/js/ordering.js';
import { summarize } from '../../assets/js/kpis.js';
import { rangeOf } from '../../assets/js/period.js';

const lead = { key: 'lead', label: 'Leads', per_mille: false };
const reach = { key: 'reach', label: 'Alcance', per_mille: true };
const account = (currency, campaigns) => ({ account: { currency }, has_campaign_data: true, campaigns });

test('custo médio é ponderado e separado por tipo e moeda', () => {
  const { spend, groups, activeCampaigns, untyped } = summarize([
    account('BRL', [
      { spend: 100, results: 10, result_type: lead },
      { spend: 300, results: 10, result_type: lead },
      { spend: 50, results: 0, result_type: lead },
      { spend: 20, results: 10000, result_type: reach },
      { spend: 30, results: null, result_type: null },
      { spend: null, results: null, result_type: lead },
    ]),
    account('USD', [{ spend: 40, results: 4, result_type: lead }]),
  ]);
  assert.deepEqual(spend, [{ currency: 'BRL', total: 500 }, { currency: 'USD', total: 40 }]);
  assert.equal(groups.find(({ id }) => id === 'lead|BRL').cost, 22.5);
  assert.equal(groups.find(({ id }) => id === 'reach|BRL').cost, 2);
  assert.equal(groups.find(({ id }) => id === 'lead|USD').cost, 10);
  assert.deepEqual([activeCampaigns, untyped], [7, 1]);
});

test('sem resultados não há custo infinito', () => {
  assert.equal(summarize([account('BRL', [{ spend: 10, results: 0, result_type: lead }])]).groups[0].cost, null);
  assert.deepEqual(summarize([]).groups, []);
});

test('períodos exibidos', () => {
  const range = (preset, today) => Object.values(rangeOf({ preset }, today));
  assert.deepEqual(range('last_7d', '2026-03-01'), ['2026-02-22', '2026-02-28']);
  assert.deepEqual(range('last_30d', '2026-03-01'), ['2026-01-30', '2026-02-28']);
  assert.deepEqual(range('this_month', '2026-03-01'), ['2026-03-01', '2026-03-01']);
  assert.deepEqual(range('last_month', '2026-01-15'), ['2025-12-01', '2025-12-31']);
  assert.deepEqual(range('yesterday', '2026-01-01'), ['2025-12-31', '2025-12-31']);
});

test('formatos brasileiros', () => {
  assert.equal(money(1234.56).replace(/\u00a0/g, ' '), 'R$ 1.234,56');
  assert.equal(moneyInput(1234.5), '1.234,50');
  assert.equal(formatRange('2026-12-01', '2026-12-10'), '01/12/2026 a 10/12/2026');
});

test('ordenação das métricas', () => {
  assert.deepEqual(move(['a', 'b', 'c'], 'c', 0), ['c', 'a', 'b']);
  assert.deepEqual(move(['a', 'b', 'c'], 'a', 1), ['b', 'a', 'c']);
  assert.deepEqual(move(['a', 'b'], 'a', -1), ['a', 'b']);
  assert.deepEqual(defaultOrder(['x', 'b', 'y', 'a'], ['a', 'b', 'c'], ['a', 'b', 'c', 'y', 'x']), ['a', 'b', 'y', 'x']);
});

test('ausência de dado é diferente de zero', () => {
  const campaign = { metrics: { spend: 0, ctr: 1.234, cpm: 12.5 }, metric_notes: {}, metrics_known: true, has_delivery: true };
  const text = (id, unit, change = {}) => describeMetric({ id, unit, source: 'field:x' }, { ...campaign, ...change }, 'BRL').text.replace(/\u00a0/g, ' ');
  assert.equal(text('spend', 'money'), 'R$ 0,00');
  assert.equal(text('cpm', 'money'), 'R$ 12,50');
  assert.equal(text('ctr', 'percent'), '1,23%');
  assert.equal(text('cpc', 'money'), 'N/A');
  assert.equal(text('cpm', 'money', { metrics: {}, metrics_known: false }), '–');
  assert.equal(text('results', 'number', { metrics: { results: 0 }, result_type: lead }), 'Sem resultados');
});
