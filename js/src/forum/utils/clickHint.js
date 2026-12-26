import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import { showFor, t } from './texts';

const KEY = 'tryhackx.magnetHint';
const OFF = 'off';
const SECONDS = 9;

let shown = null;

export default function clickHint(copy) {
  if (!app.forum.attribute('magnetClickHint')) return;

  const before = localStorage.getItem(KEY);

  if (before === OFF) return;

  localStorage.setItem(KEY, 'seen');
  app.alerts.dismiss(shown);

  const close = (then) => () => {
    app.alerts.dismiss(shown);
    then();
  };
  const controls = [
    <Button className="Button Button--link" onclick={close(copy)}>
      {t('hint.copy')}
    </Button>,
  ];

  if (before) {
    controls.push(
      <Button className="Button Button--link" onclick={close(() => localStorage.setItem(KEY, OFF))}>
        {t('hint.off')}
      </Button>
    );
  }

  shown = showFor(SECONDS, { controls }, t('hint.text'));
}
