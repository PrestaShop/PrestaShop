{**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 *}

{*
		<form action="{$smarty.server.REQUEST_URI|escape}" method="post" id="settings_form" name="settings_form" class="form-horizontal">
			<h3><i class="icon-cog"></i> {l s='Settings' d='Admin.Global'}</h3>

			<div class="form-group">
				<label for="engine_stats_render">{l s='Graph engine'} </label>
				{if count($array_graph_engines)}
					<select name="PS_STATS_RENDER" id="engine_stats_render">
						{foreach $array_graph_engines as $k => $value}
							<option value="{$k}" {if $k == $graph_engine}selected="selected"{/if}>{$value[0]}</option>
						{/foreach}
					</select>
				{else}
					{l s='No graph engine module has been installed.'}
				{/if}
			</div>

			<div class="form-group">
				<label for="engine_grid_render">{l s='Grid engine'} </label>
				{if count($array_grid_engines)}
					<select name="PS_STATS_GRID_RENDER" id="engine_grid_render">
						{foreach $array_grid_engines as $k => $value}
							<option value="{$k}" {if $k == $grid_engine}selected="selected"{/if}>{$value[0]}</option>
						{/foreach}
					</select>
				{else}
					{l s='No grid engine module has been installed.'}
				{/if}
			</div>

			<p>
				<input type="submit" value="{l s='Save' d='Admin.Actions'}" name="submitSettings" id="submitSettings" class="btn btn-default" />
			</p>
		</form>
*}
