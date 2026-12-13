{**
 * plugins/generic/articleRankings/templates/frontend/views/table.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * View 1 — ranking table: large rank numbers and a 12-month trend line.
 * On narrow screens each row becomes a block (see .arnk-table in the CSS).
 *}
<div class="arnk-table-wrap">
	<table class="arnk-table">
		<caption class="arnk-sr">{$arnk.tabLabel|escape} · {$arnk.periodLabel|escape}</caption>
		<thead>
			<tr>
				<th scope="col" class="arnk-col-rank">{translate key="plugins.generic.articleRankings.col.rank"}</th>
				<th scope="col" class="arnk-col-article">{translate key="plugins.generic.articleRankings.col.article"}</th>
				<th scope="col" class="arnk-col-issue">{translate key="plugins.generic.articleRankings.col.issue"}</th>
				<th scope="col" class="arnk-col-trend">{translate key="plugins.generic.articleRankings.col.trend"}</th>
				<th scope="col" class="arnk-col-value">{$arnk.valueHeading|escape}</th>
			</tr>
		</thead>
		<tbody>
			{foreach from=$arnk.rows item=row}
				<tr{if $row.rank <= 3} class="is-top"{/if}>
					<td class="arnk-rank">{$row.rank|escape}</td>
					<td class="arnk-article">
						<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
						{if $row.authors}<div class="arnk-meta">{$row.authors|escape}</div>{/if}
					</td>
					<td class="arnk-issue">{$row.issue|escape}</td>
					<td class="arnk-trend">
						{if $row.trend}
							<svg class="arnk-spark" viewBox="0 0 96 28" width="96" height="28" aria-hidden="true" focusable="false"><polyline points="{$row.trend|escape}" /></svg>
						{/if}
					</td>
					<td class="arnk-value">
						<span class="arnk-number">{$row.value|escape}</span>
						{if $row.increase !== ''}<span class="arnk-increase">+{$row.increase|escape}</span>{/if}
					</td>
				</tr>
			{/foreach}
		</tbody>
	</table>
</div>
