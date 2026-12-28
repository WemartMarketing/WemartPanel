export class ApiError extends Error {
  constructor({ message, code, fields }) {
    super(message);
    this.code = code;
    this.fields = fields ?? {};
  }
}

async function request(action, { query = {}, body, signal } = {}) {
  const params = new URLSearchParams({ action, ...query });
  let response;
  try {
    response = await fetch(`api.php?${params}`, {
      method: body ? 'POST' : 'GET',
      headers: { 'X-Wemart-Request': '1', ...(body && { 'Content-Type': 'application/json' }) },
      body: body && JSON.stringify(body),
      signal,
    });
  } catch (error) {
    if (error.name === 'AbortError') throw error;
    throw new ApiError({ message: 'Sem comunicação com o servidor do painel. Confira sua conexão.', code: 'network' });
  }
  const payload = await response.json().catch(() => null);
  if (!payload?.ok) {
    throw new ApiError(payload?.error ?? { message: 'O servidor do painel não respondeu como esperado. Tente novamente.', code: 'internal' });
  }
  return payload.data;
}

export const api = {
  accounts: () => request('accounts.list'),
  accountLog: (id) => request('accounts.log', { query: { id } }),
  createAccount: (data) => request('accounts.create', { body: data }),
  updateAccount: (data) => request('accounts.update', { body: data }),
  checkAccount: (id) => request('accounts.check', { body: { id } }),
  deleteAccount: (id) => request('accounts.delete', { body: { id } }),
  dashboard: (id, period, { refresh, inactive, signal }) => request('dashboard.load', { query: { id, ...period, ...(refresh && { refresh: '1' }), ...(inactive && { inactive: '1' }) }, signal }),
  classification: () => request('classification.get'),
  saveClassification: (limits) => request('classification.save', { body: limits }),
  panel: () => request('panel.get'),
  savePanel: (metrics) => request('panel.save', { body: { metrics } }),
  saveCampaign: (data) => request('campaign.save', { body: data }),
};
