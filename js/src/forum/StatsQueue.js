const PAUSES = [4, 8, 15, 30, 60];

export default class StatsQueue {
  /**
   * @param {(card: object) => Promise<boolean>} ask resolves to true when the server was too busy to answer
   */
  constructor(ask, { atOnce = 3, sleep = (seconds) => new Promise((resolve) => setTimeout(resolve, seconds * 1000)) } = {}) {
    Object.assign(this, { ask, atOnce, sleep, waiting: [], running: 0, pauses: 0, paused: false });
  }

  add(card) {
    if (this.waiting.includes(card)) return;

    this.waiting.push(card);
    this.run();
  }

  run() {
    while (!this.paused && this.running < this.atOnce && this.waiting.length) this.next(this.waiting.shift());
  }

  async next(card) {
    this.running++;

    const busy = await this.ask(card).catch(() => false);

    this.running--;

    if (busy) {
      this.waiting.unshift(card);
      this.pause();
    } else {
      this.pauses = 0;
    }

    this.run();
  }

  async pause() {
    if (this.paused) return;

    this.paused = true;
    await this.sleep(PAUSES[Math.min(this.pauses++, PAUSES.length - 1)]);
    this.paused = false;
    this.run();
  }
}
