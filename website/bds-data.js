/* Bedrock data explorer: browse the BDS snapshots that tools/fetch-data wrote, as published under data/bds/.
   Every value from a data file is written with textContent; nothing from a file is parsed as HTML. */
(() => {
  'use strict';
  const nf = new Intl.NumberFormat('en');
  const size = b => b < 1024 ? `${b} B` : b < 1048576 ? `${(b / 1024).toFixed(b < 10240 ? 1 : 0)} KB` : `${(b / 1048576).toFixed(1)} MB`;
  const CHUNK = 200, TEXT_LIMIT = 400000, HEX_LIMIT = 4096, LIST_LIMIT = 300;
  const KINDS = {
    items: { one: 'item', many: 'items' }, blocks: { one: 'block', many: 'blocks' }, entities: { one: 'entity', many: 'entities' },
    packets: { one: 'packet', many: 'packets' }, files: { one: 'file', many: 'snapshot files' },
  };

  /** Rows of one kind from explorer.json, in one shape for the list and the viewer. */
  function rows(data, kind) {
    const sizes = data.sizes || {};
    switch (kind) {
      case 'items': return data.items.map(([id, rid, version, cb, file, comps]) => ({
        kind, id, file, comps, record: { name: id, runtime_id: rid, version, component_based: !!cb },
        chips: [`runtime ID ${rid}`, `version ${version}`, cb ? 'component-based' : 'not component-based'], sizes: sizes[file],
      }));
      case 'blocks': return data.blocks.map(([id, file, comps]) => ({ kind, id, file, comps, chips: ['data-driven block'], sizes: sizes[file] }));
      case 'entities': return data.entities.map(([id, rid, egg, summon, bid, file]) => ({
        kind, id, file, comps: file ? 'properties' : '', record: { id, rid, hasspawnegg: egg, summonable: summon, bid },
        chips: [rid == null ? null : `rid ${rid}`, egg ? 'spawn egg' : null, summon ? 'summonable' : null, file ? 'has properties' : null].filter(Boolean), sizes: sizes[file],
      }));
      case 'packets': return data.packets.map(([id, bytes, counts, description]) => ({ kind, id, path: `json/packets/${id}.json`, bytes, comps: counts, description, chips: [size(bytes), counts].filter(Boolean) }));
      case 'files': return data.documents.map(([id, path, bytes, description]) => ({ kind, id, path, bytes, comps: path, description, chips: [path, size(bytes)] }));
      default: return [];
    }
  }

  /** Rows that contain every word of the filter in their name, components or chips. */
  function filterRows(list, query, withData) {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    return list.filter(row => (!withData || row.kind !== 'items' || row.file) &&
      words.every(word => `${row.id} ${row.comps || ''} ${row.chips.join(' ')}`.toLowerCase().includes(word)));
  }

  /** The first bytes of a file as offset, hex and ASCII columns. */
  function hexdump(bytes, limit = HEX_LIMIT) {
    const lines = [];
    for (let at = 0; at < Math.min(bytes.length, limit); at += 16) {
      const chunk = [...bytes.subarray(at, Math.min(at + 16, bytes.length, limit))];
      const hex = chunk.map(b => b.toString(16).padStart(2, '0')).join(' ').padEnd(47, ' ');
      lines.push(`${at.toString(16).padStart(8, '0')}  ${hex}  |${chunk.map(b => b >= 32 && b < 127 ? String.fromCharCode(b) : '.').join('')}|`);
    }
    return lines.join('\n');
  }

  /** Splits an annotated SNBT line into its value and its "// Type" comment. */
  function snbtParts(line) {
    if (/^\s*\/\//.test(line)) return ['', line];
    const match = /^(.*?)( \/\/ [A-Za-z]+(?:<[A-Za-z]+>)?)$/.exec(line);
    return match ? [match[1], match[2]] : [line, ''];
  }

  /** A short label for a collapsed object: its name, ID or first few scalar values. */
  function preview(value) {
    if (Array.isArray(value)) {
      if (value.length && value.length <= 8 && value.every(v => v === null || typeof v !== 'object')) return JSON.stringify(value).slice(0, 90);
      return '';
    }
    for (const key of ['name', 'Name', 'id', 'RecipeID', 'Identifier', 'identifier', 'type']) if (typeof value[key] === 'string' && value[key]) return value[key];
    const scalars = Object.entries(value).filter(([, v]) => v === null || typeof v !== 'object');
    if (scalars.length && scalars.length === Object.keys(value).length && scalars.length <= 4) return scalars.map(([k, v]) => `${k}: ${JSON.stringify(v)}`).join(', ').slice(0, 90);
    return '';
  }

  if (typeof module === 'object' && module.exports) { module.exports = { rows, filterRows, hexdump, snbtParts, preview, size }; return; }
  const root = document.querySelector('[data-bds-explorer]');
  if (!root) return;

  const $ = s => root.querySelector(s);
  const el = (tag, attrs = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
      if (value == null || value === false) continue;
      if (key === 'class') node.className = value; else if (key === 'text') node.textContent = value; else node.setAttribute(key, value === true ? '' : value);
    }
    node.append(...children.filter(c => c != null && c !== ''));
    return node;
  };
  const BASE = root.dataset.base;
  const select = $('[data-bds-version]'), filterInput = $('[data-bds-filter]'), withDataBox = $('[data-bds-with-data]');
  const list = $('[data-bds-list]'), more = $('[data-bds-more]'), status = $('[data-bds-status]'), viewer = $('[data-bds-viewer]');
  const state = { label: select.value, data: null, kind: 'items', id: null, form: null, chosenForm: null, showAll: false, rows: [] };
  const indexes = new Map(), files = new Map();
  let loadToken = 0;

  const fileUrl = (label, path) => `${BASE}${encodeURIComponent(label)}/${path.split('/').map(encodeURIComponent).join('/')}`;
  async function getIndex(label) {
    if (!indexes.has(label)) indexes.set(label, fetch(fileUrl(label, 'explorer.json')).then(r => { if (!r.ok) throw Error(`HTTP ${r.status}`); return r.json(); }));
    try { return await indexes.get(label); } catch (error) { indexes.delete(label); throw error; }
  }
  async function getFile(url, binary) {
    const key = (binary ? 'bin:' : 'text:') + url;
    if (!files.has(key)) {
      if (files.size > 12) files.delete(files.keys().next().value);
      files.set(key, fetch(url).then(r => { if (!r.ok) throw Error(`HTTP ${r.status}`); return binary ? r.arrayBuffer() : r.text(); }));
    }
    try { return await files.get(key); } catch (error) { files.delete(key); throw error; }
  }

  function writeUrl() {
    const query = new URLSearchParams({ v: state.label, kind: state.kind });
    if (state.id) query.set('id', state.id);
    if (state.id && state.form) query.set('form', state.form);
    history.replaceState(null, '', `${location.pathname}?${query}`);
  }

  function setKind(kind) {
    state.kind = KINDS[kind] ? kind : 'items';
    root.querySelectorAll('[data-kind]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.kind === state.kind)));
    withDataBox.closest('label').hidden = state.kind !== 'items';
    state.showAll = false;
  }

  function renderList() {
    const all = rows(state.data, state.kind);
    state.rows = filterRows(all, filterInput.value, withDataBox.checked);
    const shown = state.showAll ? state.rows : state.rows.slice(0, LIST_LIMIT);
    list.replaceChildren(...shown.map(row => {
      const [ns, name] = row.id.includes(':') ? [row.id.slice(0, row.id.indexOf(':') + 1), row.id.slice(row.id.indexOf(':') + 1)] : ['', row.id];
      const button = el('button', { type: 'button', 'data-id': row.id, 'aria-current': row.id === state.id ? 'true' : null },
        el('span', { class: 'bds-name' }, ns ? el('span', { class: 'bds-ns', text: ns }) : null, name),
        el('small', { text: listNote(row) }));
      return el('li', {}, button);
    }));
    more.hidden = state.showAll || state.rows.length <= LIST_LIMIT;
    more.textContent = `Show all ${nf.format(state.rows.length)}`;
    const k = KINDS[state.kind], query = filterInput.value.trim();
    status.textContent = `${nf.format(state.rows.length)} of ${nf.format(all.length)} ${k.many}` + (query ? ` match “${query}”` : '') +
      (state.kind === 'items' && withDataBox.checked ? ' with component data' : '') + ` · BDS ${state.data.version}`;
  }

  /** The second line of a list entry. */
  function listNote(row) {
    if (row.kind === 'items' || row.kind === 'blocks') {
      if (!row.file) return 'no component data';
      const n = row.comps.split(' ').filter(c => c.startsWith('minecraft:')).length;
      return `${n} ${n === 1 ? 'component' : 'components'}`;
    }
    if (row.kind === 'entities') return row.chips.join(' · ');
    return size(row.bytes);
  }

  function counts() {
    for (const kind of Object.keys(KINDS)) {
      const target = root.querySelector(`[data-count="${kind}"]`);
      if (target) target.textContent = nf.format(rows(state.data, kind).length);
    }
  }

  // Tree view ----------------------------------------------------------------------------------------------
  function valueNode(value) {
    const type = value === null ? 'null' : typeof value;
    return el('span', { class: `bds-v bds-${type}`, text: type === 'string' ? JSON.stringify(value) : String(value) });
  }
  function treeNode(key, value, depth, openDepth) {
    if (value === null || typeof value !== 'object') {
      return el('div', { class: 'bds-leaf' }, key === null ? null : el('span', { class: 'bds-key', text: key }), key === null ? null : ': ', valueNode(value));
    }
    const length = Array.isArray(value) ? value.length : Object.keys(value).length;
    const details = el('details', { class: 'bds-branch' });
    const hint = preview(value);
    details.append(el('summary', {}, key === null ? null : el('span', { class: 'bds-key', text: key }), key === null ? null : ' ',
      el('span', { class: 'bds-count', text: Array.isArray(value) ? `[${nf.format(length)}]` : `{${nf.format(length)}}` }), hint ? el('span', { class: 'bds-hint', text: hint }) : null));
    let filled = false;
    details.fill = () => {
      if (filled) return; filled = true;
      const box = el('div', { class: 'bds-children' }); details.append(box);
      appendChildren(box, value, depth + 1, openDepth, 0);
    };
    details.addEventListener('toggle', () => { if (details.open) details.fill(); });
    if (depth < openDepth && length) { details.open = true; details.fill(); }
    return details;
  }
  function appendChildren(box, value, depth, openDepth, start) {
    const keys = Array.isArray(value) ? null : Object.keys(value);
    const length = keys ? keys.length : value.length;
    const end = Math.min(length, start + CHUNK);
    for (let i = start; i < end; i++) box.append(keys ? treeNode(keys[i], value[keys[i]], depth, openDepth) : treeNode(String(i), value[i], depth, openDepth));
    if (end < length) {
      const button = el('button', { type: 'button', class: 'bds-chunk', text: `Show ${nf.format(Math.min(CHUNK, length - end))} more (${nf.format(length - end)} left)` });
      button.addEventListener('click', () => { button.remove(); appendChildren(box, value, depth, openDepth, end); });
      box.append(button);
    }
  }
  function expandAll(container) {
    for (let guard = 0; guard < 64; guard++) {
      const closed = [...container.querySelectorAll('details.bds-branch:not([open])')];
      if (!closed.length) return;
      closed.forEach(d => { d.open = true; d.fill(); });
    }
  }

  function fillText(pre, text, highlight) {
    if (!highlight) { pre.textContent = text; return; }
    const fragment = document.createDocumentFragment();
    for (const line of text.split('\n')) {
      const [value, comment] = snbtParts(line);
      fragment.append(value);
      if (comment) fragment.append(el('span', { class: 'bds-type', text: comment }));
      fragment.append('\n');
    }
    pre.replaceChildren(fragment);
  }
  /** A file as text; long files show their first TEXT_LIMIT characters until asked for the rest. */
  function textBlock(text, highlight) {
    const pre = el('pre', { class: 'bds-text', tabindex: '0' });
    const cut = text.length > TEXT_LIMIT ? (text.lastIndexOf('\n', TEXT_LIMIT) + 1 || TEXT_LIMIT) : text.length;
    fillText(pre, text.slice(0, cut), highlight);
    if (cut === text.length) return pre;
    const button = el('button', { type: 'button', class: 'button secondary', text: `Show the whole file (${size(text.length)})` });
    const note = el('p', { class: 'bds-note' }, `Showing the first ${size(cut)} of ${size(text.length)}. `, button);
    button.addEventListener('click', () => { fillText(pre, text, highlight); note.remove(); });
    return el('div', {}, pre, note);
  }

  // Viewer -----------------------------------------------------------------------------------------------
  function formsFor(row) {
    const formats = state.data.formats || ['json'];
    if (row.path) return [['tree', 'Tree', row.path], ['json', 'JSON', row.path]];
    if (!row.file) return [['record', 'Index entry', null]];
    const out = [];
    const sizes = row.sizes || [];
    if (formats.includes('json') && sizes[0] !== 0) out.push(['tree', 'Tree', `json/${row.file}.json`], ['json', 'JSON', `json/${row.file}.json`]);
    if (formats.includes('snbt') && sizes[2] !== 0) out.push(['snbt', 'SNBT', `snbt/${row.file}.snbt`]);
    if (formats.includes('nbt') && sizes[1] !== 0) out.push(['nbt', 'NBT bytes', `nbt/${row.file}.nbt`]);
    if (row.record) out.push(['record', 'Index entry', null]);
    return out;
  }

  async function copy(text, button) {
    const old = button.textContent;
    try { await navigator.clipboard.writeText(text); button.textContent = 'Copied'; }
    catch { button.textContent = 'Copy unavailable'; }
    setTimeout(() => { button.textContent = old; }, 1600);
  }

  async function show(row, form) {
    const token = ++loadToken;
    state.id = row.id;
    list.querySelectorAll('button[data-id]').forEach(b => { if (b.dataset.id === row.id) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    const forms = formsFor(row);
    const current = forms.find(f => f[0] === form) || forms[0];
    state.form = current[0];
    writeUrl();
    const k = KINDS[row.kind];
    const head = el('header', { class: 'bds-viewer-head' },
      el('p', { class: 'eyebrow', text: `${k.one.toUpperCase()} · BDS ${state.data.version}` }),
      el('h2', { class: 'bds-title', text: row.id }),
      row.description ? el('p', { class: 'bds-description', text: row.description }) : null,
      el('div', { class: 'bds-chips' }, ...row.chips.map(chip => el('span', { text: chip }))));
    const tabs = el('div', { class: 'bds-forms', role: 'group', 'aria-label': 'Form' }, ...forms.map(([name, label]) => {
      const b = el('button', { type: 'button', 'aria-pressed': String(name === current[0]), text: label });
      b.addEventListener('click', () => { state.chosenForm = name; show(row, name); });
      return b;
    }));
    const actions = el('div', { class: 'bds-actions' });
    const downloads = forms.filter(([name, , path]) => path && name !== 'tree').map(([, , path]) => path);
    for (const path of [...new Set(downloads)]) {
      const bytes = row.path ? row.bytes : (row.sizes || [])[['json', 'nbt', 'snbt'].indexOf(path.split('/')[0])];
      actions.append(el('a', { href: fileUrl(state.label, path), download: path.split('/').pop(), class: 'bds-download', text: `.${path.split('.').pop()}${bytes ? ` · ${size(bytes)}` : ''} ↓` }));
    }
    if (state.data.source && current[2]) actions.append(el('a', { href: state.data.source + current[2], class: 'bds-download', text: 'GitHub ↗' }));
    const body = el('div', { class: 'bds-body' }, el('p', { class: 'bds-note', text: 'Loading…' }));
    viewer.replaceChildren(head, tabs, actions, body);
    if (row.kind === 'items' && !row.file) head.append(el('p', { class: 'bds-note', text: 'BDS sent no component data for this item: the client defines it. The index entry from items.json is all there is.' }));
    try {
      let content;
      if (current[0] === 'record') {
        content = el('div', { class: 'bds-tree' }, treeNode(null, row.record, 0, 2));
      } else if (current[0] === 'nbt') {
        const bytes = new Uint8Array(await getFile(fileUrl(state.label, current[2]), true));
        content = el('div', {}, el('p', { class: 'bds-note', text: `Little-endian binary NBT as BDS sent it, ${nf.format(bytes.length)} bytes${bytes.length > HEX_LIMIT ? `; the first ${nf.format(HEX_LIMIT)} are shown` : ''}. NBT editors open the downloaded file.` }),
          el('pre', { class: 'bds-text bds-hex', tabindex: '0', text: hexdump(bytes) }));
      } else {
        const text = await getFile(fileUrl(state.label, current[2]), false);
        if (token !== loadToken) return;
        const copyButton = el('button', { type: 'button', class: 'bds-download', text: 'Copy file' });
        copyButton.addEventListener('click', () => copy(text, copyButton));
        actions.prepend(copyButton);
        if (current[0] === 'tree') {
          const value = JSON.parse(text);
          const tree = el('div', { class: 'bds-tree' }, treeNode(null, value, 0, text.length < 20000 ? 4 : text.length < 200000 ? 2 : 1));
          const expand = el('button', { type: 'button', text: 'Expand all', disabled: text.length > 300000 ? true : null, title: text.length > 300000 ? 'This file is too large to expand at once' : null });
          const collapse = el('button', { type: 'button', text: 'Collapse all' });
          expand.addEventListener('click', () => expandAll(tree));
          collapse.addEventListener('click', () => tree.querySelectorAll('details.bds-branch').forEach((d, i) => { d.open = i === 0; }));
          content = el('div', {}, el('div', { class: 'bds-tree-actions' }, expand, collapse), tree);
        } else content = textBlock(text, current[0] === 'snbt');
      }
      if (token === loadToken) body.replaceChildren(content);
    } catch (error) {
      if (token === loadToken) body.replaceChildren(el('p', { class: 'bds-note bds-error', text: `Could not load ${current[2] || 'the entry'} (${error.message}). Serve the site over HTTP rather than opening it from disk.` }));
    }
  }

  async function loadVersion(label, initial) {
    state.label = label;
    status.textContent = 'Loading the snapshot…';
    try { state.data = await getIndex(label); }
    catch (error) {
      status.textContent = `Could not load the snapshot index (${error.message}). Serve the site over HTTP rather than opening it from disk.`;
      status.classList.add('bds-error');
      return;
    }
    status.classList.remove('bds-error');
    counts();
    const wanted = initial?.id && rows(state.data, state.kind).find(row => row.id === initial.id);
    if (wanted && state.kind === 'items' && !wanted.file) withDataBox.checked = false;
    renderList();
    if (wanted) {
      show(wanted, initial.form);
      const pane = list.parentElement, button = list.querySelector('button[aria-current]');
      if (button) pane.scrollTop += button.getBoundingClientRect().top - pane.getBoundingClientRect().top - pane.clientHeight / 2;
    }
    else { state.id = null; viewer.replaceChildren(el('p', { class: 'bds-empty', text: `Choose one of the ${nf.format(state.rows.length)} ${KINDS[state.kind].many} to see the data BDS ${state.data.version} sent.` })); writeUrl(); }
  }

  select.addEventListener('change', () => loadVersion(select.value, { id: state.id, form: state.chosenForm }));
  root.querySelectorAll('[data-kind]').forEach(button => button.addEventListener('click', () => {
    setKind(button.dataset.kind); state.id = null; renderList();
    viewer.replaceChildren(el('p', { class: 'bds-empty', text: `Choose one of the ${nf.format(state.rows.length)} ${KINDS[state.kind].many} to see the data BDS ${state.data.version} sent.` }));
    writeUrl();
  }));
  let typing;
  filterInput.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(() => { state.showAll = false; renderList(); }, 120); });
  withDataBox.addEventListener('change', () => { state.showAll = false; renderList(); });
  more.addEventListener('click', () => { state.showAll = true; renderList(); });
  list.addEventListener('click', event => {
    const button = event.target.closest('button[data-id]');
    const row = button && state.rows.find(r => r.id === button.dataset.id);
    if (row) show(row, state.chosenForm);
  });
  list.addEventListener('keydown', event => {
    if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
    const buttons = [...list.querySelectorAll('button[data-id]')], at = buttons.indexOf(document.activeElement);
    if (at < 0) return;
    event.preventDefault();
    buttons[Math.max(0, Math.min(buttons.length - 1, at + (event.key === 'ArrowDown' ? 1 : -1)))].focus();
  });

  const params = new URLSearchParams(location.search);
  state.chosenForm = params.get('form');
  if (params.get('v') && [...select.options].some(o => o.value === params.get('v'))) select.value = params.get('v');
  setKind(params.get('kind') || 'items');
  loadVersion(select.value, { id: params.get('id'), form: params.get('form') });
})();
