import FormModal from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import Stream from 'flarum/common/utils/Stream';
import api from '../utils/api';
import { problem, t } from '../utils/texts';

export default class RenameMagnetModal extends FormModal {
  oninit(vnode) {
    super.oninit(vnode);

    const { custom_name: ownName, name } = this.attrs.card.data;

    this.name = Stream(ownName || name || '');
  }

  className() {
    return 'RenameMagnetModal Modal--small';
  }

  title() {
    return t('rename.modal_title');
  }

  content() {
    const { data } = this.attrs.card;

    return (
      <div className="Modal-body">
        <Form>
          <div className="Form-group">
            <label htmlFor="magnet-name">{t('rename.label')}</label>
            <input id="magnet-name" className="FormControl" maxlength="500" placeholder={data.name} disabled={this.loading} bidi={this.name} />
          </div>
          <div className="Form-group Form-controls">
            <Button type="submit" className="Button Button--primary" loading={this.loading} disabled={!this.name().trim()}>
              {t('rename.save')}
            </Button>
            {data.has_custom_name ? (
              <Button className="Button" icon="fas fa-undo" disabled={this.loading} onclick={() => this.send(null)}>
                {t('rename.restore')}
              </Button>
            ) : null}
          </div>
        </Form>
      </div>
    );
  }

  onsubmit(event) {
    event.preventDefault();
    this.send(this.name().trim());
  }

  async send(name) {
    const { card, onsave } = this.attrs;

    this.loading = true;
    this.alertAttrs = null;

    try {
      const saved = name === null ? await api.restoreName(card) : await api.rename(card, name);

      onsave(saved.custom_name ?? null);
      this.hide();
    } catch (error) {
      this.loading = false;
      this.alertAttrs = { type: 'error', content: problem(error.response?.error, 'rename_failed') };
      m.redraw();
    }
  }
}
