/** Regras puras da ordenação de métricas. */
export function move(list, id, target) {
  const index = list.indexOf(id);
  const position = Math.max(0, Math.min(list.length - 1, target));
  if (index < 0 || index === position) return list;
  const next = list.filter((item) => item !== id);
  next.splice(position, 0, id);
  return next;
}

/** Ordem padrão sem mudar a seleção: primeiro as métricas padrão, depois as demais na ordem do catálogo. */
export function defaultOrder(selected, defaults, catalogIds) {
  const order = [...defaults, ...catalogIds.filter((id) => !defaults.includes(id))];
  return [...selected].sort((a, b) => order.indexOf(a) - order.indexOf(b));
}

export const sameList = (a, b) => a.length === b.length && a.every((item, index) => item === b[index]);
