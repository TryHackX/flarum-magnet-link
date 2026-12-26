export default class TimedCache {
  constructor(now = Date.now) {
    this.now = now;
    this.items = new Map();
  }

  get(key) {
    const item = this.items.get(key);

    return item && item.until > this.now() ? item.value : undefined;
  }

  set(key, value, seconds) {
    if (seconds > 0) this.items.set(key, { value, until: this.now() + seconds * 1000 });
    else this.items.delete(key);
  }

  clear() {
    this.items.clear();
  }
}
