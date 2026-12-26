import app from 'flarum/forum/app';
import CopyLinksModal from './components/CopyLinksModal';
import RenameMagnetModal from './components/RenameMagnetModal';
import StatsQueue from './StatsQueue';
import { accessView, failedView, invalidView, loadingView, magnetView } from './cards';
import TimedCache from './utils/TimedCache';
import api from './utils/api';
import cacheSeconds from './utils/cacheSeconds';
import clickHint from './utils/clickHint';
import copyText from './utils/copyText';
import openMagnet from './utils/openMagnet';
import showListSeeders from './utils/showListSeeders';
import { problem, showFor, t } from './utils/texts';

const TOKEN = /^[a-f0-9]{64}$/i;
const CARDS_AT_ONCE = 30;
const REQUESTS_AT_ONCE = 3;

const keyOf = ({ token, postId }) => `${token}.${postId || ''}`;

export default class MagnetLinkManager {
  constructor() {
    this.cards = new WeakMap();
    this.cache = new TimedCache();
    this.stats = new StatsQueue((card) => this.askTrackers(card), { atOnce: REQUESTS_AT_ONCE });
    this.near = [];
    this.requests = 0;
    this.watcher = new IntersectionObserver(
      (entries) => {
        entries
          .filter((entry) => entry.isIntersecting)
          .forEach(({ target }) => {
            this.watcher.unobserve(target);
            this.load(this.cards.get(target));
          });
      },
      { rootMargin: '200px' }
    );
  }

  scan(root = document, post = null) {
    root.querySelectorAll('.MagnetLink[data-token]:not([data-token=""]):not([data-initialized])').forEach((element) => this.add(element, post));
  }

  add(element, post) {
    const postId = post?.id() || null;
    const card = {
      element,
      postId,
      token: element.dataset.token,
      canRename: !!postId && !!app.forum.attribute('magnetRenameEnabled') && !!post.canEdit(),
    };

    element.dataset.initialized = 'true';
    this.cards.set(element, card);

    card.data = this.cache.get(keyOf(card));
    this.draw(card);

    if (!card.data && TOKEN.test(card.token) && app.forum.attribute('magnetAccess') === 'ok') this.watcher.observe(element);
  }

  draw(card) {
    const access = app.forum.attribute('magnetAccess');
    const on = {
      open: () => this.open(card),
      copy: () => this.copy(card),
      refresh: () => this.refresh(card),
      rename: () => this.rename(card),
    };

    m.render(
      card.element,
      access !== 'ok'
        ? accessView(access)
        : !TOKEN.test(card.token)
          ? invalidView()
          : card.data
            ? magnetView(card, on)
            : card.error
              ? failedView(card.error, () => this.load(card))
              : loadingView()
    );
  }

  load(card) {
    card.error = null;
    this.draw(card);
    this.near.push(card);
    this.timer ??= setTimeout(() => this.askForCards(), 30);
  }

  async askForCards() {
    this.timer = null;

    if (!this.near.length || this.requests >= REQUESTS_AT_ONCE) return;

    const cards = this.near.splice(0, CARDS_AT_ONCE);

    this.requests++;
    this.askForCards();

    const answer = await api.cards(cards).catch((error) => ({ error: error.response?.error || 'load_failed' }));
    const found = new Map((answer.cards || []).map((data) => [keyOf({ token: data.token, postId: data.post_id }), data]));

    this.requests--;
    showListSeeders(app.store, answer.list_seeders);
    cards.forEach((card) => {
      const data = found.get(keyOf(card)) || found.get(keyOf({ token: card.token }));

      if (data) {
        this.receive(card, data);
      } else {
        card.error = answer.error || 'load_failed';
        this.draw(card);
      }
    });
    this.askForCards();
  }

  /**
   * @param {boolean} askedTrackers whether these numbers are the best that can be had now
   */
  receive(card, data, askedTrackers = false) {
    const { scrape } = data;
    const good = !scrape || (scrape.success && !scrape.stale);

    card.data = data;
    card.waiting = !askedTrackers && !!app.forum.attribute('magnetScraperEnabled') && (!scrape || (!!scrape.stale && !scrape.error_type));

    if (card.waiting) this.stats.add(card);
    else if (scrape?.error_type !== 'busy') this.cache.set(keyOf(card), data, cacheSeconds(app.forum, good));

    this.draw(card);
  }

