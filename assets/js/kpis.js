/**
 * Consolida as contas carregadas. O custo médio é investimento ÷ resultados do MESMO tipo
 * (e da mesma moeda), nunca a média dos custos das campanhas. As inativas entram quando exibidas.
 */
export function summarize(accounts) {
  const spend = new Map();
  const groups = new Map();
  let activeCampaigns = 0;
  let untyped = 0;

  for (const { account, campaigns, inactive_campaigns: inactive, has_campaign_data: hasCampaigns } of accounts) {
    if (!hasCampaigns) continue;
    activeCampaigns += campaigns.length;
    for (const campaign of [...campaigns, ...(inactive ?? [])]) {
      if (campaign.spend === null) continue;
      spend.set(account.currency, (spend.get(account.currency) ?? 0) + campaign.spend);
      if (!campaign.result_type || campaign.results === null) {
        untyped += 1;
        continue;
      }
      const id = `${campaign.result_type.key}|${account.currency}`;
      const group = groups.get(id) ?? { id, ...campaign.result_type, currency: account.currency, spend: 0, results: 0, campaigns: 0 };
      group.spend += campaign.spend;
      group.results += campaign.results;
      group.campaigns += 1;
      groups.set(id, group);
    }
  }

  const list = [...groups.values()].map((group) => ({
    ...group,
    cost: group.results > 0 ? (group.spend / group.results) * (group.per_mille ? 1000 : 1) : null,
  }));
  list.sort((a, b) => b.spend - a.spend || b.results - a.results);
  const currencies = [...spend].map(([currency, total]) => ({ currency, total }));
  currencies.sort((a, b) => (b.currency === 'BRL') - (a.currency === 'BRL') || b.total - a.total);
  return { spend: currencies, groups: list, activeCampaigns, untyped };
}

export const LEVELS = [
  ['blue', 'Custo baixo'],
  ['green', 'Na média para baixo'],
  ['yellow', 'Na média para alto'],
  ['red', 'Custo alto'],
  ['none', 'Sem dados suficientes'],
];
export const levelLabel = (key) => (key === 'none' ? 'Sem dados suficientes para classificar' : LEVELS.find(([level]) => level === key)[1]);
