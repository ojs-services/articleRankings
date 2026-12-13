<?php
/**
 * @file plugins/generic/articleRankings/ArticleRankingsPlugin.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsPlugin
 * @brief A public page listing the journal's most read, most downloaded and
 *  fastest rising articles, with period and article filters.
 *
 * Names used by this plugin (kept apart from the core and from other plugins):
 *   page        /<journal>/rankings, /<journal>/rankings/manage
 *   menu type   NMI_TYPE_ARTICLE_RANKINGS
 *   block       articlerankingsblockplugin
 *   CSS prefix  arnk-
 *   cache       <OJS cache dir>/articleRankings/<journalId>/
 *
 * No scheduled task: the usage snapshot is refreshed lazily after a request
 * once it is older than the configured lifetime.
 *
 * One code base for OJS 3.4 and 3.5; differences are picked by capability.
 */

namespace APP\plugins\generic\articleRankings;

use APP\core\Application;
use APP\plugins\generic\articleRankings\classes\ArticleRankingsCache;
use APP\plugins\generic\articleRankings\classes\ArticleRankingsService;
use APP\plugins\generic\articleRankings\pages\ArticleRankingsHandler;
use APP\template\TemplateManager;
use PKP\config\Config;
use PKP\core\PKPApplication;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\plugins\PluginRegistry;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\site\VersionCheck;

class ArticleRankingsPlugin extends GenericPlugin
{
    /** Page name (URL segment) */
    public const PAGE = 'rankings';

    /** Navigation menu item type */
    public const NMI_TYPE = 'NMI_TYPE_ARTICLE_RANKINGS';

    /** Views in display order; the first one is the default */
    public const VIEWS = ['table', 'podium', 'cards', 'bars', 'editorial'];

    /** Tabs in display order */
    public const TABS = ['read', 'download', 'total', 'rising'];

    /** Fixed periods in display order (years follow) */
    public const PERIODS = ['month', 'd30', 'year', 'lastyear', 'all'];

    /** Allowed list lengths */
    public const LIST_LENGTHS = [10, 20, 50];

    /** Allowed cache lifetimes (hours) */
    public const CACHE_HOURS = [1, 6, 12, 24];

    /** Every locale key of this plugin (and of its block) starts with this */
    public const LOCALE_PREFIX = 'plugins.generic.articleRankings.';

    /** The English fallback is registered in this request already */
    private static bool $englishFallbackRegistered = false;

