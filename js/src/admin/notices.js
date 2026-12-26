import app from 'flarum/admin/app';
import Alert from 'flarum/common/components/Alert';
import LinkButton from 'flarum/common/components/LinkButton';
import humanTime from 'flarum/common/utils/humanTime';
import { saved, t } from './utils';

const README = 'https://github.com/TryHackX/flarum-magnet-link#support-the-project';

export const missingExtensions = () => {
  const missing = app.data.magnetLinkMissing || [];

  return missing.length ? (
    <Alert type="warning" dismissible={false}>
      {missing.map((name) => (
        <div>{t('missing.' + name)}</div>
      ))}
    </Alert>
  ) : null;
};

export const cleanupState = () => {
  let state = null;

  try {
    state = JSON.parse(saved('cleanup_state') || 'null');
  } catch {}

  return (
    <div className="Form-group">
      <div className="helpText">{t('cleanup.schedule')}</div>
      <div>{state ? t('cleanup.last', { ...state, time: humanTime(state.at) }) : t('cleanup.never')}</div>
      {state?.stopped ? <div className="MagnetLinkAdmin-bad">{t('cleanup.' + state.stopped)}</div> : null}
    </div>
  );
};

export const support = () => (
  <LinkButton className="Button MagnetLinkAdmin-support" icon="fas fa-heart" href={README} external={true} target="_blank">
    {t('support')}
  </LinkButton>
);
