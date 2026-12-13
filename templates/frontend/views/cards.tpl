{**
 * plugins/generic/articleRankings/templates/frontend/views/cards.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * View 3 — card grid: rank badge and the 30-day growth of each article.
 *}
<ol class="arnk-cards">
	{foreach from=$arnk.rows item=row}
		<li class="arnk-card" value="{$row.rank|escape}">
			<div class="arnk-card-head">
				<span class="arnk-badge">#{$row.rank|escape}</span>
				{if $row.growth}
					<span class="arnk-growth arnk-growth-{$row.growth.dir|escape}" title="{translate|escape key="plugins.generic.articleRankings.growth.title"}">
						{if $row.growth.dir == 'up'}<span aria-hidden="true">▲</span>{elseif $row.growth.dir == 'down'}<span aria-hidden="true">▼</span>{/if}
						<span class="arnk-sr">{translate key="plugins.generic.articleRankings.growth.sr.`$row.growth.dir`"}</span>
						{$row.growth.text|escape}
					</span>
				{/if}
			</div>
			<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
			<div class="arnk-meta">
				{if $row.authors}{$row.authors|escape}{/if}{if $row.authors && $row.issue}<br>{/if}{if $row.issue}{$row.issue|escape}{/if}
			</div>
			<div class="arnk-card-foot">
				<dl class="arnk-pair">
					<div><dt>{translate key="plugins.generic.articleRankings.unit.read"}</dt><dd>{$row.views|escape}</dd></div>
					<div><dt>{translate key="plugins.generic.articleRankings.unit.download"}</dt><dd>{$row.downloads|escape}</dd></div>
				</dl>
				{if $row.trend}
					<svg class="arnk-spark" viewBox="0 0 96 28" width="88" height="28" aria-hidden="true" focusable="false"><polyline points="{$row.trend|escape}" /></svg>
				{/if}
			</div>
		</li>
	{/foreach}
</ol>
