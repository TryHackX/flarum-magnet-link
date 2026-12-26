import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import { errorText, request, t, topicUrl } from '../utils';

export default class OldPosts extends Component {
  view() {
    const { busy, error, result } = this;

    return (
      <div className="Form-group MagnetLinkAdmin-group">
        <label>{t('old_posts.label')}</label>
        <div className="helpText">{t('old_posts.help')}</div>
        <div className="MagnetLinkAdmin-actions">
          <Button className="Button" icon="fas fa-search" loading={busy && this.dry} disabled={busy} onclick={() => this.run(true)}>
            {t('old_posts.check')}
          </Button>
          {this.found ? (
            <Button className="Button Button--primary" loading={busy && !this.dry} disabled={busy} onclick={() => this.run(false)}>
              {t('old_posts.change', { count: this.found })}
            </Button>
          ) : null}
        </div>
        {error ? (
          <div className="MagnetLinkAdmin-bad" role="alert">
            {error}
          </div>
        ) : null}
        {result ? (
          <div role="status">
            <div>{t(this.dry ? 'old_posts.found' : 'old_posts.changed', { count: result.count })}</div>
            <ul className="MagnetLinkAdmin-list">
              {result.topics.map((topic) => (
                <li>
                  <a href={topicUrl(topic)} target="_blank">
                    {topic.title}
                  </a>
                </li>
              ))}
              {result.count > result.topics.length && result.topics.length >= 20 ? <li>{t('old_posts.more')}</li> : null}
            </ul>
          </div>
        ) : null}
      </div>
    );
  }

  async run(dry) {
    Object.assign(this, { dry, busy: true, error: null, result: null });

    try {
      this.result = await request('POST', 'reparse', { body: { dry_run: dry } });
      this.found = dry ? this.result.count : 0;
    } catch (error) {
      this.error = errorText(error);
    }

    this.busy = false;
    m.redraw();
  }
}
