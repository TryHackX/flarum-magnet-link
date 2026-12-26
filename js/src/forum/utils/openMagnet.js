import app from 'flarum/forum/app';

const APPLE = /Mac|iPhone|iPad|iPod/;

export default function openMagnet(uri) {
  if (!app.composer.isVisible() || APPLE.test(navigator.userAgent)) {
    window.location.href = uri;

    return;
  }

  const frame = document.createElement('iframe');

  frame.hidden = true;
  frame.src = uri;
  document.body.append(frame);
  setTimeout(() => frame.remove(), 3000);
}
