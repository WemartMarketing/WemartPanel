import { panelTimezone } from './format.js';

export const PRESETS = [
  ['today', 'Hoje'],
  ['yesterday', 'Ontem'],
  ['last_7d', 'Últimos 7 dias'],
  ['last_30d', 'Últimos 30 dias'],
  ['this_month', 'Este mês'],
  ['last_month', 'Mês anterior'],
];

const ymd = (date) => date.toISOString().slice(0, 10);

export function todayInPanel(now = new Date()) {
  return new Intl.DateTimeFormat('en-CA', { timeZone: panelTimezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/**
 * Datas exibidas para o período. O servidor refaz este cálculo no fuso de cada conta;
 * aqui a aritmética usa UTC para não deslocar dias.
 */
export function rangeOf(period, today = todayInPanel()) {
  if (period.preset === 'custom') return { since: period.since, until: period.until };
  const shift = (days) => {
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return ymd(date);
  };
  const [year, month] = today.split('-').map(Number);
  switch (period.preset) {
    case 'today': return { since: today, until: today };
    case 'yesterday': return { since: shift(-1), until: shift(-1) };
    case 'last_30d': return { since: shift(-30), until: shift(-1) };
    case 'this_month': return { since: `${today.slice(0, 7)}-01`, until: today };
    case 'last_month': return { since: ymd(new Date(Date.UTC(year, month - 2, 1))), until: ymd(new Date(Date.UTC(year, month - 1, 0))) };
    default: return { since: shift(-7), until: shift(-1) };
  }
}

export const periodLabel = (period) => PRESETS.find(([key]) => key === period.preset)?.[1] ?? 'Período personalizado';
