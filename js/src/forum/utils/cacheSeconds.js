const FAILURE_SECONDS = 30;

/**
 * @param {{ attribute: (name: string) => any }} forum
 * @param {boolean} good whether trackers answered
 * @returns {number} how long the browser may show the same numbers, 0 when it should not keep them
 */
export default function cacheSeconds(forum, good) {
  const seconds = forum.attribute('magnetCacheEnabled') ? Number(forum.attribute('magnetCacheTtl')) || 0 : 0;

  return good ? seconds : Math.min(seconds, FAILURE_SECONDS);
}
