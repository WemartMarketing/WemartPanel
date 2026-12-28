// Exibição das métricas. Quais existem, a ordem e as unidades vêm do catálogo do servidor.
import { formatDate, money, number, percent, plain } from './format.js';

export const isNumeric = (metric) => metric.unit !== 'text' && metric.unit !== 'date';
const EMPTY = { text: 'N/A', muted: true };

const FORMATS = {
  money: (value, currency) => money(value, currency),
  percent: (value) => percent(value),
  number: (value) => number(value),
  decimal: (value) => plain(value),
  multiplier: (value) => `${plain(value)}x`,
  date: (value) => formatDate(value),
  text: (value) => value,
};

export const metricValue = (campaign, id) => campaign.metrics[id] ?? null;

/**
 * Texto de uma métrica. "N/A" é ausência de dado; zero só aparece quando a Meta informou zero.
 * @returns {{text: string, muted?: boolean, note?: string}}
 */
export function describeMetric(metric, campaign, currency) {
  const value = metricValue(campaign, metric.id);
  const note = campaign.metric_notes[metric.id];
  if (metric.source.startsWith('campaign:')) {
    return value === null ? { ...EMPTY, note } : { text: FORMATS[metric.unit](value, currency), note };
  }
  if (!campaign.metrics_known) return { text: '–', muted: true };
  if (metric.id === 'spend' && !campaign.has_delivery) return { text: 'Sem veiculação', muted: true };
  if (metric.id === 'results') {
    if (!campaign.result_type) return { ...EMPTY, note: campaign.result_ambiguous ? 'Vários tipos: escolha em Configurar' : 'Tipo não identificado' };
    if (!campaign.has_delivery || value === 0) return { text: 'Sem resultados', muted: true, note };
  }
  return value === null ? { ...EMPTY } : { text: FORMATS[metric.unit](value, currency), note };
}

export const metricHelp = (metric) => [metric.description, metric.limitation].filter(Boolean).join(' ');
