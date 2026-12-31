{**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 *}
<a href="#"
   title="{$action|escape:'html':'UTF-8'}"
   class="delete"
   data-list-action-link="{if $confirm}{$href|escape:'html':'UTF-8'}{/if}"
   {if $confirm}
   data-list-action-confirm="{$confirm|escape:'html':'UTF-8'}"
   data-list-action-yes="{l s='Yes' d='Admin.Global'}"
   data-list-action-no="{l s='No' d='Admin.Global'}"
   data-list-action-cancel-link="#"
   {/if}>
  <i class="icon-trash"></i> {$action|escape:'html':'UTF-8'}
</a>
