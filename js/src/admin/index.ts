import app from 'flarum/admin/app';
import { ConfigureWithOAuthPage } from '@fof-oauth'; // @TODO: import from `ext:vendor/extension/module-path` format.

app.initializers.add('ianm/oauth-amazon', () => {
  app.extensionData.for('ianm-oauth-amazon').registerPage(ConfigureWithOAuthPage);
});
