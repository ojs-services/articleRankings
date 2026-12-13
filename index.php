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
 * This is the package for OJS 3.3. OJS 3.4 and later have namespaced core
 * classes; there a placeholder loads instead, which says in the plugin list
 * that the other package is needed and can be deleted there.
 */

/*
 * OJS 3.4+ is recognised by PKP\core\PKPApplication, which it loads while
 * booting, before any plugin; OJS 3.3 has no such class. The second argument
 * false is required on OJS 3.3: without it class_exists() asks the
 * autoloaders, and a broad one in another plugin may map PKP\ names to
 * lib/pkp/classes/*.inc.php and load a core class a second time, which kills
 * the CLI tools with "Cannot declare class GenericPlugin". GenericPlugin
 * itself is no test: on OJS 3.4+ it may not be loaded yet at this point.
 */
if (class_exists('PKP\core\PKPApplication', false)) {
	require_once __DIR__ . '/ArticleRankingsWrongLine.php';
	return new ArticleRankingsPlugin();
}

require_once('ArticleRankingsPlugin.inc.php');

return new ArticleRankingsPlugin();
