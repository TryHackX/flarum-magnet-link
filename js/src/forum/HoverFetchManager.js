export default class HoverFetchManager {
  constructor(atOnce = 2) {
    this.atOnce = atOnce;
    this.running = new Map();
  }

  /**
   * @returns {Promise<any>} the JSON answer, also of an error
   */
  request(key, url) {
    const known = this.running.get(key);

    if (known) return known.answer;

    while (this.running.size >= this.atOnce) this.abort(this.running.keys().next().value);

    const controller = new AbortController();
    const entry = { controller };

    entry.answer = fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: controller.signal })
      .then((response) => response.json())
      .finally(() => this.running.get(key) === entry && this.running.delete(key));

    this.running.set(key, entry);

    return entry.answer;
  }

  abort(key) {
    this.running.get(key)?.controller.abort();
    this.running.delete(key);
  }

  abortAll() {
    [...this.running.keys()].forEach((key) => this.abort(key));
  }
}
