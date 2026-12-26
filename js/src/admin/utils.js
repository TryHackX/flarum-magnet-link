import app from 'flarum/admin/app';

export const ID = 'tryhackx-magnet-link';
export const PREFIX = ID + '.';

export const t = (key, params) => app.translator.trans(`${PREFIX}admin.${key}`, params);

export const truthy = (value) => !!value && value !== '0';

export const saved = (name) => app.data.settings[PREFIX + name];

export const request = (method, path, options) =>
  app.request({ method, url: `${app.forum.attribute('apiUrl')}/magnet/${path}`, errorHandler: () => {}, ...options });

export const topicUrl = ({ id, number = 1 }) => `${app.forum.attribute('baseUrl')}/d/${id}${number > 1 ? '/' + number : ''}`;

const ERRORS = ['too_many_use_cli', 'empty', 'too_soon'];

export const errorText = (error) => t('errors.' + (ERRORS.includes(error.response?.error) ? error.response.error : 'other'));
