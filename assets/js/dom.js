// Criação segura de elementos: textos nunca passam por innerHTML.
const SVG = 'http://www.w3.org/2000/svg';

const ICONS = {
  calendar: 'M4 6.5h12M6.5 3v2.5M13.5 3v2.5M5 4.5h10a1 1 0 0 1 1 1V15a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5.5a1 1 0 0 1 1-1z',
  refresh: 'M16 5v3.5h-3.5M4 15v-3.5h3.5M15.4 8.5A6 6 0 0 0 5 6.6M4.6 11.5A6 6 0 0 0 15 13.4',
  sliders: 'M4 6h7M15 6h1M4 14h1M9 14h7M13 4.2v3.6M7 12.2v3.6',
  chevron: 'M6 8l4 4 4-4',
  search: 'M9 14.5a5.5 5.5 0 1 0 0-11 5.5 5.5 0 0 0 0 11zM13 13l3.5 3.5',
  plus: 'M10 4.5v11M4.5 10h11',
  up: 'M6 12l4-4 4 4',
  grip: 'M7.5 5h.01M12.5 5h.01M7.5 10h.01M12.5 10h.01M7.5 15h.01M12.5 15h.01',
  columns: 'M3.5 4.5h13v11h-13zM8 4.5v11M12.5 4.5v11',
  close: 'M5.5 5.5l9 9M14.5 5.5l-9 9',
  accounts: 'M4 16V6.5L10 4l6 2.5V16M3 16h14M8 16v-4h4v4M7.5 8.5h.01M12.5 8.5h.01',
};

export function h(tag, props = {}, ...children) {
  const element = document.createElement(tag);
  for (const [name, value] of Object.entries(props)) {
    if (value === null || value === undefined || value === false) continue;
    if (name === 'class') element.className = value;
    else if (name.startsWith('on')) element.addEventListener(name.slice(2), value);
    else if (name in element && typeof value !== 'string') element[name] = value;
    else element.setAttribute(name, value === true ? '' : value);
  }
  element.append(...children.flat(Infinity).filter((child) => child !== null && child !== undefined && child !== false));
  return element;
}

export function icon(name) {
  const svg = document.createElementNS(SVG, 'svg');
  svg.setAttribute('viewBox', '0 0 20 20');
  svg.setAttribute('class', 'icon');
  svg.setAttribute('aria-hidden', 'true');
  const path = document.createElementNS(SVG, 'path');
  path.setAttribute('d', ICONS[name]);
  svg.append(path);
  return svg;
}

export function toast(message, type = 'success') {
  const item = h('div', { class: `toast toast-${type}` }, message);
  document.getElementById('avisos').append(item);
  setTimeout(() => item.remove(), type === 'error' ? 8000 : 4500);
}

/** Abre um <dialog> modal; o foco volta ao elemento de origem ao fechar. */
export function openDialog(title, buildContent) {
  const dialog = h('dialog', { class: 'dialog', 'aria-labelledby': 'dialog-title' });
  const close = () => dialog.close();
  dialog.append(
    h('div', { class: 'dialog-head' },
      h('h2', { id: 'dialog-title' }, title),
      h('button', { type: 'button', class: 'icon-button', 'aria-label': 'Fechar', onclick: close }, icon('close'))),
    buildContent(close),
  );
  dialog.addEventListener('close', () => dialog.remove());
  document.body.append(dialog);
  dialog.showModal();
  dialog.querySelector('[autofocus], input, select')?.focus();
  return dialog;
}

export function confirmDialog({ title, message, confirmLabel, danger = false }) {
  return new Promise((resolve) => {
    let accepted = false;
    const dialog = openDialog(title, (close) => h('div', {},
      h('p', { class: 'dialog-text' }, message),
      h('div', { class: 'form-actions' },
        h('button', { type: 'button', class: 'button', autofocus: true, onclick: close }, 'Cancelar'),
        h('button', {
          type: 'button',
          class: `button ${danger ? 'button-danger' : 'button-primary'}`,
          onclick: () => { accepted = true; close(); },
        }, confirmLabel))));
    dialog.addEventListener('close', () => resolve(accepted));
  });
}

export function field({ label, name, hint, ...input }) {
  const describedBy = `${name}-ajuda`;
  return h('div', { class: 'field', 'data-field': name },
    h('label', { for: name }, label),
    h('input', { id: name, name, 'aria-describedby': describedBy, ...input }),
    h('p', { class: 'field-hint', id: describedBy, 'data-hint': hint ?? '' }, hint ?? ''));
}

/** Mostra os erros do servidor junto de cada campo e foca o primeiro. */
export function showFieldErrors(form, fields = {}) {
  let first = null;
  for (const wrapper of form.querySelectorAll('[data-field]')) {
    const message = fields[wrapper.dataset.field];
    const hint = wrapper.querySelector('.field-hint');
    const input = wrapper.querySelector('input, select');
    wrapper.classList.toggle('has-error', Boolean(message));
    if (hint) hint.textContent = message ?? hint.dataset.hint;
    input?.setAttribute('aria-invalid', message ? 'true' : 'false');
    if (message && !first) first = input;
  }
  first?.focus();
}

/** Desativa o botão e troca o texto durante uma operação. */
export async function busy(button, label, task) {
  const content = [...button.childNodes];
  button.disabled = true;
  button.replaceChildren(label);
  try {
    return await task();
  } finally {
    button.disabled = false;
    button.replaceChildren(...content);
  }
}
