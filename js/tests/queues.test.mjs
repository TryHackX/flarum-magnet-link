import { test } from 'node:test';
import assert from 'node:assert/strict';
import StatsQueue from '../src/forum/StatsQueue.js';
import HoverFetchManager from '../src/forum/HoverFetchManager.js';

const settle = async () => {
  for (let i = 0; i < 20; i++) await Promise.resolve();
};

/** A server with a number of free places; every question ends when the test says so. */
function server(free) {
  const pending = [];
  const answered = [];
  let most = 0;

  return {
    pending,
    answered,
    get most() {
      return most;
    },
    ask: (card) =>
      new Promise((resolve) => {
        const busy = pending.filter((question) => !question.busy).length >= free;

        pending.push({ card, busy, resolve });
        most = Math.max(most, pending.length);
      }),
    async finish() {
      const { card, busy, resolve } = pending.shift();

      if (!busy) answered.push(card);
      resolve(busy);
      await settle();
    },
  };
}

test('no more than three questions at once, in the order in which cards came', async () => {
  const forum = server(10);
  const queue = new StatsQueue(forum.ask);

  for (let card = 1; card <= 8; card++) queue.add(card);
  queue.add(8);

  assert.deepEqual(
    forum.pending.map(({ card }) => card),
    [1, 2, 3]
  );

  while (forum.pending.length) await forum.finish();

  assert.deepEqual(forum.answered, [1, 2, 3, 4, 5, 6, 7, 8]);
  assert.equal(forum.most, 3);
});

test('a busy server makes the whole queue rest, longer each time, and no card is lost', async () => {
  const forum = server(1);
  const pauses = [];
  let wake;
  const queue = new StatsQueue(forum.ask, {
    sleep: (seconds) => {
      pauses.push(seconds);

      return new Promise((resolve) => (wake = resolve));
    },
  });

  forum.pending.push({ card: 'somebody else', busy: false, resolve: () => {} });
  [1, 2, 3, 4].forEach((card) => queue.add(card));

  for (let round = 0; round < 7; round++) {
    const foreign = forum.pending.shift();
    while (forum.pending.length) await forum.finish();
    forum.pending.push(foreign);
    wake();
    await settle();
  }

  assert.deepEqual(pauses, [4, 8, 15, 30, 60, 60, 60]);

  forum.pending.splice(
    forum.pending.findIndex(({ card }) => card === 'somebody else'),
    1
  );

  for (let step = 0; step < 60 && forum.answered.length < 4; step++) {
    if (forum.pending.length) await forum.finish();
    else {
      wake();
      await settle();
    }
  }

  assert.deepEqual([...forum.answered].sort(), [1, 2, 3, 4]);
  assert.deepEqual([...new Set(pauses.slice(8))], [4], 'after an answer the pauses start again from the shortest');
});

test('a question that failed does not stop the queue', async () => {
  const asked = [];
  const queue = new StatsQueue((card) => {
    asked.push(card);

    return card === 1 ? Promise.reject(new Error('network')) : Promise.resolve(false);
  });

  [1, 2, 3, 4, 5].forEach((card) => queue.add(card));
  await settle();

  assert.deepEqual(asked, [1, 2, 3, 4, 5]);
});

test('pointing at the next topic drops the oldest question', async () => {
  const signals = {};
  const answers = {};

  globalThis.fetch = (url, { signal }) => {
    signals[url] = signal;

    return new Promise((resolve, reject) => {
      answers[url] = (data) => resolve({ json: async () => data });
      signal.addEventListener('abort', () => reject(new Error('aborted')));
    });
  };

  const requests = new HoverFetchManager(2);
  const first = requests.request(1, '/1').catch((error) => error.message);
  const second = requests.request(2, '/2');

  assert.equal(requests.request(2, '/2'), second, 'the same topic is asked once');

  const third = requests.request(3, '/3');

  assert.equal(await first, 'aborted');
  assert.deepEqual([signals['/1'].aborted, signals['/2'].aborted, signals['/3'].aborted], [true, false, false]);

  answers['/2']({ magnets: [2] });
  assert.deepEqual(await second, { magnets: [2] });
  await settle();
  assert.deepEqual([...requests.running.keys()], [3]);

  const gone = third.catch((error) => error.message);

  requests.abortAll();
  assert.equal(await gone, 'aborted');
  assert.equal(requests.running.size, 0);
});
