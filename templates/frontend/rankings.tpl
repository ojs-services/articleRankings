{**
 * plugins/generic/articleRankings/templates/frontend/rankings.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Tabs, filters, the selected view and the note. Shared by the public page
 * and the live preview of the management page ($arnk.preview: no links).
 *
 * @uses $arnk array view model (ArticleRankingsPresenter::build)
 * @uses $arnkViewTpl string template resource of the selected view
 *}
<div class="arnk arnk-view-{$arnk.view|escape} arnk-look-{$arnk.look|escape}{if $arnk.preview} arnk-is-preview{/if}"
	{if $arnk.accent} style="--arnk-accent: {$arnk.accent|escape}; --arnk-on-accent: {$arnk.onAccent|escape};" data-arnk-accent="fixed"{/if}>

	{if $arnk.showTabs}
		<nav class="arnk-tabs" aria-label="{translate|escape key="plugins.generic.articleRankings.tabs.label"}">
			<ul>
				{foreach from=$arnk.tabs item=tab}
					<li>
						{if $arnk.preview}
							<span class="arnk-tab{if $tab.current} is-current{/if}"{if $tab.current} aria-current="true"{/if}>{$tab.label|escape}</span>
						{else}
							<a class="arnk-tab{if $tab.current} is-current{/if}" href="{$tab.url|escape}" rel="nofollow"{if $tab.current} aria-current="page"{/if}>{$tab.label|escape}</a>
						{/if}
					</li>
				{/foreach}
			</ul>
		</nav>
	{/if}

	{if !$arnk.preview}
		{* js/articleRankings.js applies a change at once and announces the new list here *}
		<p class="arnk-sr" role="status" data-arnk-live></p>
		<form class="arnk-filters" method="get" action="{$arnk.formAction|escape}" aria-label="{translate|escape key="plugins.generic.articleRankings.filters.label"}"{if $arnk.linkJson} data-arnk-link="{$arnk.linkJson|escape}"{/if}>
			<input type="hidden" name="tab" value="{$arnk.tab|escape}">
			{if $arnk.showPeriod}
				<label class="arnk-field">
					<span>{translate key="plugins.generic.articleRankings.filter.period"}</span>
					<select name="period">
						{foreach from=$arnk.periods item=period}
							<option value="{$period.key|escape}"{if $period.selected} selected{/if}>{$period.label|escape}</option>
						{/foreach}
					</select>
				</label>
			{/if}
			{if $arnk.showFilters}
				{if $arnk.filters.sections}
					<label class="arnk-field">
						<span>{translate key="plugins.generic.articleRankings.filter.section"}</span>
						<select name="section">
							<option value="">{translate key="plugins.generic.articleRankings.filter.allSections"}</option>
							{foreach from=$arnk.filters.sections key=sectionId item=sectionTitle}
								<option value="{$sectionId|escape}"{if $arnk.query.section == $sectionId} selected{/if}>{$sectionTitle|escape}</option>
							{/foreach}
						</select>
					</label>
				{/if}
				{if $arnk.filters.pubs}
					<label class="arnk-field">
						<span>{translate key="plugins.generic.articleRankings.filter.pub"}</span>
						<select name="pub">
							<option value="">{translate key="plugins.generic.articleRankings.filter.all"}</option>
							{foreach from=$arnk.filters.pubs item=group}
								<option value="{$group.value|escape}"{if $group.selected} selected{/if}{if $group.disabled} disabled{/if}>{$group.year|escape}</option>
								{foreach from=$group.issues item=issue}
									<option value="{$issue.value|escape}"{if $issue.selected} selected{/if}>&nbsp;&nbsp;{$issue.label|escape}</option>
								{/foreach}
							{/foreach}
						</select>
					</label>
				{/if}
				{if $arnk.filters.langs}
					<label class="arnk-field">
						<span>{translate key="plugins.generic.articleRankings.filter.lang"}</span>
						<select name="lang">
							<option value="">{translate key="plugins.generic.articleRankings.filter.all"}</option>
							{foreach from=$arnk.filters.langs key=locale item=localeName}
								<option value="{$locale|escape}"{if $arnk.query.lang == $locale} selected{/if}>{$localeName|escape}</option>
							{/foreach}
						</select>
					</label>
				{/if}
			{/if}
			{if $arnk.showPeriod || $arnk.showFilters}
				<div class="arnk-actions">
					<button type="submit" class="arnk-button">{translate key="plugins.generic.articleRankings.filter.apply"}</button>
					{if $arnk.query.section || $arnk.query.pub || $arnk.query.lang}
						<a class="arnk-reset" href="{$arnk.resetUrl|escape}" rel="nofollow">{translate key="plugins.generic.articleRankings.filter.reset"}</a>
					{/if}
				</div>
			{/if}
		</form>
	{/if}

	<p class="arnk-context">
		<strong>{$arnk.tabLabel|escape}</strong>
		<span aria-hidden="true">·</span>
		{$arnk.periodLabel|escape}
	</p>

	{if $arnk.rows}
		{include file=$arnkViewTpl}
	{else}
		<p class="arnk-status">{translate key="plugins.generic.articleRankings.empty"}</p>
	{/if}

	<p class="arnk-note">
		{if $arnk.tab == 'rising'}{translate key="plugins.generic.articleRankings.note.rising"} {/if}
		{if $arnk.view == 'bars'}{translate key="plugins.generic.articleRankings.note.bars"} {/if}
		{if $arnk.view == 'editorial' && $arnk.movement}{translate key="plugins.generic.articleRankings.note.movement"} {/if}
		{translate key="plugins.generic.articleRankings.note"}
		{translate key="plugins.generic.articleRankings.note.updated" date=$arnk.updated|escape}
	</p>
</div>
