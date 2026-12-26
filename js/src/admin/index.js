import app from 'flarum/admin/app';
import { extend, override } from 'flarum/common/extend';
import ExtensionPage from 'flarum/admin/components/ExtensionPage';
import FormGroup from 'flarum/common/components/FormGroup';
import { ID, PREFIX, t, truthy } from './utils';

export { default as extend } from './extend';

app.initializers.add(ID, () => {
  extend(FormGroup.prototype, 'customFieldComponents', (items) => {
    items.add(PREFIX + 'depends', ({ as, requires, bidi, ...attrs }) => (
      <div className="MagnetLinkAdmin-depends" inert={!truthy(attrs.getSetting(requires)())}>
        <FormGroup {...attrs} type={as} />
      </div>
    ));
  });

  override(ExtensionPage.prototype, 'toggle', async function (original) {
    const safe = this.extension.id !== ID || !this.isEnabled();

    if (safe || (await app.confirm({ title: t('disable.title'), message: t('disable.message'), confirmText: t('disable.confirm'), danger: true }))) {
      original();
    }
  });
});
