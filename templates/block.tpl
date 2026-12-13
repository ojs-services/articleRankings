{**
 * plugins/generic/articleRankings/templates/block.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Sidebar block: first articles of one ranking + "see all".
 *}
<div class="pkp_block block_article_rankings">
	<h2 class="title">{$arnkBlock.title|escape}</h2>
	<div class="content arnk arnk-block arnk-look-{$arnkBlock.look|escape}"
		{if $arnkBlock.accent} style="--arnk-accent: {$arnkBlock.accent|escape}; --arnk-on-accent: {$arnkBlock.onAccent|escape};" data-arnk-accent="fixed"{/if}>
		<p class="arnk-block-period">{$arnkBlock.period|escape}</p>
		<ol class="arnk-block-list">
			{foreach from=$arnkBlock.rows item=row}
				<li value="{$row.rank|escape}">
					<span class="arnk-rank">{$row.rank|escape}</span>
					<span class="arnk-block-body">
						<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
						<span class="arnk-meta">{$row.value|escape} {$arnkBlock.unit|escape}</span>
					</span>
				</li>
			{/foreach}
		</ol>
		<p class="arnk-block-more"><a href="{$arnkBlock.allUrl|escape}">{translate key="plugins.generic.articleRankings.block.seeAll"}</a></p>
	</div>
</div>