    /**
     * @copydoc Plugin::register()
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        // Before the "enabled" check: the plugin list shows the name and the
        // description of a plugin that is switched off as well.
        $this->registerEnglishFallback();
        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('LoadHandler', [$this, 'callbackLoadHandler']);
            Hook::add('TemplateManager::display', [$this, 'callbackTemplateDisplay']);
            Hook::add('TemplateManager::setupBackendPage', [$this, 'addSidebarLink']);
            Hook::add('NavigationMenus::itemTypes', [$this, 'addNavigationMenuItemTypes']);
            Hook::add('NavigationMenus::displaySettings', [$this, 'setNavigationMenuItemDisplaySettings']);
            Hook::add('Publication::publish', [$this, 'callbackArticleChanged']);
            Hook::add('Publication::unpublish', [$this, 'callbackArticleChanged']);
            Hook::add('Submission::delete', [$this, 'callbackArticleChanged']);

            PluginRegistry::register('blocks', new ArticleRankingsBlockPlugin($this), $this->getPluginPath());
        }
        return $success;
    }

    /**
     * English fallback for this plugin's own texts: in a language the plugin
     * has no file for (or a key missing from a file it has) OJS 3.4 / 3.5
     * would show "##key##". OJS calls this hook only for a key it did not
     * find; the hook answers only keys with this plugin's prefix, so OJS's
     * and other plugins' texts are never touched. (Locale::registerLoader()
     * is not used: it breaks every page on OJS 3.4.0.10 and 3.5.0.5-6.)
     */
    private function registerEnglishFallback(): void
    {
        if (self::$englishFallbackRegistered) {
            return; // the plugin may be set up more than once in a request
        }
        self::$englishFallbackRegistered = true;
        Hook::add('Locale::translate', function (string $hookName, array $args): bool {
            $value = &$args[0];
            $key = (string) $args[1];
            $locale = (string) $args[4];
            if ($locale === 'en' || strpos($key, self::LOCALE_PREFIX) !== 0) {
                return Hook::CONTINUE;
            }
            $english = $args[3] === null
                ? Locale::get($key, (array) $args[2], 'en')
                : Locale::choice($key, (int) $args[3], (array) $args[2], 'en');
            if (strpos($english, '##') === 0) {
                return Hook::CONTINUE; // not in English either: stays ##key##
            }
            $value = $english;
            return Hook::ABORT;
        });
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName()
    {
        return __('plugins.generic.articleRankings.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription()
    {
        return __('plugins.generic.articleRankings.description');
    }

    /**
     * @copydoc Plugin::isSitePlugin()
     */
    public function isSitePlugin()
    {
        return false;
    }

    /**
     * Disabling removes the menu item the plugin created itself and the
     * cached rankings. Items an editor added by hand are the editor's and
     * stay (the README asks to remove them as well).
     *
     * @copydoc LazyLoadPlugin::setEnabled()
     */
    public function setEnabled($enabled)
    {
        parent::setEnabled($enabled);
        // The journal the core has just switched the plugin off for (on the
        // command line there is none: the core then changes the site-wide
        // setting, and scripts call removeMenuLink(<journal>) themselves).
        $contextId = (int) $this->getCurrentContextId();
        if (!$enabled && $contextId) {
            $this->removeMenuLink($contextId);
            (new ArticleRankingsCache($contextId))->clearAll();
        }
    }

    // ------------------------------------------------------------------
    //  Plugin gallery
    // ------------------------------------------------------------------

    /**
     * "Settings" leads to the management page; there is no modal.
     *
     * @copydoc Plugin::getActions()
     */
    public function getActions($request, $actionArgs)
    {
        $actions = parent::getActions($request, $actionArgs);
        if (!$this->getEnabled() || !$request->getContext()) {
            return $actions;
        }
        array_unshift($actions, new LinkAction(
            'settings',
            new RedirectAction($request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, self::PAGE, 'manage')),
            __('manager.plugins.settings'),
            null
        ));
        return $actions;
    }

    // ------------------------------------------------------------------
    //  Hooks
    // ------------------------------------------------------------------

    /**
     * Route /rankings and /rankings/<op> to the handler.
     */
    public function callbackLoadHandler($hookName, $args)
    {
        $page = $args[0];
        if ($page !== self::PAGE) {
            return false;
        }
        $handler = &$args[3];
        $handler = new ArticleRankingsHandler($this);
        return true;
    }

    /**
     * An article was published, unpublished or deleted: drop the rendered
     * lists, so an unpublished article leaves the page and the block at once
     * and one published again comes back. The usage snapshot stays; the
     * lists are made again from it (articles first published after the last
     * build appear with the next build).
     *
     * @param string $hookName Publication::publish, Publication::unpublish or Submission::delete
     * @param array $args the submission is the last argument of each
     */
    public function callbackArticleChanged($hookName, $args)
    {
        try {
            $submission = end($args);
            $contextId = is_object($submission) ? (int) $submission->getData('contextId') : 0;
            if ($contextId) {
                $this->getService($contextId)->getCache()->clearLists();
            }
        } catch (\Throwable $e) {
            error_log('articleRankings: ' . $hookName . ': ' . $e->getMessage());
        }
        return false;
    }

    /**
     * The "Article Rankings" entry of the management sidebar (journal
     * managers and site administrators).
     */
    public function addSidebarLink($hookName)
    {
        $request = Application::get()->getRequest();
        if (!$request->getContext() || !$this->canManage($request)) {
            return false;
        }
        $templateMgr = TemplateManager::getManager($request);
        $menu = $templateMgr->getState('menu');
        if (!is_array($menu) || isset($menu['articleRankings'])) {
            return false;
        }
        $router = $request->getRouter();
        $current = ($router && method_exists($router, 'getRequestedPage')) ? $router->getRequestedPage($request) : '';
        $menu['articleRankings'] = [
            'name' => __('plugins.generic.articleRankings.menuTitle'),
            'url' => $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, self::PAGE, 'manage'),
            'isCurrent' => $current === self::PAGE,
            'icon' => 'Statistics', // OJS 3.5 side menu; 3.4 shows text entries only
        ];
        $templateMgr->setState(['menu' => $menu]);
        return false;
    }

    /**
     * Frontend: the block's stylesheet and script when the block is placed.
     */
    public function callbackTemplateDisplay($hookName, $args)
    {
        $templateMgr = $args[0];
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context) {
            return false;
        }
        // Before the page prints anything: a rebuild due after this page
        // must not keep the visitor waiting (see holdResponseIfDue()).
        $this->getService($context->getId())->holdResponseIfDue();
        static $blockAssets = false;
        if (!$blockAssets && in_array('articlerankingsblockplugin', (array) $context->getData('sidebar'), true)) {
            $blockAssets = true;
            $this->addStyles($templateMgr, $request);
            $this->addScript($templateMgr, $request);
        }
        return false;
    }

