const timezone = globalThis.document?.body.dataset.timezone ?? 'America/Sao_Paulo';
const integer = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
const decimal = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
const plainMoney = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dateTime = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: timezone });
const shortDateTime = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: timezone });
const moneyFormats = new Map();

export function money(value, currency = 'BRL') {
  if (value === null || value === undefined) return '–';
  if (!moneyFormats.has(currency)) moneyFormats.set(currency, new Intl.NumberFormat('pt-BR', { style: 'currency', currency }));
  return moneyFormats.get(currency).format(value);
}

export const number = (value) => (value === null || value === undefined ? '–' : Number.isInteger(value) ? integer.format(value) : decimal.format(value));
export const plain = (value) => plainMoney.format(value);
export const percent = (value) => `${plainMoney.format(value)}%`;
/** Valor para campos de formulário: 1.234,56 */
export const moneyInput = (value) => plainMoney.format(value);
export const formatDateTime = (iso) => (iso ? dateTime.format(new Date(iso)) : '–');
export const formatShortDateTime = (iso) => (iso ? shortDateTime.format(new Date(iso)).replace(',', '') : '–');

/** Datas de calendário são tratadas como texto, sem conversão de fuso. */
export function formatDate(ymd) {
  const [year, month, day] = ymd.split('-');
  return `${day}/${month}/${year}`;
}

export const formatRange = (since, until) => (since === until ? formatDate(since) : `${formatDate(since)} a ${formatDate(until)}`);
export const plural = (count, one, many) => `${integer.format(count)} ${count === 1 ? one : many}`;
export const panelTimezone = timezone;
