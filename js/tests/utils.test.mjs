import { test } from 'node:test';
import assert from 'node:assert/strict';
import TimedCache from '../src/forum/utils/TimedCache.js';
import cacheSeconds from '../src/forum/utils/cacheSeconds.js';
import copyText from '../src/forum/utils/copyText.js';
import showListSeeders from '../src/forum/utils/showListSeeders.js';
import wrapInTags from '../src/forum/utils/wrapInTags.js';

const forum = (enabled, seconds) => ({ attribute: (name) => ({ magnetCacheEnabled: enabled, magnetCacheTtl: seconds })[name] });

test('the memory forgets after its time and keeps nothing for zero seconds', () => {
  let now = 0;
  const cache = new TimedCache(() => now);

  cache.set('a', 1, 10);
  cache.set('b', 2, 0);
  now = 9999;
  assert.deepEqual([cache.get('a'), cache.get('b')], [1, undefined]);
  now = 10001;
  assert.equal(cache.get('a'), undefined);

  cache.set('c', 3, 10);
  cache.clear();
  assert.equal(cache.get('c'), undefined);
});

test('the browser remembers as long as the panel says, failures for a moment only', () => {
  assert.deepEqual([cacheSeconds(forum(true, 300), true), cacheSeconds(forum(true, 300), false), cacheSeconds(forum(true, 10), false)], [300, 30, 10]);
  assert.deepEqual([cacheSeconds(forum(true, 0), true), cacheSeconds(forum(false, 300), true)], [0, 0]);
});

function browser({ allowed = true, items = true } = {}) {
  const copied = [];
  const refuse = () => {
    if (!allowed) throw new Error('refused');
  };

  class ClipboardItem {
    constructor(data) {
      this.data = data;
    }
  }

  Object.defineProperty(globalThis, 'navigator', {
    configurable: true,
    value: {
      clipboard: {
        ...(items ? { write: async ([item]) => (refuse(), copied.push(await (await item.data['text/plain']).text())) } : {}),
        writeText: async (text) => (refuse(), copied.push(text)),
      },
    },
  });
  globalThis.window = items ? { ClipboardItem } : {};
  globalThis.ClipboardItem = ClipboardItem;
  globalThis.document = {
    body: { append: () => {} },
    createElement: () => ({ style: {}, select: () => {}, remove: () => {} }),
    execCommand: () => false,
  };

  return copied;
}

test('the clipboard gets the promise at the moment of the click', async () => {
  const copied = browser();
  let arrive;
  const done = copyText(new Promise((resolve) => (arrive = resolve)));

  arrive('magnet:?1');
  assert.equal(await done, true);
  assert.deepEqual(copied, ['magnet:?1']);
});

test('older browsers copy when the text comes', async () => {
  const copied = browser({ items: false });

  assert.equal(await copyText(Promise.resolve('magnet:?2')), true);
  assert.deepEqual(copied, ['magnet:?2']);
});

test('a refusal is told, and a link that did not come is an error', async () => {
  browser({ allowed: false });
  assert.equal(await copyText('magnet:?3'), false);

  browser();
  await assert.rejects(copyText(Promise.reject(new Error('403'))), /403/);
});

function editor(text, start, end) {
  return {
    text,
    cursor: null,
    getSelectionRange: () => [start, end],
    insertBetween(from, to, inserted) {
      this.text = this.text.slice(0, from) + inserted + this.text.slice(to);
    },
    moveCursorTo(position) {
      this.cursor = position;
    },
  };
}

test('the button wraps what is selected or puts the cursor between empty tags', () => {
  const empty = editor('ab', 1, 1);

  wrapInTags(empty);
  assert.deepEqual([empty.text, empty.cursor], ['a[magnet][/magnet]b', 9]);

  const link = editor('see magnet:?x now', 4, 13);

  wrapInTags(link);
  assert.equal(link.text, 'see [magnet]magnet:?x[/magnet] now');
  assert.equal(link.text.slice(0, link.cursor), 'see [magnet]magnet:?x[/magnet]');
});

test('new numbers get to the discussions that the browser has, and it draws the list again only then', () => {
  const discussion = (seeders) => ({
    data: { magnetSeeders: seeders },
    attribute(name) {
      return this.data[name];
    },
    pushData({ attributes }) {
      Object.assign(this.data, attributes);
    },
  });
  const known = { 1: discussion(5), 2: discussion(undefined), 3: discussion(7) };
  const store = { getById: (type, id) => (type === 'discussions' ? known[id] : undefined) };
  let drawn = 0;

  globalThis.m = { redraw: () => drawn++ };
  showListSeeders(store, { 1: 5, 9: 1 });
  showListSeeders(store, undefined);
  showListSeeders(store, []);
  assert.equal(drawn, 0);
  showListSeeders(store, { 1: 0, 2: 12, 3: 7 });
  assert.deepEqual([known[1].data.magnetSeeders, known[2].data.magnetSeeders, known[3].data.magnetSeeders, drawn], [0, 12, 7, 1]);
  delete globalThis.m;
});
