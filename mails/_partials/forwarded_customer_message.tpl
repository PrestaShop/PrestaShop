{**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 *}
{* The values are already escaped by the caller: the automatic escaping of Smarty depends on the context *}
<div class="infoEmployee">
	{if $list.thread_url}
		<a class="btn btn-default pull-right" href="{$list.thread_url nofilter}">
			{l s='View this thread' d='Admin.Orderscustomers.Feature'}
		</a>
	{/if}
	<dl class="dl-horizontal">
		<dt>{l s='Sent by:' d='Admin.Orderscustomers.Feature'}</dt>
		<dd>
			{if !empty($list.customer_name)}
				{$list.customer_name nofilter} ({$list.email nofilter})
			{else}
				{$list.email nofilter}
			{/if}
		</dd>
	</dl>
	<dl class="dl-horizontal">
		<dt>{l s='Message:' d='Admin.Orderscustomers.Feature'}</dt>
		<dd>{$list.message nofilter}</dd>
	</dl>
</div>