  async askTrackers(card) {
    if (!card.element.isConnected) return false;

    let data;

    try {
      data = await api.info(card);
    } catch {
      data = { ...card.data, scrape: card.data.scrape ? { ...card.data.scrape, error_type: 'no_response' } : { error_type: 'load_failed' } };
    }

    if (data.scrape?.error_type === 'busy') return true;

    this.receive(card, data, true);
    showListSeeders(app.store, data.list_seeders);

    return false;
  }

  async open(card) {
    let uri;

    try {
      uri = await this.link(card);
    } catch (error) {
      return this.complain(error);
    }

    openMagnet(uri);
    clickHint(() => this.copy(card));
  }

  async copy(card) {
    if (!(await this.toClipboard(this.link(card)))) return;

    card.copied = true;
    this.draw(card);
    setTimeout(() => {
      card.copied = false;
      this.draw(card);
    }, 1500);
  }

  async copyPost(postId) {
    const all = api.clickMany(postId).then(({ magnets }) => {
      magnets.forEach(({ token, click_count: count }) => this.count(token, count));

      return magnets.map(({ magnet_uri: uri }) => uri);
    });

    if (await this.toClipboard(all.then((links) => links.join('\n')))) {
      showFor(4, { type: 'success' }, t('copied_all', { count: (await all).length }));
    }
  }

  /**
   * @param {Promise<string>} text
   * @returns {Promise<boolean>} whether it is there; when the browser refuses, a window shows the text
   */
  async toClipboard(text) {
    try {
      if (await copyText(text)) return true;

      app.modal.show(CopyLinksModal, { text: await text });
    } catch (error) {
      this.complain(error);
    }

    return false;
  }

  async link(card) {
    const { magnet_uri: uri, click_count: count } = await api.click(card);

    this.count(card.token, count);

    return uri;
  }

  async refresh(card) {
    if (card.refreshing || card.resting) return;

    card.refreshing = true;
    this.draw(card);

    try {
      const data = await api.info(card, true);
      const { refresh, scrape } = data;
      const busy = scrape?.error_type === 'busy';

      this.sameMagnet(card.token).forEach((one) => this.receive(one, one === card ? data : { ...one.data, scrape, details: data.details }, true));
      showListSeeders(app.store, data.list_seeders);

      if (refresh) showFor(5, { type: 'warning' }, t('refresh_limit.' + refresh.reason, { seconds: refresh.retry_after }));
      else if (busy) showFor(5, { type: 'warning' }, problem('busy'));

      this.rest(card, refresh ? refresh.retry_after : busy ? 0 : app.forum.attribute('magnetRefreshCooldown'));
    } catch (error) {
      this.complain(error);
    }

    card.refreshing = false;
    this.draw(card);
  }

  rest(card, seconds) {
    if (!(seconds > 0)) return;

    card.resting = true;
    setTimeout(() => {
      card.resting = false;
      this.draw(card);
    }, seconds * 1000);
  }

  rename(card) {
    app.modal.show(RenameMagnetModal, {
      card,
      onsave: (name) => {
        const { custom_name: before, ...data } = card.data;

        this.receive(card, { ...data, has_custom_name: name !== null, ...(name === null ? {} : { custom_name: name }) }, !card.waiting);
        app.magnetTooltip?.clearCache();
      },
    });
  }

  count(token, count) {
    this.sameMagnet(token).forEach((card) => {
      card.data.click_count = count;
      card.counted = true;
      this.draw(card);
      setTimeout(() => {
        card.counted = false;
        this.draw(card);
      }, 500);
    });
  }

  sameMagnet(token) {
    return [...document.querySelectorAll(`.MagnetLink[data-token="${token}"]`)].map((element) => this.cards.get(element)).filter((card) => card?.data);
  }

  complain(error) {
    showFor(6, { type: 'error' }, problem(error.response?.error));
  }
}
