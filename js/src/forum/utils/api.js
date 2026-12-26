import app from 'flarum/forum/app';

const request = (method, path, options) =>
  app.request({
    method,
    url: `${app.forum.attribute('apiUrl')}/magnet/${path}`,
    errorHandler: (error) => {
      throw error;
    },
    ...options,
  });

const place = ({ token, postId }) => ({ token, post_id: postId });

const api = {
  cards: (cards) => request('GET', 'info', { params: { items: cards.map(({ token, postId }) => `${token}.${postId || ''}`).join(',') } }),
  info: ({ token, postId }, refresh) =>
    request('GET', `info/${token}`, { params: { ...(postId ? { post_id: postId } : {}), ...(refresh ? { refresh: 1 } : {}) } }),
  click: (card) => request('POST', 'click', { body: place(card) }),
  clickMany: (postId) => request('POST', 'click-many', { body: { post_id: postId } }),
  rename: (card, name) => request('POST', 'rename', { body: { ...place(card), custom_name: name } }),
  restoreName: (card) => request('DELETE', 'rename', { body: place(card) }),
  topicUrl: (id) => `${app.forum.attribute('apiUrl')}/magnet/discussion/${id}`,
};

export default api;
