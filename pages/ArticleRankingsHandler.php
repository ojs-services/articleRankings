<?php
/**
 * @file plugins/generic/articleRankings/pages/ArticleRankingsHandler.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsHandler
 * @brief /rankings (public page) and /rankings/manage (management page).
 *
 * Operations:
 *   index    public ranking page (GET, everyone the journal is open to)
 *   manage   settings + live preview in the management area
 *   preview  HTML fragment for the live preview (GET, draft settings)
 *   save     store settings (POST + CSRF)
 *   rebuild  refresh the cache now (POST + CSRF)
 *   refresh  background rebuild requested by the site itself (secret key)
 */


namespace APP\plugins\generic\articleRankings\pages;

use APP\handler\Handler;
use APP\notification\NotificationManager;
use APP\plugins\generic\articleRankings\ArticleRankingsPlugin;
use APP\plugins\generic\articleRankings\classes\ArticleRankingsDataSource;
use APP\plugins\generic\articleRankings\classes\ArticleRankingsPresenter;
use APP\template\TemplateManager;
use PKP\core\PKPApplication;
use PKP\plugins\Hook;
use PKP\security\authorization\ContextRequiredPolicy;
use PKP\security\authorization\PolicySet;
use PKP\security\authorization\RoleBasedHandlerOperationPolicy;
use PKP\security\Role;

class ArticleRankingsHandler extends Handler {

	/** @var ArticleRankingsPlugin */
	private $_plugin;

	/** Management operations */
	const MANAGE_OPS = array('manage', 'preview', 'save', 'rebuild', 'status');

	public function __construct(ArticleRankingsPlugin $plugin) {
		parent::__construct();
		$this->_plugin = $plugin;
		$this->addRoleAssignment(array(Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER), self::MANAGE_OPS);
	}

	/**
	 * @copydoc PKPHandler::authorize()
	 */
	public function authorize($request, &$args, $roleAssignments) {
		$this->addPolicy(new ContextRequiredPolicy($request));

		$router = $request->getRouter();
		$op = ($router && method_exists($router, 'getRequestedOp')) ? $router->getRequestedOp($request) : '';
		if (in_array($op, self::MANAGE_OPS, true)) {
			$rolePolicy = new PolicySet(PolicySet::COMBINING_PERMIT_OVERRIDES);
			foreach ($roleAssignments as $role => $operations) {
				$rolePolicy->addPolicy(new RoleBasedHandlerOperationPolicy($request, $role, $operations));
			}
			$this->addPolicy($rolePolicy);
			if ($op === 'manage') $this->_isBackendPage = true;
		} else {
			// The public page and the refresh request have no role requirement.
			$this->markRoleAssignmentsChecked();
			// The refresh request is the site calling itself; a journal
			// open to members only must not send it to the login page.
			if ($op === 'refresh') $this->_enforceRestrictedSite = false;
		}
		return parent::authorize($request, $args, $roleAssignments);
	}

	// ------------------------------------------------------------------
	//  Public page
	// ------------------------------------------------------------------

