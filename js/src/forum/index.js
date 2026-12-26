import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import extractText from 'flarum/common/utils/extractText';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import DiscussionTooltip from './DiscussionTooltip';
import MagnetLinkManager from './MagnetLinkManager';
import editorButton from './editorButton';
import { t } from './utils/texts';

const TOKENS = /data-token="[a-f0-9]{64}"/g;
const COPY_ALL_FROM = 3;

let ready = false;

function applyLook() {
  if (ready) return;

  ready = true;

  const root = document.documentElement;

  root.style.setProperty('--magnet-name-max-lines', app.forum.attribute('magnetNameMaxLines'));
  root.style.setProperty('--magnet-stats-justify', app.forum.attribute('magnetStatsJustify'));
  root.style.setProperty('--magnet-preview', JSON.stringify(extractText(t('preview'))));
  document.body.classList.toggle('magnet-mobile-style', app.forum.attribute('magnetDesktopStyle') === 'mobile');
}

app.initializers.add('tryhackx-magnet-link', () => {
  const cards = (app.magnetLinkManager = new MagnetLinkManager());

  editorButton();

  extend(CommentPost.prototype, ['oncreate', 'onupdate'], function () {
    applyLook();
    cards.scan(this.element, this.attrs.post);
  });

  extend(CommentPost.prototype, 'footerItems', function (items) {
    const post = this.attrs.post;
    const count = post.isHidden() ? 0 : new Set(post.contentHtml()?.match(TOKENS)).size;

    if (count < COPY_ALL_FROM || !app.forum.attribute('magnetCopyAll') || app.forum.attribute('magnetAccess') !== 'ok') return;

    items.add(
      'magnetCopyAll',
      <Button className="Button Button--link MagnetLink-copyAll" icon="fas fa-copy" onclick={() => cards.copyPost(post.id())}>
        {t('copy_all', { count })}
      </Button>,
      -10
    );
  });

  extend(DiscussionListItem.prototype, 'infoItems', function (items) {
    const seeders = this.attrs.discussion.attribute('magnetSeeders');

    if (typeof seeders !== 'number') return;

    items.add(
      'magnetSeeders',
      <span className={seeders ? 'MagnetSeeders' : 'MagnetSeeders MagnetSeeders--none'} title={extractText(t('list_seeders', { count: seeders }))}>
        <Icon name="fas fa-arrow-up" />
        <span aria-hidden="true">{seeders}</span>
        <span className="sr-only">{t('list_seeders', { count: seeders })}</span>
      </span>,
      5
    );
  });

  extend(DiscussionListItem.prototype, ['oncreate', 'onupdate'], function () {
    const target = this.element.querySelector('.DiscussionListItem-main');

    if (!target || target.dataset.magnetTooltip || !app.forum.attribute('magnetTooltipEnabled')) return;
    if (!this.attrs.discussion.attribute('hasMagnetLinks')) return;

    target.dataset.magnetTooltip = 'true';
    app.magnetTooltip ??= new DiscussionTooltip();
    app.magnetTooltip.attach(target, this.attrs.discussion.id());
  });

  let scheduled = false;

  new MutationObserver(() => {
    if (scheduled) return;

    scheduled = true;
    requestAnimationFrame(() => {
      scheduled = false;
      if (!app.forum) return;

      applyLook();
      cards.scan();
    });
  }).observe(document.body, { childList: true, subtree: true });
});
