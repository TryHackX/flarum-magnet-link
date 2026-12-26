/**
 * @param {Record<string, number>|undefined} seeders by the id of a discussion
 */
export default function showListSeeders(store, seeders) {
  const changed = Object.entries(seeders || {}).filter(([id, count]) => {
    const discussion = store.getById('discussions', id);

    if (!discussion || discussion.attribute('magnetSeeders') === count) return false;

    discussion.pushData({ attributes: { magnetSeeders: count } });

    return true;
  });

  if (changed.length) m.redraw();
}
