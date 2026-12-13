{**
 * plugins/generic/articleRankings/templates/manage/thumb.tpl
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Small schematic of each view for the view picker (decorative).
 * @uses $view string
 *}
<svg viewBox="0 0 120 72" width="120" height="72" focusable="false">
{if $view == 'table'}
	<g fill="currentColor">
		<text x="6" y="17" font-size="12" font-weight="700" fill="var(--arnk-m-accent)">1</text>
		<text x="6" y="37" font-size="12" font-weight="700" fill="var(--arnk-m-accent)">2</text>
		<text x="6" y="57" font-size="12" font-weight="700" opacity=".5">3</text>
		<rect x="20" y="8" width="52" height="4" rx="2" opacity=".75"/><rect x="20" y="14" width="34" height="3" rx="1.5" opacity=".35"/>
		<rect x="20" y="28" width="46" height="4" rx="2" opacity=".75"/><rect x="20" y="34" width="30" height="3" rx="1.5" opacity=".35"/>
		<rect x="20" y="48" width="50" height="4" rx="2" opacity=".75"/><rect x="20" y="54" width="28" height="3" rx="1.5" opacity=".35"/>
	</g>
	<g fill="none" stroke="var(--arnk-m-accent)" stroke-width="1.6" stroke-linejoin="round">
		<polyline points="80,15 86,13 92,14 98,10 104,9"/>
		<polyline points="80,35 86,34 92,32 98,33 104,30"/>
		<polyline points="80,55 86,53 92,54 98,52 104,53"/>
	</g>
	<g fill="currentColor" opacity=".7"><rect x="108" y="9" width="8" height="4" rx="1"/><rect x="108" y="29" width="8" height="4" rx="1"/><rect x="108" y="49" width="8" height="4" rx="1"/></g>
{elseif $view == 'podium'}
	<rect x="8" y="18" width="32" height="30" rx="4" fill="currentColor" opacity=".12"/>
	<rect x="44" y="8" width="32" height="40" rx="4" fill="var(--arnk-m-accent)" opacity=".25" stroke="var(--arnk-m-accent)"/>
	<rect x="80" y="22" width="32" height="26" rx="4" fill="currentColor" opacity=".12"/>
	<circle cx="60" cy="18" r="5" fill="var(--arnk-m-accent)"/><circle cx="24" cy="27" r="4" fill="currentColor" opacity=".55"/><circle cx="96" cy="30" r="4" fill="currentColor" opacity=".4"/>
	<g fill="currentColor"><rect x="8" y="55" width="60" height="3" rx="1.5" opacity=".6"/><rect x="74" y="55" width="38" height="3" rx="1.5" fill="var(--arnk-m-accent)" opacity=".6"/>
	<rect x="8" y="63" width="54" height="3" rx="1.5" opacity=".6"/><rect x="74" y="63" width="28" height="3" rx="1.5" fill="var(--arnk-m-accent)" opacity=".6"/></g>
{elseif $view == 'cards'}
	<g fill="currentColor">
		<rect x="6" y="6" width="34" height="28" rx="4" opacity=".12"/><rect x="43" y="6" width="34" height="28" rx="4" opacity=".12"/><rect x="80" y="6" width="34" height="28" rx="4" opacity=".12"/>
		<rect x="6" y="38" width="34" height="28" rx="4" opacity=".12"/><rect x="43" y="38" width="34" height="28" rx="4" opacity=".12"/><rect x="80" y="38" width="34" height="28" rx="4" opacity=".12"/>
		<rect x="10" y="10" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/><rect x="47" y="10" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/><rect x="84" y="10" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/>
		<rect x="10" y="42" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/><rect x="47" y="42" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/><rect x="84" y="42" width="8" height="5" rx="2" fill="var(--arnk-m-accent)"/>
		<rect x="10" y="20" width="24" height="3" rx="1.5" opacity=".6"/><rect x="47" y="20" width="22" height="3" rx="1.5" opacity=".6"/><rect x="84" y="20" width="24" height="3" rx="1.5" opacity=".6"/>
		<rect x="10" y="52" width="22" height="3" rx="1.5" opacity=".6"/><rect x="47" y="52" width="24" height="3" rx="1.5" opacity=".6"/><rect x="84" y="52" width="20" height="3" rx="1.5" opacity=".6"/>
	</g>
{elseif $view == 'bars'}
	<g>
		<rect x="8" y="8" width="62" height="7" rx="2" fill="var(--arnk-m-accent)"/><rect x="71" y="8" width="34" height="7" rx="2" fill="var(--arnk-m-accent)" opacity=".4"/>
		<rect x="8" y="22" width="54" height="7" rx="2" fill="var(--arnk-m-accent)"/><rect x="63" y="22" width="30" height="7" rx="2" fill="var(--arnk-m-accent)" opacity=".4"/>
		<rect x="8" y="36" width="46" height="7" rx="2" fill="var(--arnk-m-accent)"/><rect x="55" y="36" width="24" height="7" rx="2" fill="var(--arnk-m-accent)" opacity=".4"/>
		<rect x="8" y="50" width="36" height="7" rx="2" fill="var(--arnk-m-accent)"/><rect x="45" y="50" width="20" height="7" rx="2" fill="var(--arnk-m-accent)" opacity=".4"/>
	</g>
{else}
	<g font-family="Georgia, serif" font-weight="700" font-size="20">
		<text x="6" y="27" fill="var(--arnk-m-accent)">1</text><text x="62" y="27" fill="var(--arnk-m-accent)">2</text>
		<text x="6" y="60" fill="currentColor" opacity=".35">3</text><text x="62" y="60" fill="currentColor" opacity=".35">4</text>
	</g>
	<g fill="currentColor">
		<rect x="22" y="12" width="32" height="4" rx="2" opacity=".75"/><rect x="22" y="20" width="22" height="3" rx="1.5" opacity=".35"/>
		<rect x="78" y="12" width="34" height="4" rx="2" opacity=".75"/><rect x="78" y="20" width="20" height="3" rx="1.5" opacity=".35"/>
		<rect x="22" y="45" width="30" height="4" rx="2" opacity=".75"/><rect x="22" y="53" width="24" height="3" rx="1.5" opacity=".35"/>
		<rect x="78" y="45" width="32" height="4" rx="2" opacity=".75"/><rect x="78" y="53" width="22" height="3" rx="1.5" opacity=".35"/>
		<rect x="6" y="34" width="108" height="1" opacity=".3"/>
	</g>
{/if}
</svg>
