import app from 'flarum/forum/app';

const KNOWN = [
  'guest_not_allowed',
  'email_not_confirmed',
  'permission_denied',
  'not_author',
  'invalid_name',
  'no_trackers',
  'no_http_trackers',
  'no_response',
  'no_peers',
  'not_checked',
  'busy',
  'load_failed',
];

export const t = (key, params) => app.translator.trans('tryhackx-magnet-link.forum.' + key, params);

/**
 * @param {string|undefined} code what the server called the problem
 */
export const problem = (code, other = 'load_failed') => t('errors.' + (KNOWN.includes(code) ? code : other));

export function showFor(seconds, attrs, text) {
  const id = app.alerts.show(attrs, text);

  setTimeout(() => app.alerts.dismiss(id), seconds * 1000);

  return id;
}
