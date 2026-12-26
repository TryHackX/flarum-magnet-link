import app from 'flarum/forum/app';
import HoverFetchManager from './HoverFetchManager';
import { tooltipAccessView, tooltipLoadingView, tooltipView } from './cards';
import TimedCache from './utils/TimedCache';
import api from './utils/api';
import cacheSeconds from './utils/cacheSeconds';
import showListSeeders from './utils/showListSeeders';

const DELAY = 300;
const GAP = 8;

const complete = ({ scrape }) => !scrape || (scrape.success && !scrape.stale);

export default class DiscussionTooltip {
  constructor() {
    this.cache = new TimedCache();
    this.requests = new HoverFetchManager(app.forum.attribute('magnetTooltipMaxConcurrent'));
    this.element = document.createElement('div');
    Object.assign(this.element, { className: 'MagnetTooltip', id: 'magnet-tooltip', role: 'tooltip' });
    document.body.append(this.element);

    document.addEventListener('scroll', () => this.hide(), { capture: true, passive: true });
    document.addEventListener('keydown', (event) => event.key === 'Escape' && this.hide());
    document.addEventListener('click', (event) => {
      this.leaveAll();
      if (event.target.closest?.('.item-refresh')) this.clearCache();
    });
    window.addEventListener('popstate', () => this.leaveAll());
  }

  /**
   * @param {HTMLElement} target the part of a topic row that shows the tooltip
   */
  attach(target, discussionId) {
    let timer;
    const enter = () => {
      clearTimeout(timer);
      timer = setTimeout(() => this.show(discussionId, target), DELAY);
    };
    const leave = () => {
      clearTimeout(timer);
      this.hide();
      this.requests.abort(discussionId);
    };

    if (window.matchMedia('(hover: hover)').matches) {
      target.addEventListener('mouseenter', enter);
      target.addEventListener('mouseleave', leave);
    }

    target.addEventListener('focusin', () => target.matches(':focus-visible') && enter());
    target.addEventListener('focusout', leave);
  }

  async show(discussionId, target) {
    if (!target.isConnected) return;

    const access = app.forum.attribute('magnetAccess');

    if (access !== 'ok') {
      if (app.forum.attribute('magnetTooltipShowPermissionErrors')) this.draw(target, tooltipAccessView(access));

      return;
    }

    const known = this.cache.get(discussionId);

    if (!known) this.draw(target, tooltipLoadingView());

    this.target = target;

    const magnets = known || (await this.ask(discussionId));

    if (this.target !== target) return;

    if (magnets?.length) this.draw(target, tooltipView(magnets));
    else this.hide();
  }

  async ask(discussionId) {
    try {
      const { magnets, list_seeders: seeders } = await this.requests.request(discussionId, api.topicUrl(discussionId));

      showListSeeders(app.store, seeders);

      if (!magnets.some(({ scrape }) => scrape?.error_type === 'busy')) {
        this.cache.set(discussionId, magnets, cacheSeconds(app.forum, magnets.every(complete)));
      }

      return magnets;
    } catch {
      return null;
    }
  }

  draw(target, view) {
    this.target = target;
    m.render(this.element, view);
    this.element.classList.add('MagnetTooltip--visible');
    target.setAttribute('aria-describedby', this.element.id);

    const at = target.getBoundingClientRect();
    const { width, height } = this.element.getBoundingClientRect();
    const below = at.bottom + GAP;

    this.element.style.top = `${below + height > window.innerHeight ? Math.max(GAP, at.top - height - GAP) : below}px`;
    this.element.style.left = `${Math.max(GAP, Math.min(at.left, window.innerWidth - width - GAP * 2))}px`;
  }

  hide() {
    this.element.classList.remove('MagnetTooltip--visible');
    this.target?.removeAttribute('aria-describedby');
    this.target = null;
  }

  leaveAll() {
    this.hide();
    this.requests.abortAll();
  }

  clearCache() {
    this.cache.clear();
  }
}
