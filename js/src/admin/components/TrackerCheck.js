import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import { errorText, request, t } from '../utils';

export default class TrackerCheck extends Component {
  view() {
    return (
      <div className="Form-group MagnetLinkAdmin-group">
        <label htmlFor="magnet-check">{t('check.label')}</label>
        <div className="helpText">{t('check.help')}</div>
        <div className="MagnetLinkAdmin-actions">
          <input
            id="magnet-check"
            className="FormControl"
            placeholder="udp://tracker.example.org:6969/announce"
            value={this.text || ''}
            oninput={(event) => (this.text = event.target.value)}
            onkeydown={(event) => event.key === 'Enter' && this.run(event)}
          />
          <Button className="Button" icon="fas fa-plug" loading={this.busy} disabled={!this.text?.trim()} onclick={(event) => this.run(event)}>
            {t('check.button')}
          </Button>
        </div>
        {this.error ? (
          <div className="MagnetLinkAdmin-bad" role="alert">
            {this.error}
          </div>
        ) : null}
        {this.trackers ? (
          <ul className="MagnetLinkAdmin-steps" role="status">
            {this.trackers.length ? this.trackers.map((tracker) => this.row(tracker)) : <li>{t('check.no_trackers')}</li>}
          </ul>
        ) : null}
      </div>
    );
  }

  row({ tracker, problem, detail, addresses, ms, seeders, leechers }) {
    const good = !problem || problem === 'unknown_torrent';

    return (
      <li className={good ? 'MagnetLinkAdmin-good' : 'MagnetLinkAdmin-bad'}>
        <Icon name={good ? 'fas fa-check' : 'fas fa-times'} />
        <div>
          <code>{tracker}</code>
          <div>{t(problem ? 'check.' + problem : 'check.good', { ms, seeders, leechers })}</div>
          {addresses.length ? <div className="helpText">{addresses.join(', ')}</div> : null}
          {detail ? <div className="helpText">{detail}</div> : null}
        </div>
      </li>
    );
  }

  async run(event) {
    event.preventDefault();

    if (this.busy || !this.text?.trim()) return;

    Object.assign(this, { busy: true, error: null, trackers: null });

    try {
      this.trackers = (await request('POST', 'check', { body: { text: this.text.trim() } })).trackers;
    } catch (error) {
      this.error = errorText(error);
    }

    this.busy = false;
    m.redraw();
  }
}
