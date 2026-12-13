{**
 * plugins/generic/articleRankings/templates/frontend/views/podium.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * View 2 — podium: the first three as cards, then a list with bars.
 * The cards stay in rank order in the markup; only wide screens show the
 * first place in the middle.
 *}
<ol class="arnk-podium">
	{foreach from=$arnk.rows item=row name=podium}
		{if $smarty.foreach.podium.index < 3}
			<li class="arnk-podium-item arnk-place-{$smarty.foreach.podium.iteration}" value="{$row.rank|escape}">
				<span class="arnk-badge">{$row.rank|escape}</span>
				<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
				<div class="arnk-meta">
					{if $row.authors}{$row.authors|escape}{/if}{if $row.authors && $row.issue} · {/if}{if $row.issue}{$row.issue|escape}{/if}
				</div>
				<div class="arnk-figure">
					<span class="arnk-big">{$row.value|escape}</span>
					<span class="arnk-unit">{$arnk.unit|escape}</span>
				</div>
				{if $arnk.tab == 'total' || $arnk.tab == 'rising'}
					<div class="arnk-split">
						{translate key="plugins.generic.articleRankings.split" views=$row.views|escape downloads=$row.downloads|escape}
					</div>
				{/if}
			</li>
		{/if}
	{/foreach}
</ol>

{if $arnk.rowCount > 3}
	<ol class="arnk-list" start="4">
		{foreach from=$arnk.rows item=row name=rest}
			{if $smarty.foreach.rest.index >= 3}
				<li class="arnk-list-item" value="{$row.rank|escape}">
					<span class="arnk-rank">{$row.rank|escape}</span>
					<div class="arnk-article">
						<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
						<div class="arnk-meta">
							{if $row.authors}{$row.authors|escape}{/if}{if $row.authors && $row.issue} · {/if}{if $row.issue}{$row.issue|escape}{/if}
						</div>
					</div>
					<div class="arnk-meter" aria-hidden="true"><span style="width: {$row.barValue|escape}%"></span></div>
					<span class="arnk-value">{$row.value|escape}</span>
				</li>
			{/if}
		{/foreach}
	</ol>
{/if}
