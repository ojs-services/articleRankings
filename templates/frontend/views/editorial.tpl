{**
 * plugins/generic/articleRankings/templates/frontend/views/editorial.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * View 5 — editorial top list: large serif rank numbers and the change of
 * rank against the previous period (▲ ▼ NEW), where the period has one.
 *}
<ol class="arnk-editorial">
	{foreach from=$arnk.rows item=row}
		<li class="arnk-ed-item{if $row.rank <= 3} is-top{/if}" value="{$row.rank|escape}">
			<span class="arnk-ed-rank">{$row.rank|escape}</span>
			<div class="arnk-ed-body">
				<a class="arnk-title" href="{$row.url|escape}">{$row.titleHtml|strip_unsafe_html}</a>
				<div class="arnk-meta">
					{if $row.authors}{$row.authors|escape}{/if}{if $row.authors && $row.issue} · {/if}{if $row.issue}{$row.issue|escape}{/if}
				</div>
				<div class="arnk-ed-figures">
					<span class="arnk-value">{$row.value|escape} {$arnk.unit|escape}</span>
					{if $row.move}
						<span class="arnk-move arnk-move-{$row.move.dir|escape}" title="{$row.move.label|escape}">
							<span aria-hidden="true">{$row.move.text|escape}</span>
							<span class="arnk-sr">{$row.move.label|escape}</span>
						</span>
					{/if}
				</div>
			</div>
		</li>
	{/foreach}
</ol>