	/**
	 * The ranking page.
	 */
	public function index($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$settings = $plugin->getAllSettings($context->getId());
		$service = $plugin->getService($context->getId());

		$this->setupTemplate($request);
		$templateMgr = TemplateManager::getManager($request);
		$plugin->addStyles($templateMgr, $request);
		$plugin->addScript($templateMgr, $request);
		// Filter combinations are for people, not for search indexes.
		if ($request->getQueryArray()) {
			// Only this page with query parameters; article, issue and archive pages are untouched.
			$templateMgr->addHeader('articleRankingsRobots', '<meta name="robots" content="noindex, follow">');
		}

		$title = $plugin->getPageTitle($context);
		// Never make a visitor wait for the aggregate query: without a
		// snapshot the page says so, the build runs after this response
		// and the page reloads itself a little later.
		$snapshot = $service->getSnapshot(false);
		$model = null;
		$unavailable = false;
		if (!$snapshot) {
			// Reload only while a build may still come; after a failure the
			// page says so and leaves the server alone until the next attempt.
			$status = $service->getBuildStatus();
			$unavailable = !$status['running'] && $status['retryAt'] > time();
			if (!$unavailable) {
				$templateMgr->addHeader('articleRankingsRefresh', '<meta http-equiv="refresh" content="20">');
			}
		}
		if ($snapshot) {
			$presenter = $this->_presenter($service);
			$filters = $service->getFilterOptions($snapshot);
			$query = $presenter->validateQuery($request->getQueryArray(), $settings, $snapshot, $filters);
			$model = $presenter->build($request, $settings, $snapshot, $query, $filters);
		}

		$templateMgr->assign(array(
			'arnkTitle'   => $title,
			'arnk'        => $model,
			'arnkUnavailable' => $unavailable,
			'arnkBreadcrumbs' => $this->_themeShowsBreadcrumbs(),
			'arnkPartial' => $plugin->getTemplateResource('frontend/rankings.tpl'),
			'arnkViewTpl' => $model ? $plugin->getTemplateResource('frontend/views/' . $model['view'] . '.tpl') : null,
			'arnkCanManage' => $plugin->canManage($request),
			'arnkManageUrl' => $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'manage'),
		));
		$plugin->registerHeadingModifier($templateMgr);
		return $templateMgr->display($plugin->getTemplateResource('frontend/page.tpl'));
	}

	/**
	 * Rebuild requested by the site itself (see requestRefresh()). Answers
	 * at once and builds afterwards, only when the snapshot is missing or
	 * expired and no other build runs. Requires the journal's secret key.
	 */
	public function refresh($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		header('Cache-Control: no-store');
		header('X-Robots-Tag: noindex'); // an internal endpoint, not a page
		// The key travels in a header (never in the address, so never in access logs).
		$given = isset($_SERVER['HTTP_X_ARTICLERANKINGS_KEY']) ? $_SERVER['HTTP_X_ARTICLERANKINGS_KEY'] : '';
		if (!is_string($given) || $given === '' || !hash_equals($plugin->getRefreshKey($context->getId()), $given)) {
			$this->_status(403);
			return '';
		}
		ignore_user_abort(true);
		if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
		$this->_status(202);
		header('Content-Type: text/plain; charset=utf-8');
		header('Content-Length: 2');
		header('Connection: close');
		echo 'ok';
		while (ob_get_level() > 0) @ob_end_flush();
		@flush();
		if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
		$plugin->getService($context->getId())->rebuildIfNeeded();
		return null;
	}

	// ------------------------------------------------------------------
	//  Management
	// ------------------------------------------------------------------

	/**
	 * Settings and live preview.
	 */
	public function manage($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$contextId = $context->getId();
		$settings = $plugin->getAllSettings($contextId);
		$service = $plugin->getService($contextId);

		$this->setupTemplate($request);
		$templateMgr = TemplateManager::getManager($request);
		$base = $request->getBaseUrl() . '/' . $plugin->getPluginPath();
		$templateMgr->addStyleSheet('articleRankings', $plugin->getAssetUrl($request, 'css/articleRankings.css'), array('contexts' => 'backend'));
		$templateMgr->addStyleSheet('articleRankingsManage', $plugin->getAssetUrl($request, 'css/manage.css'), array('contexts' => 'backend'));
		$templateMgr->addJavaScript('articleRankingsManage', $plugin->getAssetUrl($request, 'js/manage.js'), array('contexts' => 'backend'));

		$snapshot = $service->getSnapshot(false);
		$previewHtml = '';
		if ($snapshot) {
			$previewHtml = $this->_renderPreview($request, $settings, $snapshot, array(
				'tab' => $settings['defaultTab'], 'period' => $settings['defaultPeriod'],
			));
		}

		// Page title boxes: one per journal language, the stored text or
		// the shipped default of that language.
		$titleFields = array();
		foreach ($this->_titleLocales($context) as $locale => $name) {
			$titleFields[] = array(
				'locale' => $locale,
				'name'   => $name,
				'value'  => $plugin->getPageTitle($context, $locale),
			);
		}

		$presenter = $this->_presenter($service);
		$currentYear = (int) date('Y');
		$periodChoices = array();
		foreach (ArticleRankingsPlugin::PERIODS as $key) {
			$periodChoices[$key] = $presenter->periodLabel($key, $currentYear);
		}
		$previewPeriods = $periodChoices;
		if ($snapshot) {
			$previewPeriods = array();
			foreach ($service->getPeriods($snapshot) as $key) {
				$previewPeriods[$key] = $presenter->periodLabel($key, $currentYear);
			}
		}
		$tabChoices = array();
		foreach (ArticleRankingsPlugin::TABS as $key) {
			$tabChoices[$key] = __('plugins.generic.articleRankings.tab.' . $key);
		}

		$dispatcher = $request->getDispatcher();
		$templateMgr->assign(array(
			'pageTitle'      => __('plugins.generic.articleRankings.menuTitle'),
			'arnkSettings'   => $settings,
			'arnkViews'      => ArticleRankingsPlugin::VIEWS,
			'arnkLengths'    => ArticleRankingsPlugin::LIST_LENGTHS,
			'arnkHours'      => ArticleRankingsPlugin::CACHE_HOURS,
			'arnkTabs'       => $tabChoices,
			'arnkTabsOn'     => array_fill_keys($settings['tabs'], true) + array_fill_keys(ArticleRankingsPlugin::TABS, false),
			'arnkPeriods'    => $periodChoices,
			'arnkPreviewPeriods' => $previewPeriods,
			'arnkTitleFields' => $titleFields,
			'arnkPreviewHtml' => $previewHtml,
			'arnkThumbTpl'   => $plugin->getTemplateResource('manage/thumb.tpl'),
			'arnkHasSnapshot' => (bool) $snapshot,
			'arnkStatusLine' => $this->_statusLine($snapshot, $settings),
			'arnkBuild'      => $this->_buildNotice($service),
			'arnkStatusUrl'  => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'status'),
			'arnkMenuLink'   => (bool) $plugin->findMenuLink($contextId),
			'arnkMenusUrl'   => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, 'management', 'settings', array('website'), null, 'setup/navigationMenus'),
			'arnkSidebarUrl' => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, 'management', 'settings', array('website'), null, 'appearance/sidebar'),
			'arnkPublicUrl'  => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE),
			'arnkSaveUrl'    => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'save'),
			'arnkRebuildUrl' => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'rebuild'),
			'arnkPreviewUrl' => $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'preview'),
			'arnkCsrfToken'  => $this->_csrfToken($request),
			'arnkPluginUrl'  => $base,
		));
		return $templateMgr->display($plugin->getTemplateResource('manage/manage.tpl'));
	}

	/**
	 * Live preview fragment for draft (unsaved) settings.
	 */
	public function preview($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$service = $plugin->getService($context->getId());
		$snapshot = $service->getSnapshot(false);
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store');
		if (!$snapshot) {
			return '<p class="arnk-manage-empty">' . htmlspecialchars(__('plugins.generic.articleRankings.manage.building')) . '</p>';
		}
		$settings = $this->_draftSettings($request->getUserVar('s'), $plugin->getAllSettings($context->getId()));
		$this->setupTemplate($request);
		return $this->_renderPreview($request, $settings, $snapshot, array(
			'tab'    => $request->getUserVar('tab'),
			'period' => $request->getUserVar('period'),
		));
	}

	/**
	 * Store the settings (POST + CSRF) and return to the management page.
	 */
	public function save($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$contextId = $context->getId();
		$manageUrl = $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'manage');
		if (!$request->isPost() || !$request->checkCSRF()) {
			// An expired form (the session token changes) must not look saved.
			if ($request->isPost()) $this->_notify($request, __('form.csrfInvalid'), 'error');
			$request->redirectUrl($manageUrl);
			return;
		}

		$current = $plugin->getAllSettings($contextId);
		$previousTitles = array();
		foreach (array_keys($this->_titleLocales($context)) as $locale) {
			$previousTitles[$locale] = $plugin->getPageTitle($context, $locale);
		}
		$settings = $this->_draftSettings($request->getUserVar('s'), $current);

		// Page title: store only what differs from the shipped default.
		$titles = array();
		foreach ((array) $settings['pageTitle'] as $locale => $text) {
			if ($text !== $plugin->getDefaultPageTitle($locale)) $titles[$locale] = $text;
		}
		$settings['pageTitle'] = $titles;

		foreach ($settings as $name => $value) {
			$type = is_array($value) ? 'object' : (is_int($value) ? 'int' : 'string');
			$plugin->updateSetting($contextId, $name, $value, $type);
		}

		// The automatic menu link is created once when switched on and
		// removed (only the one we created) when switched off.
		if ($settings['autoMenu'] && !$current['autoMenu']) {
			$plugin->addMenuLink($context);
		} elseif (!$settings['autoMenu'] && $current['autoMenu']) {
			$plugin->removeMenuLink($contextId);
		} else {
			$plugin->updateMenuLinkTitle($context, $previousTitles);
		}

		$plugin->getService($contextId)->getCache()->clearLists();
		$this->_notify($request, __('plugins.generic.articleRankings.manage.saved'));
		$request->redirectUrl($manageUrl);
	}

	/**
	 * Refresh the cache now (POST + CSRF). The build runs after this
	 * response; the management page follows it (status()) and shows the
	 * result. A build that is running already is followed the same way.
	 */
	public function rebuild($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$manageUrl = $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, 'manage');
		if ($request->isPost() && $request->checkCSRF()) {
			$plugin->getService($context->getId())->requestRebuild();
			// The redirect is complete with its headers: the browser follows
			// it at once, also where the build then runs in this process.
			header('Content-Length: 0');
			if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
		} elseif ($request->isPost()) {
			$this->_notify($request, __('form.csrfInvalid'), 'error');
		}
		$request->redirectUrl($manageUrl);
	}

	/**
	 * State of a refresh, for the management page while it follows one
	 * (JSON). "since" is the time the page started following: a snapshot
	 * built or a failure recorded after it is the result.
	 */
	public function status($args, $request) {
		$plugin = $this->_plugin;
		$context = $request->getContext();
		$service = $plugin->getService($context->getId());
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		$since = $request->getUserVar('since');
		$since = is_scalar($since) ? (int) $since : 0;

		// A server that answers one request at a time builds here (see runDeferredBuild()).
		$service->runDeferredBuild(true);
		$out = array('running' => $service->isRefreshing(), 'error' => false, 'message' => '', 'status' => '');
		if ($out['running']) {
			$notice = $this->_buildNotice($service);
			$out['message'] = $notice ? $notice['message'] : '';
			return json_encode($out);
		}
		$meta = $service->getCache()->getMeta();
		$status = $service->getBuildStatus();
		if ($meta && (int) $meta['builtAt'] >= $since) {
			$out['message'] = ArticleRankingsPresenter::countText('plugins.generic.articleRankings.manage.rebuilt', (int) $meta['count'], array(
				'articles' => ArticleRankingsPresenter::formatNumber((int) $meta['count']),
				'ms'       => ArticleRankingsPresenter::formatNumber(isset($meta['buildMs']) ? (int) $meta['buildMs'] : 0),
			));
		} elseif ($status['failures'] && $status['failedAt'] >= $since) {
			$notice = $this->_buildNotice($service);
			$out['error'] = true;
			$out['message'] = $notice ? $notice['message'] : '';
		} else {
			$out['error'] = true;
			$out['message'] = __('plugins.generic.articleRankings.manage.rebuildNotStarted');
		}
		$out['status'] = $this->_statusLine($meta, $plugin->getAllSettings($context->getId()));
		return json_encode($out);
	}

	// ------------------------------------------------------------------
	//  Helpers
	// ------------------------------------------------------------------

	/**
	 * Does the active theme show breadcrumbs on its own pages? Many themes
	 * leave them out; including the core component there gives an unstyled
	 * numbered list. The file OJS renders
	 * for the theme's "About the journal" page is resolved the way OJS
	 * resolves templates (core folders, then the themes' overrides through
	 * TemplateResource::getFilename) and checked for the component.
	 *
	 * @return bool
	 */
	private function _themeShowsBreadcrumbs() {
		$template = 'frontend/pages/about.tpl';
		$filePath = null;
		foreach (array('templates', 'lib/pkp/templates') as $dir) {
			$filePath = $dir . '/' . $template;
			if (file_exists($filePath)) break;
		}
		Hook::call('TemplateResource::getFilename', array(&$filePath, $template));
		return $filePath && is_readable($filePath)
			&& strpos((string) file_get_contents($filePath), 'frontend/components/breadcrumbs.tpl') !== false;
	}

	/**
	 * Languages of the page title boxes: the journal's form languages.
	 *
	 * @param Context $context
	 * @return array locale => language name
	 */
	private function _titleLocales($context) {
		$locales = $context->getSupportedFormLocales();
		if (empty($locales)) $locales = array($context->getPrimaryLocale());
		$names = (new ArticleRankingsDataSource())->getLocaleNames($locales);
		$out = array();
		foreach ($locales as $locale) $out[$locale] = isset($names[$locale]) ? $names[$locale] : $locale;
		return $out;
	}

	/**
	 * "Last refreshed ..." line of the management page.
	 *
	 * @param array|null $snapshot core or meta
	 * @param array $settings
	 * @return string plain text
	 */
	private function _statusLine($snapshot, $settings) {
		if (!$snapshot) return __('plugins.generic.articleRankings.manage.building');
		return ArticleRankingsPresenter::countText('plugins.generic.articleRankings.manage.status', (int) $snapshot['count'], array(
			'updated'  => ArticleRankingsPresenter::formatDateTime((int) $snapshot['builtAt']),
			'articles' => ArticleRankingsPresenter::formatNumber((int) $snapshot['count']),
			'ms'       => ArticleRankingsPresenter::formatNumber(isset($snapshot['buildMs']) ? (int) $snapshot['buildMs'] : 0),
			'next'     => ArticleRankingsPresenter::formatDateTime((int) $snapshot['builtAt'] + (int) $settings['cacheHours'] * 3600),
		));
	}

	/**
	 * A running or failed build, for the management page.
	 *
	 * @param ArticleRankingsService $service
	 * @return array|null ['running' => bool, 'message' => string, 'since' => int]
	 */
	private function _buildNotice($service) {
		$status = $service->getBuildStatus();
		if ($service->isRefreshing()) {
			// A build that runs, or an editor's request no build has taken yet.
			$requested = $service->getCache()->getRequestTime();
			$since = $status['running'] && $status['started'] ? $status['started'] : ($requested ? $requested : time());
			return array('running' => true, 'since' => $since, 'message' => __('plugins.generic.articleRankings.manage.running', array(
				'started' => ArticleRankingsPresenter::formatDateTime($since),
			)));
		}
		if (!$status['failures']) return null;
		if ($status['error'] === 'unfinished') {
			$reason = __('plugins.generic.articleRankings.manage.failed.unfinished');
		} elseif ($status['error'] === 'timeLimit') {
			$reason = __('plugins.generic.articleRankings.manage.failed.timeLimit', array('seconds' => (int) $status['limit']));
		} else {
			$reason = $status['error'];
		}
		return array('running' => false, 'message' => __('plugins.generic.articleRankings.manage.failed', array(
			'date'   => ArticleRankingsPresenter::formatDateTime($status['failedAt']),
			'reason' => $reason,
			'next'   => ArticleRankingsPresenter::formatDateTime($status['retryAt']),
		)));
	}

	/**
	 * @param ArticleRankingsService $service
	 * @return ArticleRankingsPresenter
	 */
	private function _presenter($service) {
		return new ArticleRankingsPresenter($this->_plugin, $service);
	}

	/**
	 * Merge submitted values over the stored settings, validating each.
	 *
	 * @param mixed $input request array "s"
	 * @param array $current
	 * @return array
	 */
	private function _draftSettings($input, $current) {
		$plugin = $this->_plugin;
		$settings = $current;
		if (!is_array($input)) return $settings;
		foreach (array_keys($plugin->getDefaultSettings()) as $name) {
			if (array_key_exists($name, $input)) {
				$settings[$name] = $plugin->sanitizeSetting($name, $input[$name]);
			}
		}
		// Unchecked boxes are not sent: the form marks which groups it holds.
		if (!empty($input['_form'])) {
			foreach (array('showFilters', 'autoMenu') as $box) {
				if (!array_key_exists($box, $input)) $settings[$box] = 0;
			}
			if (!array_key_exists('tabs', $input)) $settings['tabs'] = $plugin->sanitizeSetting('tabs', array());
		}
		if (isset($input['accentMode']) && $input['accentMode'] === 'theme') $settings['accentColor'] = '';
		return $settings;
	}

	/**
	 * Render the ranking component for the preview pane.
	 */
	private function _renderPreview($request, $settings, $snapshot, $params) {
		$plugin = $this->_plugin;
		$service = $plugin->getService($request->getContext()->getId());
		$presenter = $this->_presenter($service);
		$filters = $service->getFilterOptions($snapshot);
		// The preview may show any tab, even one the draft hides.
		$previewSettings = $settings;
		$previewSettings['tabs'] = ArticleRankingsPlugin::TABS;
		$query = $presenter->validateQuery($params, $previewSettings, $snapshot, $filters);
		$model = $presenter->build($request, $settings, $snapshot, $query, $filters, array('preview' => true));
		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign(array(
			'arnk'        => $model,
			'arnkViewTpl' => $plugin->getTemplateResource('frontend/views/' . $model['view'] . '.tpl'),
		));
		return $templateMgr->fetch($plugin->getTemplateResource('frontend/rankings.tpl'));
	}

	/**
	 * Set the HTTP status. OJS 3.5 sends the status of its own response
	 * object together with the session cookie, which would turn a plain
	 * http_response_code() into 200; that object gets the status too.
	 *
	 * @param int $code
	 */
	private function _status($code) {
		http_response_code($code);
		if (function_exists('app') && class_exists('Illuminate\Http\Response')) {
			try {
				app()->get(\Illuminate\Http\Response::class)->setStatusCode($code);
			} catch (\Throwable $e) {
				// No response object in this OJS version: http_response_code() is enough.
			}
		}
	}

	/**
	 * CSRF token of the session: getCSRFToken() on OJS 3.4, token() on 3.5.
	 */
	private function _csrfToken($request) {
		$session = $request->getSession();
		return method_exists($session, 'token') ? $session->token() : $session->getCSRFToken();
	}

	/**
	 * One-time notice on the next page.
	 *
	 * @param string $kind 'success' or 'error'
	 */
	private function _notify($request, $message, $kind = 'success') {
		// The notification types live in PKPNotification (3.4) or
		// Notification (3.5); the values are the same.
		$class = class_exists('PKP\notification\Notification') && defined('PKP\notification\Notification::NOTIFICATION_TYPE_SUCCESS')
			? 'PKP\notification\Notification' : 'PKP\notification\PKPNotification';
		$type = constant($class . '::NOTIFICATION_TYPE_' . ($kind === 'error' ? 'ERROR' : 'SUCCESS'));
		$notificationManager = new NotificationManager();
		$notificationManager->createTrivialNotification(
			$request->getUser()->getId(), $type, array('contents' => $message)
		);
	}
}
