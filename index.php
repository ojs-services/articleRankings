<?php
/**
 * @defgroup plugins_generic_articleRankings Article Rankings Plugin
 */

/**
 * @file plugins/generic/articleRankings/index.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @ingroup plugins_generic_articleRankings
 * @brief Wrapper for the Article Rankings plugin.
 *
 * This is the package for OJS 3.4 and 3.5. OJS 3.3 has no namespaced core
 * classes; there a placeholder loads instead, which says in the plugin list
 * that the other package is needed and can be deleted there.
 *
 * OJS 3.4+ loads the class through Composer (PSR-4). The explicit require
 * covers installing over a site upgraded from OJS 3.3 where the plugin was
 * enabled: earlier in that upload request OJS looks the class up before the
 * files are copied and Composer remembers it as missing.
 */

/*
 * OJS 3.4+ loads PKP\core\PKPApplication while booting, before any plugin;
 * OJS 3.3 has no such class. The second argument false matters when this
 * package sits in OJS 3.3 by mistake: without it class_exists() asks the
 * autoloaders, and a broad one in another plugin may map PKP\ names to
 * lib/pkp/classes/*.inc.php and load a core class a second time ("Cannot
 * declare class GenericPlugin").
 */
if (!class_exists('PKP\core\PKPApplication', false)) {
	require_once __DIR__ . '/ArticleRankingsWrongLine.php';
	return new ArticleRankingsPlugin();
}

if (!class_exists('APP\plugins\generic\articleRankings\ArticleRankingsPlugin', false)) {
	require_once __DIR__ . '/ArticleRankingsPlugin.php';
}

return new \APP\plugins\generic\articleRankings\ArticleRankingsPlugin();