    /**
     * Register the frontend script (theme accent colour; page and block).
     */
    public function addScript($templateMgr, $request)
    {
        $templateMgr->addJavaScript(
            'articleRankings',
            $this->getAssetUrl($request, 'js/articleRankings.js'),
            ['contexts' => 'frontend']
        );
    }

    /**
     * Register the frontend stylesheet (page and block share it).
     */
    public function addStyles($templateMgr, $request)
    {
        $templateMgr->addStyleSheet(
            'articleRankings',
            $this->getAssetUrl($request, 'css/articleRankings.css'),
            ['contexts' => 'frontend']
        );
    }

    /**
     * URL of a plugin asset with a cache-busting stamp: the release from
     * version.xml plus the file time (OJS adds only its own version, which
     * does not change when the plugin is updated).
     *
     * @param \PKP\core\PKPRequest $request
     * @param string $path relative to the plugin folder
     */
    public function getAssetUrl($request, $path): string
    {
        static $release = null;
        if ($release === null) {
            $info = VersionCheck::parseVersionXML($this->getPluginPath() . '/version.xml');
            $release = ($info && !empty($info['release'])) ? $info['release'] : '1';
        }
        $file = $this->getPluginPath() . '/' . $path;
        $stamp = $release . (is_file($file) ? '.' . filemtime($file) : '');
        return $request->getBaseUrl() . '/' . $file . '?v=' . $stamp;
    }

    /**
     * The menu item type offered in Settings > Website > Navigation Menus.
     */
    public function addNavigationMenuItemTypes($hookName, $args)
    {
        $types = &$args[0];
        $types[self::NMI_TYPE] = [
            'title' => __('plugins.generic.articleRankings.navMenuItem.title'),
            'description' => __('plugins.generic.articleRankings.navMenuItem.description'),
        ];
        return false;
    }

