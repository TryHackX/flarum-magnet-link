import { extend } from 'flarum/common/extend';
import TextEditorButton from 'flarum/common/components/TextEditorButton';
import { t } from './utils/texts';
import wrapInTags from './utils/wrapInTags';

export default function editorButton() {
  extend('flarum/common/components/TextEditor', 'toolbarItems', function (items) {
    items.add(
      'magnet',
      <TextEditorButton icon="fas fa-magnet" onclick={() => wrapInTags(this.attrs.composer.editor)}>
        {t('editor.tooltip')}
      </TextEditorButton>,
      10
    );
  });
}
