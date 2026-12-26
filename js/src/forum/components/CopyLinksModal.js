import Modal from 'flarum/common/components/Modal';
import { t } from '../utils/texts';

export default class CopyLinksModal extends Modal {
  className() {
    return 'CopyLinksModal Modal--small';
  }

  title() {
    return t('copy_window.title');
  }

  content() {
    return (
      <div className="Modal-body">
        <p className="helpText">{t('copy_window.help')}</p>
        <textarea className="FormControl" rows="6" readonly onfocus={(event) => event.target.select()}>
          {this.attrs.text}
        </textarea>
      </div>
    );
  }

  onready() {
    this.$('textarea').trigger('focus');
  }
}
