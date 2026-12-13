{**
 * plugins/generic/articleRankings/templates/frontend/views/bars.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * View 4 — bar chart: views (dark) and downloads (light) on one bar.
 * Bar lengths are relative to the longest bar of the list; the numbers
 * are always printed, the bars are decoration.
 *}
<ul class="arnk-legend" aria-hidden="true">
	<li><span class="arnk-swatch arnk-swatch-views"></span>{translate key="plugins.generic.articleRankings.legend.views"}</li>
	<li><span class="arnk-swatch arnk-swatch-downloads"></span>{translate key="plugins.generic.articleRankings.legend.downloads"}</li>
</ul>
<ol class="arnk-bars">
	{foreach from=$arnk.rows item=row}
		<li class="arnk-bar-item" value="{$row.rank|escape}">
			<span class="arnk-rank">{$row.rank|escape}</span>
			<div class="arnk-bar-body">
				<div class="arnk-bar-head">
					<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
					<span class="arnk-meta">
						{if $row.authors}{$row.authorsShort|escape}{/if}{if $row.authors && $row.issue} · {/if}{if $row.issue}{$row.issue|escape}{/if}
					</span>
				</div>
				<div class="arnk-bar-line">
					<div class="arnk-bar" aria-hidden="true">
						<span class="arnk-bar-views" style="width: {$row.barViews|escape}%"></span><span class="arnk-bar-downloads" style="width: {$row.barDownloads|escape}%"></span>
					</div>
					<span class="arnk-value">{$row.value|escape}</span>
				</div>
				<span class="arnk-sr">{translate key="plugins.generic.articleRankings.split" views=$row.views|escape downloads=$row.downloads|escape}</span>
			</div>
		</li>
	{/foreach}
</ol>
