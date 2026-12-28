import app from 'flarum/forum/app';

const DELAY = 300;

let loading = null;

const load = () =>
  (loading ??= import('./DiscussionTooltip').then(
    (module) => (app.magnetTooltip = new module.default()),
    () => (loading = null)
  ));

/**
 * @param {HTMLElement} target the part of a topic row that shows the tooltip
 */
export default function attachTooltip(target, discussionId) {
  let timer = null;

  const enter = () => {
    clearTimeout(timer);
    load();

    const mine = (timer = setTimeout(async () => {
      const tooltip = await load();

      if (timer === mine) tooltip?.show(discussionId, target);
    }, DELAY));
  };

  const leave = () => {
    clearTimeout(timer);
    timer = null;
    app.magnetTooltip?.leave(discussionId);
  };

  if (window.matchMedia('(hover: hover)').matches) {
    target.addEventListener('mouseenter', enter);
    target.addEventListener('mouseleave', leave);
  }

  target.addEventListener('focusin', () => target.matches(':focus-visible') && enter());
  target.addEventListener('focusout', leave);
}
