// Exercise the committed tracking page JS with fake GPS, no external services or real coordinates.
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const source = readFileSync(require('node:path').join(__dirname, '../public/assets/live-track.js'), 'utf8');
const tick = () => new Promise(setImmediate);
const snapshot = (paused, generation, extra = {}) => ({
  ok: true, status: 'on_the_way',
  tracking: { sharing_paused: paused, sharing_generation: generation, ...extra },
});
function loadPage(initial, receive, storage = new Map(), role = 'contractor') {
  const nodes = new Map();
  const makeNode = () => ({
    hidden: false, disabled: false, textContent: '', events: {},
    classList: { add() {}, remove() {}, toggle() {} },
    setAttribute() {}, addEventListener(type, fn) { this.events[type] = fn; },
    querySelector(selector) { return get(selector); },
    closest() { return get('.map-wrap'); },
  });
  function get(selector) {
    if (!nodes.has(selector)) nodes.set(selector, makeNode());
    return nodes.get(selector);
  }
  const map = get('trk-map');
  map.dataset = { home: '[53.52,-113.5]', taskId: '21', status: 'on_the_way', role, initial: JSON.stringify(initial) };
  const positions = [], watchers = new Map(), calls = [], intervals = [];
  let watchId = 0;
  const saved = { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) };
  runInNewContext(source, {
    document: { getElementById: get, querySelector: get, readyState: 'complete', visibilityState: 'visible',
      body: { getAttribute() { return 'demo-csrf'; } }, addEventListener() {} },
    window: { addEventListener() {} }, localStorage: saved, sessionStorage: saved,
    navigator: { geolocation: {
      getCurrentPosition(fn) { positions.push(fn); },
      watchPosition(fn) { watchers.set(++watchId, fn); return watchId; },
      clearWatch(id) { watchers.delete(id); },
    } },
    fetch: async (url, options) => {
      const request = options.body ? JSON.parse(options.body) : { action: 'get' };
      calls.push(request);
      const response = await receive(request);
      return { ok: response.ok, json: async () => response };
    },
    setInterval(fn) { intervals.push(fn); return intervals.length; }, clearInterval() {},
    setTimeout() {}, performance: { now: () => 0 },
  });
  return { calls, watches: watchers, get, positions, refresh: () => intervals[0](),
    click: () => get('[data-trk-share-toggle]').events.click() };
}
const position = { coords: { latitude: 53.545, longitude: -113.49, accuracy: 8 } };

test('Pause before first GPS fix survives reload and only Resume restarts GPS', async () => {
  let state = snapshot(false, 0);
  const receive = ({ action }) => {
    if (action === 'stop') state = snapshot(true, 1);
    if (action === 'resume') state = snapshot(false, 2);
    if (action === 'ping') state = snapshot(false, 2, { active: true, lat: 53.545, lng: -113.49 });
    return state;
  };
  const page = loadPage(state, receive);
  assert.equal(page.watches.size, 1);
  page.click();
  await tick();
  page.positions[0](position);
  assert.equal(page.watches.size, 0);
  assert.equal(page.calls.filter(r => r.action === 'ping').length, 0);

  const reopened = loadPage(state, receive);
  await tick();
  assert.equal(reopened.watches.size, 0);
  assert.equal(reopened.get('[data-trk-share-toggle]').textContent, 'Resume sharing');
  assert.equal(reopened.get('[data-trk-share-retry]').hidden, true);
  reopened.click();
  await tick();
  assert.equal(reopened.watches.size, 1);
  reopened.positions[0](position);
  await tick();
  assert.deepEqual(reopened.calls.map(r => r.action), ['get', 'resume', 'ping']);
  assert.equal(reopened.calls.at(-1).sharing_generation, 2);
});

test('Failed Pause stays off on reload, and retries Pause rather than resuming', async () => {
  let state = snapshot(false, 0);
  let fail = true;
  const receive = ({ action }) => {
    if (action === 'stop') {
      if (fail) throw new Error('offline');
      state = snapshot(true, 1);
    }
    return state;
  };
  const storage = new Map();
  const page = loadPage(state, receive, storage);
  page.click();
  await tick();
  assert.match(page.get('[data-trk-share-msg]').textContent, /could not be confirmed/i);
  assert.equal(page.watches.size, 0);

  fail = false;
  const reopened = loadPage(state, receive, storage);
  await tick();
  assert.equal(reopened.watches.size, 0);
  assert.deepEqual(reopened.calls.map(r => r.action), ['get', 'stop']);
  assert.equal(reopened.get('[data-trk-share-toggle]').textContent, 'Resume sharing');
});

test('A late ping response cannot turn a paused tab back on', async () => {
  let finishPing;
  let state = snapshot(false, 0);
  const page = loadPage(state, ({ action }) => {
    if (action === 'ping') return new Promise(resolve => { finishPing = resolve; });
    if (action === 'stop') state = snapshot(true, 1);
    return state;
  });
  page.positions[0](position);
  page.click();
  await tick();
  finishPing(snapshot(false, 0, { active: true, lat: 53.545, lng: -113.49 }));
  await tick();
  assert.equal(page.watches.size, 0);
  assert.equal(page.get('[data-trk-share-toggle]').textContent, 'Resume sharing');
  assert.match(page.get('[data-trk-share-msg]').textContent, /paused/i);
});

test('Other open tab stops on the next snapshot, and customer sees no live ETA', async () => {
  let state = snapshot(false, 0);
  const page = loadPage(state, () => state);
  const customer = loadPage(state, () => state, new Map(), 'client');
  await tick();
  state = snapshot(true, 1, { eta_label: '1 min', arriving_soon: true, is_sharing: false });
  page.refresh();
  customer.refresh();
  await tick();
  assert.equal(page.watches.size, 0);
  assert.equal(customer.get('[data-trk-live-badge]').textContent, 'Paused');
  assert.notEqual(customer.get('[data-trk-eta-val]').textContent, 'Arriving now');
  assert.equal(customer.get('[data-trk-eta-sub]').textContent, 'Live arrival updates are paused.');
});
