{**
 * plugins/generic/articleRankings/templates/manage/manage.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Management page (left menu "Article Rankings"): settings and a live
 * preview. The backend mounts its Vue app on this markup; v-pre keeps Vue
 * away from the plugin's content (article titles must never be read as
 * Vue expressions). Scripts are loaded from js/manage.js and work through
 * event delegation, so they survive the Vue mount.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="arnk-manage" v-pre>
	<header class="arnk-m-head">
		<div>
			<h1 class="app__pageHeading">{translate key="plugins.generic.articleRankings.menuTitle"}</h1>
			<p class="arnk-m-lead">{translate key="plugins.generic.articleRankings.manage.lead"}</p>
		</div>
		<div class="arnk-m-actions">
			<a class="pkpButton arnk-m-btn" href="{$arnkPublicUrl|escape}" target="_blank" rel="noopener">{translate key="plugins.generic.articleRankings.manage.openPublic"}</a>
			<form method="post" action="{$arnkRebuildUrl|escape}" class="arnk-m-inline">
				<input type="hidden" name="csrfToken" value="{$arnkCsrfToken|escape}">
				<button type="submit" class="pkpButton arnk-m-btn">{translate key="plugins.generic.articleRankings.manage.rebuild"}</button>
			</form>
		</div>
	</header>

	{if $arnkBuild && $arnkBuild.running}
		{* js/manage.js follows the refresh and puts its result here *}
		<p class="arnk-m-notice" role="status" data-arnk-status-url="{$arnkStatusUrl|escape}" data-arnk-since="{$arnkBuild.since|escape}"{if !$arnkHasSnapshot} data-arnk-reload="1"{/if} data-arnk-unknown="{translate|escape key="plugins.generic.articleRankings.manage.statusUnknown"}">{$arnkBuild.message|escape}</p>
	{elseif $arnkBuild}
		<p class="arnk-m-notice is-error" role="alert">{$arnkBuild.message|escape}</p>
	{/if}
	<p class="arnk-m-status">{$arnkStatusLine|escape}</p>

	<div class="arnk-m-grid">
		<form id="arnk-manage-form" class="arnk-m-form" method="post" action="{$arnkSaveUrl|escape}">
			<input type="hidden" name="csrfToken" value="{$arnkCsrfToken|escape}">
			<input type="hidden" name="s[_form]" value="1">

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.view"}</legend>
				<div class="arnk-m-views">
					{foreach from=$arnkViews item=view}
						<label class="arnk-m-viewcard">
							<input type="radio" name="s[view]" value="{$view|escape}"{if $arnkSettings.view == $view} checked{/if}>
							<span class="arnk-m-thumb" aria-hidden="true">{include file=$arnkThumbTpl view=$view}</span>
							<span class="arnk-m-viewname">{translate key="plugins.generic.articleRankings.view.`$view`"}</span>
						</label>
					{/foreach}
				</div>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.look"}</legend>
				<label class="arnk-m-choice"><input type="radio" name="s[look]" value="colorful"{if $arnkSettings.look == 'colorful'} checked{/if}> {translate key="plugins.generic.articleRankings.look.colorful"}</label>
				<label class="arnk-m-choice"><input type="radio" name="s[look]" value="plain"{if $arnkSettings.look == 'plain'} checked{/if}> {translate key="plugins.generic.articleRankings.look.plain"}</label>
				<p class="arnk-m-help">{translate key="plugins.generic.articleRankings.look.help"}</p>

				<div class="arnk-m-sub">
					<span class="arnk-m-label">{translate key="plugins.generic.articleRankings.manage.accent"}</span>
					<label class="arnk-m-choice"><input type="radio" name="s[accentMode]" value="theme"{if !$arnkSettings.accentColor} checked{/if}> {translate key="plugins.generic.articleRankings.accent.theme"}</label>
					<label class="arnk-m-choice">
						<input type="radio" name="s[accentMode]" value="custom"{if $arnkSettings.accentColor} checked{/if}> {translate key="plugins.generic.articleRankings.accent.custom"}
						<input type="color" name="s[accentColor]" value="{if $arnkSettings.accentColor}{$arnkSettings.accentColor|escape}{else}#1f5f8b{/if}" aria-label="{translate|escape key="plugins.generic.articleRankings.accent.custom"}">
					</label>
				</div>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.list"}</legend>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.listLength"}</span>
					<select name="s[listLength]">
						{foreach from=$arnkLengths item=length}
							<option value="{$length|escape}"{if $arnkSettings.listLength == $length} selected{/if}>{$length|escape}</option>
						{/foreach}
					</select>
				</label>
				<div class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.tabs"}</span>
					<div class="arnk-m-checks">
						{foreach from=$arnkTabs key=tabKey item=tabLabel}
							<label class="arnk-m-choice"><input type="checkbox" name="s[tabs][]" value="{$tabKey|escape}"{if $arnkTabsOn[$tabKey]} checked{/if}> {$tabLabel|escape}</label>
						{/foreach}
					</div>
				</div>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.defaultTab"}</span>
					<select name="s[defaultTab]">
						{foreach from=$arnkTabs key=tabKey item=tabLabel}
							<option value="{$tabKey|escape}"{if $arnkSettings.defaultTab == $tabKey} selected{/if}>{$tabLabel|escape}</option>
						{/foreach}
					</select>
				</label>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.defaultPeriod"}</span>
					<select name="s[defaultPeriod]">
						{foreach from=$arnkPeriods key=periodKey item=periodLabel}
							<option value="{$periodKey|escape}"{if $arnkSettings.defaultPeriod == $periodKey} selected{/if}>{$periodLabel|escape}</option>
						{/foreach}
					</select>
				</label>
				<label class="arnk-m-choice"><input type="checkbox" name="s[showFilters]" value="1"{if $arnkSettings.showFilters} checked{/if}> {translate key="plugins.generic.articleRankings.manage.showFilters"}</label>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.pageTitle"}</legend>
				<div class="arnk-m-locales">
					{foreach from=$arnkTitleFields item=field}
						<label class="arnk-m-field">
							<span>{$field.name|escape}</span>
							<input type="text" name="s[pageTitle][{$field.locale|escape}]" value="{$field.value|escape}" lang="{$field.locale|replace:'_':'-'|escape}" maxlength="120">
						</label>
					{/foreach}
				</div>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.menu"}</legend>
				<label class="arnk-m-choice"><input type="checkbox" name="s[autoMenu]" value="1"{if $arnkSettings.autoMenu} checked{/if}> {translate key="plugins.generic.articleRankings.manage.autoMenu"}</label>
				<p class="arnk-m-help">{translate key="plugins.generic.articleRankings.manage.autoMenu.help"}</p>
				<p class="arnk-m-help">
					{if $arnkMenuLink}{translate key="plugins.generic.articleRankings.manage.menuPresent"}{else}{translate key="plugins.generic.articleRankings.manage.menuAbsent"}{/if}
					<a href="{$arnkMenusUrl|escape}">{translate key="plugins.generic.articleRankings.manage.menusLink"}</a>
				</p>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.cache"}</legend>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.cacheHours"}</span>
					<select name="s[cacheHours]">
						{foreach from=$arnkHours item=hours}
							<option value="{$hours|escape}"{if $arnkSettings.cacheHours == $hours} selected{/if}>{translate key="plugins.generic.articleRankings.manage.hours" hours=$hours}</option>
						{/foreach}
					</select>
				</label>
				<p class="arnk-m-help">{translate key="plugins.generic.articleRankings.manage.cache.help"}</p>
			</fieldset>

			<fieldset class="arnk-m-box">
				<legend>{translate key="plugins.generic.articleRankings.manage.block"}</legend>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.blockTab"}</span>
					<select name="s[blockTab]">
						{foreach from=$arnkTabs key=tabKey item=tabLabel}
							<option value="{$tabKey|escape}"{if $arnkSettings.blockTab == $tabKey} selected{/if}>{$tabLabel|escape}</option>
						{/foreach}
					</select>
				</label>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.blockPeriod"}</span>
					<select name="s[blockPeriod]">
						{foreach from=$arnkPeriods key=periodKey item=periodLabel}
							<option value="{$periodKey|escape}"{if $arnkSettings.blockPeriod == $periodKey} selected{/if}>{$periodLabel|escape}</option>
						{/foreach}
					</select>
				</label>
				<label class="arnk-m-field">
					<span>{translate key="plugins.generic.articleRankings.manage.blockCount"}</span>
					<input type="number" name="s[blockCount]" value="{$arnkSettings.blockCount|escape}" min="3" max="10">
				</label>
				<p class="arnk-m-help">
					{translate key="plugins.generic.articleRankings.manage.block.help"}
					<a href="{$arnkSidebarUrl|escape}">{translate key="plugins.generic.articleRankings.manage.sidebarLink"}</a>
				</p>
			</fieldset>

			<div class="arnk-m-save">
				<button type="submit" class="pkpButton pkpButton--isPrimary arnk-m-btn arnk-m-btn-primary">{translate key="common.save"}</button>
			</div>
		</form>

		<section class="arnk-m-preview" aria-labelledby="arnk-preview-heading">
			<div class="arnk-m-preview-head">
				<h2 id="arnk-preview-heading">{translate key="plugins.generic.articleRankings.manage.preview"}</h2>
				<div class="arnk-m-preview-controls">
					<label class="arnk-m-field">
						<span>{translate key="plugins.generic.articleRankings.manage.previewTab"}</span>
						<select data-arnk-preview="tab">
							{foreach from=$arnkTabs key=tabKey item=tabLabel}
								<option value="{$tabKey|escape}"{if $arnkSettings.defaultTab == $tabKey} selected{/if}>{$tabLabel|escape}</option>
							{/foreach}
						</select>
					</label>
					<label class="arnk-m-field">
						<span>{translate key="plugins.generic.articleRankings.filter.period"}</span>
						<select data-arnk-preview="period">
							{foreach from=$arnkPreviewPeriods key=periodKey item=periodLabel}
								<option value="{$periodKey|escape}"{if $arnkSettings.defaultPeriod == $periodKey} selected{/if}>{$periodLabel|escape}</option>
							{/foreach}
						</select>
					</label>
					<label class="arnk-m-field">
						<span>{translate key="plugins.generic.articleRankings.manage.previewWidth"}</span>
						<select data-arnk-width>
							<option value="1000">{translate key="plugins.generic.articleRankings.manage.previewDesktop"}</option>
							<option value="375">{translate key="plugins.generic.articleRankings.manage.previewPhone"}</option>
						</select>
					</label>
				</div>
			</div>
			<p class="arnk-m-help">{translate key="plugins.generic.articleRankings.manage.preview.help"}</p>
			<div class="arnk-m-preview-body">
				<div id="arnk-preview" class="arnk-m-stage" data-url="{$arnkPreviewUrl|escape}" data-error="{translate|escape key="plugins.generic.articleRankings.manage.previewError"}" aria-live="polite" aria-busy="false">
					{$arnkPreviewHtml}
				</div>
			</div>
		</section>
	</div>
</div>
{/block}
