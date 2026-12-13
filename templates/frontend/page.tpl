{**
 * plugins/generic/articleRankings/templates/frontend/page.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * The public ranking page. Uses the theme's own header and footer, and
 * the breadcrumbs only where the theme shows them on its own pages (see
 * ArticleRankingsHandler::_themeShowsBreadcrumbs()); everything inside
 * .arnk is the plugin's.
 *
 * The page title is shown exactly once: the theme header is captured,
 * printed unchanged and read by |arnk_title_heading. If the header already
 * shows the title as a visible heading the page prints none; if it has
 * another visible h1 (a site logo) the title becomes an h2; otherwise, and
 * in any doubt, an h1.
 *}
{capture assign="arnkThemeHeader"}{include file="frontend/components/header.tpl" pageTitleTranslated=$arnkTitle}{/capture}
{$arnkThemeHeader}
{assign var="arnkTitleHeading" value=$arnkThemeHeader|arnk_title_heading:$arnkTitle}

<div class="page page_article_rankings">
	{if $arnkBreadcrumbs}
		{include file="frontend/components/breadcrumbs.tpl" currentTitle=$arnkTitle}
	{/if}
	{if $arnkTitleHeading === 0}{elseif $arnkTitleHeading === 2}<h2 class="arnk-page-title">{$arnkTitle|escape}</h2>{else}<h1>{$arnkTitle|escape}</h1>{/if}

	{if $arnk}
		{include file=$arnkPartial}
	{else}
		<div class="arnk arnk-look-colorful">
			<p class="arnk-status" role="status">{if $arnkUnavailable}{translate key="plugins.generic.articleRankings.unavailable"}{else}{translate key="plugins.generic.articleRankings.building"}{/if}</p>
		</div>
	{/if}

	{if $arnkCanManage}
		<p class="arnk-manage-link"><a href="{$arnkManageUrl|escape}">{translate key="plugins.generic.articleRankings.manage.link"}</a></p>
	{/if}
</div><!-- .page -->

{include file="frontend/components/footer.tpl"}
