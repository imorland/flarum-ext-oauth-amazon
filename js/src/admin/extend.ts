import Extend from 'flarum/common/extenders';
import { ConfigureWithOAuthPage } from '@fof-oauth';

export default [new Extend.Admin().page(ConfigureWithOAuthPage)];