    /**
     * URL and visibility of our menu item type at render time.
     */
    public function setNavigationMenuItemDisplaySettings($hookName, $args)
    {
        $item = $args[0];
        if ($item->getType() !== self::NMI_TYPE) {
            return false;
        }
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $item->setIsDisplayed((bool) $context);
        if ($context) {
            $item->setUrl($request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, self::PAGE));
        }
        return false;
    }

    // ------------------------------------------------------------------
    //  Settings
    // ------------------------------------------------------------------

    /**
     * @return array setting => default
     */
    public function getDefaultSettings(): array
    {
        return [
            'pageTitle' => [],          // locale => text; empty = translated default
            'view' => 'table',
            'look' => 'colorful',       // colorful | plain
            'accentColor' => '',        // '' = from the theme
            'listLength' => 20,
            'tabs' => self::TABS,
            'defaultTab' => 'read',
            'defaultPeriod' => 'all',
            'showFilters' => 1,
            'cacheHours' => 24,
            'autoMenu' => 0,
            'blockTab' => 'read',
            'blockPeriod' => 'all',
            'blockCount' => 5,
        ];
    }

    /**
     * A setting, validated, with its default.
     */
    public function getSettingValue($contextId, string $name)
    {
        $defaults = $this->getDefaultSettings();
        $value = $this->getSetting($contextId, $name);
        return $this->sanitizeSetting($name, $value === null ? $defaults[$name] : $value);
    }

    /**
     * @return array every setting, validated
     */
    public function getAllSettings($contextId): array
    {
        $out = [];
        foreach (array_keys($this->getDefaultSettings()) as $name) {
            $out[$name] = $this->getSettingValue($contextId, $name);
        }
        return $out;
    }

    /**
     * Clamp a setting value to what the plugin accepts.
     */
    public function sanitizeSetting(string $name, $value)
    {
        $defaults = $this->getDefaultSettings();
        switch ($name) {
            case 'pageTitle':
                $out = [];
                if (is_array($value)) {
                    foreach ($value as $locale => $text) {
                        $text = trim(strip_tags((string) $text));
                        if ($text !== '' && preg_match('/^[a-zA-Z@_]{2,15}$/', (string) $locale)) {
                            $out[$locale] = mb_substr($text, 0, 120);
                        }
                    }
                }
                return $out;
            case 'view':
                return in_array($value, self::VIEWS, true) ? $value : 'table';
            case 'look':
                return $value === 'plain' ? 'plain' : 'colorful';
            case 'accentColor':
                return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) ? strtolower($value) : '';
            case 'listLength':
                return in_array((int) $value, self::LIST_LENGTHS, true) ? (int) $value : 20;
            case 'tabs':
                $value = is_array($value) ? array_values(array_intersect(self::TABS, $value)) : self::TABS;
                return $value ?: self::TABS;
            case 'defaultTab':
            case 'blockTab':
                return in_array($value, self::TABS, true) ? $value : 'read';
            case 'defaultPeriod':
            case 'blockPeriod':
                return in_array($value, self::PERIODS, true) ? $value : 'all';
            case 'cacheHours':
                return in_array((int) $value, self::CACHE_HOURS, true) ? (int) $value : 24;
            case 'blockCount':
                return max(3, min(10, (int) $value));
            case 'showFilters':
            case 'autoMenu':
                return $value ? 1 : 0;
        }
        return $defaults[$name] ?? null;
    }

    /**
     * Page title in the interface language: the editor's text for that
     * language, else the translated default.
     *
     * OJS does not touch plugin settings when a site is upgraded from 3.3:
     * titles saved there keep keys such as "tr_TR" or "pt_PT", while the
     * journal now uses "tr" or "pt". Such a title is found by its language
     * part, unless that key is a language of the journal in its own right
     * ("pt_BR" stays Brazilian Portuguese). The management page shows the
     * title it finds, and saving stores it under the new key, so a Save
     * without changes keeps every title.
     *
     * @param \PKP\context\Context $context
     */
    public function getPageTitle($context, ?string $locale = null): string
    {
        $titles = $this->getSettingValue($context->getId(), 'pageTitle');
        $locale = $locale ?? Locale::getLocale();
        if (!empty($titles[$locale])) {
            return $titles[$locale];
        }
        $own = array_merge((array) $context->getSupportedLocales(), (array) $context->getSupportedFormLocales());
        $language = strtok($locale, '_@');
        $script = strpos($locale, '@') !== false ? substr($locale, strpos($locale, '@')) : '';
        foreach ($titles as $key => $text) {
            $key = (string) $key;
            if ($text === '' || in_array($key, $own, true) || strtok($key, '_@') !== $language) {
                continue;
            }
            if ($script !== '' && substr($key, -strlen($script)) !== $script) {
                continue; // sr@latin never takes the Cyrillic title
            }
            // "tr_TR" for "tr", "pt_PT" for "pt", "sr_RS@latin" for "sr@latin" ...
            if (strpos($locale, '_') === false || strpos($key, $locale) === 0) {
                return $text;
            }
        }
        return $this->getDefaultPageTitle($locale);
    }

    /**
     * The shipped default title in a given language (falls back to English).
     */
    public function getDefaultPageTitle(string $locale): string
    {
        $key = 'plugins.generic.articleRankings.defaultTitle';
        $text = __($key, [], $locale);
        if ($text === '' || strpos($text, '##') === 0) {
            $text = __($key, [], 'en');
        }
        return $text;
    }

    // ------------------------------------------------------------------
    //  Primary menu link
    // ------------------------------------------------------------------

    /**
     * Is an item of our type placed in the primary menu?
     *
     * @return int|null its id
     */
    public function findMenuLink($contextId): ?int
    {
        $menus = DAORegistry::getDAO('NavigationMenuDAO')->getByArea((int) $contextId, 'primary')->toArray();
        $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
        foreach ($menus as $menu) {
            foreach ($itemDao->getByMenuId((int) $menu->getId())->toArray() as $item) {
                if ($item->getType() === self::NMI_TYPE) {
                    return (int) $item->getId();
                }
            }
        }
        return null;
    }

    /**
     * Append a link to the end of the primary menu, once. Nothing happens
     * when an item of our type is already there.
     *
     * @param \PKP\context\Context|int $context the journal or its id
     * @return bool true when an item was created
     */
    public function addMenuLink($context): bool
    {
        $context = $this->journal($context);
        if (!$context) {
            return false;
        }
        $contextId = (int) $context->getId();
        if ($this->findMenuLink($contextId)) {
            return false;
        }
        $menus = DAORegistry::getDAO('NavigationMenuDAO')->getByArea($contextId, 'primary')->toArray();
        if (empty($menus)) {
            return false;
        }
        $menu = $menus[0];

        $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
        $item = $itemDao->newDataObject();
        $item->setType(self::NMI_TYPE);
        $item->setContextId($contextId);
        $item->setPath('');
        $locales = $context->getSupportedLocales() ?: [$context->getPrimaryLocale()];
        foreach ($locales as $locale) {
            $item->setTitle($this->getPageTitle($context, $locale), $locale);
        }
        $itemId = (int) $itemDao->insertObject($item);

        $assignmentDao = DAORegistry::getDAO('NavigationMenuItemAssignmentDAO');
        $seq = 0;
        foreach ($assignmentDao->getByMenuIdAndParentId((int) $menu->getId(), 0)->toArray() as $existing) {
            $seq = max($seq, (int) $existing->getSequence() + 1);
        }
        $assignment = $assignmentDao->newDataObject();
        $assignment->setMenuId((int) $menu->getId());
        $assignment->setMenuItemId($itemId);
        $assignment->setParentId(null); // top level: 0 on OJS 3.4, NULL on 3.5
        $assignment->setSequence($seq);
        $assignmentDao->insertObject($assignment);

        $this->updateSetting($contextId, 'autoMenuItemId', $itemId, 'int');
        return true;
    }

    /**
     * Remove the item this plugin created (never one an editor added).
     * Takes the journal or its id, like addMenuLink().
     *
     * @param \PKP\context\Context|int $context
     * @return bool true when an item was removed
     */
    public function removeMenuLink($context): bool
    {
        $contextId = is_object($context) ? (int) $context->getId() : (int) $context;
        if (!$contextId) {
            return false;
        }
        $itemId = (int) $this->getSetting($contextId, 'autoMenuItemId');
        if (!$itemId) {
            return false;
        }
        $removed = false;
        $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
        $item = $itemDao->getById($itemId);
        if ($item && $item->getType() === self::NMI_TYPE && (int) $item->getContextId() === $contextId) {
            $itemDao->unCacheRelatedNavigationMenus($itemId);
            DAORegistry::getDAO('NavigationMenuItemAssignmentDAO')->deleteByMenuItemId($itemId);
            $itemDao->deleteById($itemId);
            $removed = true;
        }
        $this->updateSetting($contextId, 'autoMenuItemId', 0, 'int');
        return $removed;
    }

    /**
     * @param \PKP\context\Context|int $context a journal or its id
     */
    private function journal($context): ?\PKP\context\Context
    {
        if (is_object($context)) {
            return $context;
        }
        return (int) $context ? Application::getContextDAO()->getById((int) $context) : null;
    }

    /**
     * The page title changed: the menu item this plugin created follows,
     * in each language where nobody renamed the item in the menu editor.
     *
     * @param \PKP\context\Context $context
     * @param array $previous locale => page title before the change
     */
    public function updateMenuLinkTitle($context, array $previous): void
    {
        $contextId = (int) $context->getId();
        $itemId = (int) $this->getSetting($contextId, 'autoMenuItemId');
        if (!$itemId) {
            return;
        }
        $itemDao = DAORegistry::getDAO('NavigationMenuItemDAO');
        $item = $itemDao->getById($itemId);
        if (!$item || $item->getType() !== self::NMI_TYPE || (int) $item->getContextId() !== $contextId) {
            return;
        }
        $changed = false;
        foreach ($previous as $locale => $old) {
            $new = $this->getPageTitle($context, $locale);
            if ($new !== $old && (string) $item->getTitle($locale) === $old) {
                $item->setTitle($new, $locale);
                $changed = true;
            }
        }
        if ($changed) {
            $itemDao->updateObject($item);
            $itemDao->unCacheRelatedNavigationMenus($itemId);
        }
    }

    // ------------------------------------------------------------------
    //  Background refresh
    // ------------------------------------------------------------------

    /**
     * Secret of the journal's refresh URL (created on first use; never
     * shown in the interface).
     */
    public function getRefreshKey($contextId): string
    {
        $key = (string) $this->getSetting($contextId, 'refreshKey');
        if (strlen($key) < 32) {
            $key = bin2hex(random_bytes(16));
            $this->updateSetting($contextId, 'refreshKey', $key, 'string');
        }
        return $key;
    }

    /**
     * Ask this site to rebuild the rankings in a separate request and do
     * not wait for it ("fire and forget"). Used where PHP cannot close the
     * visitor's connection early (mod_php, CGI).
     *
     * The target never comes from the request (Host, X-Forwarded-Host): it
     * is the host of base_url[<journal>] or base_url in config.inc.php, and
     * only when that host is this server (a loopback address, or the
     * address this request arrived on). Anything else, and any failure,
     * returns false: the caller then builds in this process. The secret
     * travels in a header, not in the address, so access logs do not hold it.
     *
     * @return bool true when the refresh request was accepted or is running
     */
    public function requestRefresh($contextId): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || (int) $context->getId() !== (int) $contextId) {
            return false;
        }

        $override = Config::getVar('general', 'base_url[' . $context->getPath() . ']');
        $configured = $override ?: Config::getVar('general', 'base_url');
        $base = parse_url((string) $configured);
        if (empty($base['host']) || !$this->isThisServer($base['host'])) {
            return false;
        }
        $https = strtolower($base['scheme'] ?? '') === 'https';
        $port = isset($base['port']) ? (int) $base['port'] : ($https ? 443 : 80);

        // The path is the path of that base_url, followed by what the router
        // appends to its base for this operation (script name, journal path,
        // URL locale, page, operation; OJS's own rules for restful URLs and
        // journal base_url overrides). The routed address begins with the
        // request's base, which comes from the Host / X-Forwarded-Host
        // header: that part is cut off and checked, never used.
        $routed = $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, self::PAGE, 'refresh');
        $routedBase = $override ?: $request->getBaseUrl();
        if (strpos($routed, $routedBase) !== 0) {
            return false;
        }
        $tail = substr($routed, strlen($routedBase));
        // "@" for URL locales such as sr@latin (the core puts the locale in unencoded)
        if (!preg_match('#^/[A-Za-z0-9._~%@/-]*/refresh$#', $tail)) {
            return false;
        }
        $path = rtrim($base['path'] ?? '', '/') . $tail;

        $stream = stream_context_create(['ssl' => [
            // The request goes to this very server; its certificate may not
            // validate from inside (local CA, internal address).
            'verify_peer' => false, 'verify_peer_name' => false,
        ]]);
        $socket = @stream_socket_client(
            ($https ? 'ssl://' : 'tcp://') . $base['host'] . ':' . $port,
            $errno,
            $errstr,
            2,
            STREAM_CLIENT_CONNECT,
            $stream
        );
        if (!$socket) {
            return false;
        }
        $host = $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        @fwrite($socket, "GET {$path} HTTP/1.1\r\nHost: {$host}\r\nX-ArticleRankings-Key: " . $this->getRefreshKey($contextId)
            . "\r\nUser-Agent: ArticleRankings-Refresh\r\nConnection: Close\r\n\r\n");
        // The refresh request answers "202" before it builds. No answer
        // within the timeout means it is still starting or building.
        stream_set_timeout($socket, 3);
        $status = @fgets($socket, 64);
        $meta = stream_get_meta_data($socket);
        fclose($socket);
        if ($status === false || $status === '') {
            return !empty($meta['timed_out']);
        }
        return (bool) preg_match('#^HTTP/\S+\s+202\b#', $status);
    }

    /**
     * Does a host name or address point at this server?
     */
    private function isThisServer(string $host): bool
    {
        $host = trim(strtolower($host), '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (array) @gethostbynamel($host);
        // Set by the web server from the connection, not from a header.
        $own = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        foreach ($addresses as $address) {
            if ($address === $own || $address === '::1' || strpos($address, '127.') === 0) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------
    //  Helpers
    // ------------------------------------------------------------------

    public function getService($contextId): ArticleRankingsService
    {
        static $services = [];
        if (!isset($services[$contextId])) {
            $services[$contextId] = new ArticleRankingsService($this, (int) $contextId);
        }
        return $services[$contextId];
    }

    /**
     * Journal managers (the Journal manager and Journal editor groups) and
     * site administrators.
     *
     * @param \PKP\core\PKPRequest $request
     */
    public function canManage($request): bool
    {
        $user = $request->getUser();
        $context = $request->getContext();
        if (!$user || !$context) {
            return false;
        }
        return $user->hasRole([Role::ROLE_ID_MANAGER], $context->getId()) || Validation::isSiteAdmin();
    }

    // ------------------------------------------------------------------
    //  Page title: shown exactly once on any theme
    // ------------------------------------------------------------------

    /**
     * Register the |arnk_title_heading modifier used by the public page.
     * If registration fails the page template still renders its own h1.
     *
     * @param \APP\template\TemplateManager $templateMgr
     */
    public function registerHeadingModifier($templateMgr): void
    {
        try {
            if (!isset($templateMgr->registered_plugins['modifier']['arnk_title_heading'])) {
                $templateMgr->registerPlugin('modifier', 'arnk_title_heading', [$this, 'smartyTitleHeading']);
            }
        } catch (\Throwable $e) {
            error_log('articleRankings: could not register arnk_title_heading: ' . $e->getMessage());
        }
    }

    /**
     * Smarty modifier: which heading should the public page print for its
     * title, given the theme header HTML? Some themes show the page title
     * in their header, some carry their own h1 (a site logo), most neither.
     *  0 — none: the header already shows the title as a visible heading;
     *  2 — h2: the header has another visible h1, so the page keeps one h1;
     *  1 — h1: everything else, and any doubt (empty header, an error), so
     *      the page is never left without a title.
     * No theme names: the rendered header is read as it is.
     *
     * @param mixed $html  rendered theme header
     * @param mixed $title the page title
     * @return int 0, 1 or 2
     */
    public function smartyTitleHeading($html, $title = ''): int
    {
        try {
            $want = self::normalizeHeadingText($title);
            $html = is_scalar($html) ? (string) $html : '';
            if ($want === '' || $html === '') {
                return 1;
            }
            if (!preg_match_all('#<h([1-6])\b([^>]*)>(.*?)</h\1\s*>#is', $html, $headings, PREG_SET_ORDER)) {
                return 1;
            }
            $otherH1 = false;
            foreach ($headings as $heading) {
                if (self::isHiddenHeading($heading[2])) {
                    continue;
                }
                if (self::normalizeHeadingText($heading[3]) === $want) {
                    return 0;
                }
                if ($heading[1] === '1') {
                    $otherH1 = true;
                }
            }
            return $otherH1 ? 2 : 1;
        } catch (\Throwable $e) {
            return 1;
        }
    }

    /**
     * Is a heading hidden from view (screen-reader-only class, the hidden
     * attribute or aria-hidden)? Such a heading does not count as shown.
     */
    private static function isHiddenHeading(string $attributes): bool
    {
        if (preg_match('/aria-hidden\s*=\s*["\']?true/i', $attributes)) {
            return true;
        }
        $classes = '';
        if (preg_match('/\bclass\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $attributes, $m)) {
            $classes = $m[3] ?? $m[2];
            $attributes = str_replace($m[0], '', $attributes);
        }
        if (preg_match('/(^|\s)hidden(\s|=|$)/i', $attributes)) {
            return true;
        }
        foreach (preg_split('/\s+/', strtolower($classes), -1, PREG_SPLIT_NO_EMPTY) as $class) {
            if (in_array($class, ['sr-only', 'visually-hidden', 'visuallyhidden', 'screen-reader-text', 'd-none'], true)
                || strpos($class, 'screen_reader') !== false || strpos($class, 'screen-reader') !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Heading text for comparison: tags stripped, entities decoded,
     * whitespace collapsed, case folded.
     */
    private static function normalizeHeadingText($text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text)); // null on broken UTF-8
        return mb_strtolower($text, 'UTF-8');
    }
}
