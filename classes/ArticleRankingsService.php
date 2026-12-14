<?php
/**
 * @file plugins/generic/articleRankings/classes/ArticleRankingsService.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsService
 * @brief Snapshot building, lazy refresh and ranking of one journal.
 *
 * Request flow:
 *  1. The page (or block) asks for the snapshot. A fresh snapshot is read
 *     from the file cache; nothing touches the metrics tables.
 *  2. An expired snapshot is still served; a single rebuild runs after the
 *     response (build lock, at most one per journal at a time).
 *  3. When no snapshot exists at all (first visit after activation) the
 *     page says the rankings are being prepared and the build runs after
 *     the response; no visitor waits for the aggregate query. "Refresh the
 *     cache now" on the management page builds after its response as well;
 *     the page follows the build and shows the result.
 *  4. Tabs and filters only re-rank the snapshot in PHP; the result of a
 *     combination (titles included) is cached as a small list file, so
 *     most page views read one small file. Lists hold article ids, never
 *     addresses: links are made for each request, so a forged Host or
 *     X-Forwarded-Host header cannot reach other visitors through the cache.
 *  5. A build that fails or never ends (time or memory limit, killed by the
 *     server) is not retried at once: the next automatic attempt waits
 *     15 minutes, then 30, 60 ... up to a day. A build that comes close to
 *     PHP's time limit stops on its own and says so in the error log.
 *
 * Snapshot layout (columnar, so that a journal with thousands of articles
 * stays a few MB in memory): the core holds one flat integer array per
 * attribute, all aligned with "ids" (articles that have any usage). Usage
 * of whole periods lives in separate parts loaded only when a list of that
 * period is ranked:
 *   core          ids, sec, iss, pyear, lang, l30v/l30d, p30v/p30d,
 *                 cmv/cmd (this month), pmv/pmd (last month), filter lists
 *   part "all"    v, d   (all time)
 *   part "yYYYY"  v, d   (calendar year)
 *   part "trend"  one "v,d,v,d,..." string per article (12 complete months)
 */


namespace APP\plugins\generic\articleRankings\classes;

use APP\plugins\generic\articleRankings\ArticleRankingsPlugin;
use PKP\core\PKPApplication;
use PKP\facades\Locale;

class ArticleRankingsService {

	/** Bump when the snapshot layout changes: old files are then ignored. */
	const SNAPSHOT_VERSION = 3;

	/**
	 * Complete months shown in the trend line. The current, incomplete month
	 * is kept apart ("this month") so that no line ends with a false drop.
	 */
	const TREND_MONTHS = 12;

	/** "Rising" needs at least this many views + downloads in the last 30 days */
	const RISING_MIN = 5;

	/** Fixed periods in display order (years follow) */
	const PERIODS = ArticleRankingsPlugin::PERIODS;

	/** Wait after the first failed or unfinished build; doubles with each failure in a row */
	const RETRY_AFTER = 900;

	/** Longest wait between automatic attempts */
	const RETRY_MAX = 86400;

	/** Time a build may take when PHP lets the plugin set it */
	const TIME_LIMIT = 600;

	/** Seconds an editor's "refresh now" counts as starting while no build has taken it */
	const REQUEST_PENDING = 120;

	/** @var ArticleRankingsPlugin */
	private $_plugin;

	/** @var int */
	private $_contextId;

	/** @var ArticleRankingsCache */
	private $_cache;

	/** @var bool a rebuild is already scheduled for this request */
	private $_scheduled = false;

	/** @var array|null time budget of the running build: [limit, margin, clock start, wall clock] */
	private $_clock = null;

	/**
	 * @param ArticleRankingsPlugin $plugin
	 * @param int $contextId
	 */
	public function __construct($plugin, $contextId) {
		$this->_plugin = $plugin;
		$this->_contextId = (int) $contextId;
		$this->_cache = new ArticleRankingsCache($contextId);
	}

	/**
	 * @return ArticleRankingsCache
	 */
	public function getCache() {
		return $this->_cache;
	}

	// ------------------------------------------------------------------
	//  Snapshot life cycle
	// ------------------------------------------------------------------

	/**
	 * The current snapshot core, refreshing it lazily.
	 *
	 * @param bool $allowSyncBuild Build now when no snapshot exists at all
	 *  (command-line tools); web requests pass false.
	 * @return array|null null = no snapshot yet (being built elsewhere, or
	 *  scheduled after this response)
	 */
	public function getSnapshot($allowSyncBuild = false) {
		$this->runDeferredBuild();
		$snapshot = $this->_cache->getSnapshot();
		if ($snapshot) {
			if ($this->isExpired($snapshot)) $this->scheduleRebuild();
			return $snapshot;
		}
		if ($allowSyncBuild && $this->_cache->acquireLock()) {
			try {
				// Another request may have finished a build meanwhile.
				$snapshot = $this->_cache->getSnapshot();
				if (!$snapshot) {
					$this->_noteUnfinished();
					$snapshot = $this->_runBuild();
				}
			} finally {
				$this->_cache->releaseLock();
			}
			return $snapshot ? $snapshot : null;
		}
		if (!$allowSyncBuild) $this->scheduleRebuild();
		return null;
	}

	/**
	 * Build time and day of the current snapshot, without its columns (the
	 * block on every page needs only these to find its cached list).
	 *
	 * @return array|null ['builtAt', 'today', ...]
	 */
	public function getSnapshotMeta() {
		$this->runDeferredBuild();
		$meta = $this->_cache->getMeta();
		if (!$meta) return $this->getSnapshot(false);
		if ($this->isExpired($meta)) $this->scheduleRebuild();
		return $meta;
	}

	/**
	 * @param array $snapshot core or meta
	 * @return bool
	 */
	public function isExpired($snapshot) {
		$hours = (int) $this->_plugin->getSettingValue($this->_contextId, 'cacheHours');
		return (time() - (int) $snapshot['builtAt']) >= $hours * 3600;
	}

	/**
	 * Seconds to wait after the given number of failed builds in a row:
	 * 15 minutes, 30, 60 ... at most a day.
	 *
	 * @param int $failures
	 * @return int
	 */
	public static function backoff($failures) {
		if ($failures < 1) return 0;
		return (int) min(self::RETRY_MAX, self::RETRY_AFTER * pow(2, min(10, $failures - 1)));
	}

	/**
	 * May an automatic build start now? Not while one may be running or
	 * has just died, and not during the back-off after failures.
	 *
	 * @return bool
	 */
	public function mayStartBuild() {
		$state = $this->_cache->getState();
		$now = time();
		if ($state['started'] && $now - $state['started'] < self::RETRY_AFTER) return false;
		if ($this->_retryAt($state) > $now) return false;
		return true;
	}

	/**
	 * When the next automatic build may start after failures (0: no wait).
	 * Failures recorded by another version of the plugin do not hold back
	 * this one: an update, which may remove the cause, tries at once.
	 *
	 * @param array $state see ArticleRankingsCache::getState()
	 * @return int
	 */
	private function _retryAt($state) {
		if (!$state['failures'] || $state['version'] !== $this->_codeVersion()) return 0;
		return $state['failedAt'] + self::backoff($state['failures']);
	}

	/**
	 * Record a failed build in the state (failure count, time, reason). The
	 * count starts again under a new plugin version.
	 *
	 * @param array $state
	 * @param int $failedAt
	 * @param string $error
	 * @return array the state
	 */
	private function _addFailure($state, $failedAt, $error) {
		if ($state['version'] !== $this->_codeVersion()) $state['failures'] = 0;
		$state['failures']++;
		$state['failedAt'] = (int) $failedAt;
		$state['error'] = (string) $error;
		$state['version'] = $this->_codeVersion();
		return $state;
	}

	/**
	 * @return string release of this plugin's code (version.xml)
	 */
	private function _codeVersion() {
		static $version = null;
		if ($version === null) {
			$xml = (string) @file_get_contents($this->_plugin->getPluginPath() . '/version.xml');
			$version = preg_match('#<release>\s*([^<\s]+)\s*</release>#', $xml, $m) ? $m[1] : '';
		}
		return $version;
	}

	/**
	 * State of the builds for the management page and the public page.
	 *
	 * @return array ['running' => bool, 'started' => int, 'failures' => int,
	 *  'failedAt' => int, 'error' => string, 'limit' => int, 'retryAt' => int]
	 */
	public function getBuildStatus() {
		$state = $this->_cache->getState();
		$state['running'] = $this->_cache->isLocked();
		if ($state['started'] && !$state['running']) {
			// Ended without a trace: count it as the failure the next attempt will record.
			$state = $this->_addFailure($state, $state['started'], 'unfinished');
		}
		$state['retryAt'] = $state['failures'] ? max(time(), $this->_retryAt($state)) : 0;
		return $state;
	}

	/**
	 * Rebuild without keeping a visitor waiting, at most once at a time.
	 * On a server that answers one request at a time the build is left to
	 * the next request instead (runDeferredBuild()).
	 *
	 * @param bool $forced an editor asked (requestRebuild()): no back-off
	 */
	public function scheduleRebuild($forced = false) {
		if ($this->_scheduled || (!$forced && !$this->mayStartBuild())) return;
		$this->_scheduled = true;
		if (self::isSingleWorker()) {
			$this->_cache->setDeferredTime(time());
			return;
		}
		$service = $this;
		register_shutdown_function(function () use ($service, $forced) {
			$service->runScheduledRebuild($forced);
		});
	}

	/**
	 * Does this server answer one request at a time? PHP's built-in web
	 * server does (local tests and demos), unless PHP_CLI_SERVER_WORKERS
	 * starts more workers, which Windows does not support. There a build
	 * after the response would hold back the page's own stylesheets and
	 * images until it ends: the visitor would see an empty page instead of
	 * the "being prepared" message. A request to the site itself would only
	 * wait in the same queue.
	 *
	 * @return bool
	 */
	public static function isSingleWorker() {
		if (PHP_SAPI !== 'cli-server') return false;
		return DIRECTORY_SEPARATOR === '\\' || (int) getenv('PHP_CLI_SERVER_WORKERS') < 2;
	}

	/**
	 * A build an earlier request left to this one (isSingleWorker()) runs
	 * here, before this request's page is made. The browser keeps the
	 * earlier page with its "being prepared" message on screen meanwhile.
	 * A build this request left itself waits for the next one. An
	 * editor's "Refresh the cache now" is built by the status request of
	 * the management page, which follows it as on other servers.
	 *
	 * @param bool $status called by the management page's status request
	 */
	public function runDeferredBuild($status = false) {
		if ($this->_scheduled || !self::isSingleWorker() || !$this->_cache->getDeferredTime()) return;
		if (!$status && $this->isRefreshing()) return;
		$this->_cache->setDeferredTime(0);
		$this->rebuildIfNeeded();
	}

	/**
	 * Can PHP end the response and keep running (PHP-FPM, LiteSpeed)?
	 *
	 * @return bool
	 */
	public static function canFinishRequest() {
		return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
	}

	/**
	 * Called before a page is rendered. Where PHP cannot end the response
	 * early (mod_php, CGI, or fastcgi_finish_request disabled) and a
	 * rebuild may run after this page, the page is kept in a buffer from
	 * its first byte: it can then be sent complete, with its length, before
	 * the rebuild starts (_sendResponseNow()), and no visitor waits for it.
	 */
	public function holdResponseIfDue() {
		static $holding = false;
		if ($holding || self::canFinishRequest() || self::isSingleWorker() || headers_sent()) return;
		$meta = $this->_cache->getMeta();
		if ($meta && !$this->isExpired($meta)) return;
		if (!$this->mayStartBuild()) return;
		$holding = true;
		ob_start();
	}

	/**
	 * Send what the page has printed and tell the browser it is complete
	 * (length known, connection closing), so it does not wait for what this
	 * process does next. The length can be given only while no header has
	 * gone out and every output buffer holds plain output (no compression
	 * handler); otherwise the page is flushed as before.
	 */
	private static function _sendResponseNow() {
		$plain = !headers_sent() && !ini_get('zlib.output_compression');
		if ($plain) {
			foreach (ob_get_status(true) as $buffer) {
				$removable = !isset($buffer['flags']) || ($buffer['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE);
				if (!$removable || $buffer['name'] !== 'default output handler') {
					$plain = false;
					break;
				}
			}
		}
		if ($plain) {
			$body = '';
			while (ob_get_level() > 0) $body = ob_get_clean() . $body;
			header('Content-Length: ' . strlen($body));
			header('Connection: close');
			// Compression on the way out would drop the length again.
			header('Cache-Control: no-transform', false);
			if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
			echo $body;
		}
		while (ob_get_level() > 0) @ob_end_flush();
		@flush();
	}

	/**
	 * "Refresh the cache now". The editor does not wait for the build (a
	 * proxy would give up on a long one): the request is noted and the build
	 * runs after the response, without the back-off and whether or not the
	 * snapshot has expired. The management page follows it (isRefreshing()).
	 *
	 * @return bool false when a build is running already (the page follows that one)
	 */
	public function requestRebuild() {
		if ($this->_cache->isLocked()) return false;
		$this->_cache->setRequestTime(time());
		$this->scheduleRebuild(true);
		return true;
	}

	/**
	 * Is a build running, or an editor's request about to start one? A
	 * request no build has taken within REQUEST_PENDING seconds is dropped.
	 *
	 * @return bool
	 */
	public function isRefreshing() {
		if ($this->_cache->isLocked()) return true;
		$requested = $this->_cache->getRequestTime();
		if (!$requested) return false;
		if (time() - $requested < self::REQUEST_PENDING) return true;
		$this->_cache->setRequestTime(0);
		return false;
	}

	/**
	 * Shutdown callback of scheduleRebuild().
	 *
	 * PHP-FPM and LiteSpeed close the visitor's connection first and build
	 * in the same process. Other server set-ups (mod_php, CGI) would keep
	 * the visitor's connection open until the build ends, so the build is
	 * handed to a separate request to this site ("refresh", fire and
	 * forget, the same technique WordPress uses for its scheduler). If that
	 * request cannot be made, or did not produce a snapshot within a minute,
	 * the build runs here after the page has been sent. An editor's request
	 * is handed off at once.
	 *
	 * @param bool $forced see scheduleRebuild()
	 */
	public function runScheduledRebuild($forced = false) {
		ignore_user_abort(true);
		if (function_exists('fastcgi_finish_request')) {
			@fastcgi_finish_request();
			$this->rebuildIfNeeded();
			return;
		}
		if (function_exists('litespeed_finish_request')) {
			@litespeed_finish_request();
			$this->rebuildIfNeeded();
			return;
		}
		// Deliver the page before anything else.
		self::_sendResponseNow();
		$age = time() - $this->_cache->getHandoffTime();
		if ($forced || $age > 600) {
			if ($this->_plugin->requestRefresh($this->_contextId)) {
				$this->_cache->setHandoffTime(time());
				return;
			}
		} elseif ($age < 60) {
			return; // the handed-off build may still be running
		}
		$this->rebuildIfNeeded();
	}

	/**
	 * Build when an editor asked, or when the snapshot is missing or
	 * expired, nobody else is building and no back-off is running (also the
	 * "refresh" request).
	 *
	 * @return bool true when a build ran and succeeded
	 */
	public function rebuildIfNeeded() {
		// Someone else is building (and answers a waiting request at its end).
		if (!$this->_cache->acquireLock($this->_cache->getRequestTime() ? 1000 : 0)) return false;
		try {
			$state = $this->_noteUnfinished();
			if ($this->_cache->getRequestTime()) {
				// "Refresh the cache now": no back-off, no expiry check. The
				// request is taken before the build, so a build that dies is
				// not started again at once.
				$this->_cache->setRequestTime(0);
				return (bool) $this->_runBuild();
			}
			if ($this->_retryAt($state) > time()) return false;
			$snapshot = $this->_cache->getSnapshot();
			if ($snapshot && !$this->isExpired($snapshot)) return false;
			$built = $this->_runBuild();
			// An editor's request that came while this build was starting is
			// answered by it (the snapshot is newer than the request).
			$this->_cache->setRequestTime(0);
			return (bool) $built;
		} finally {
			$this->_cache->releaseLock();
		}
	}

	/**
	 * A build marked as started while nobody holds the lock never ended:
	 * PHP or the server stopped it (time or memory limit). Record it as a
	 * failure. Callers hold the build lock.
	 *
	 * @return array the build state
	 */
	private function _noteUnfinished() {
		$state = $this->_cache->getState();
		if (!$state['started']) return $state;
		$state = $this->_addFailure($state, $state['started'], 'unfinished');
		$state['started'] = 0;
		$this->_cache->setState($state);
		error_log('articleRankings: the build started ' . date('Y-m-d H:i:s', $state['failedAt']) . ' for journal '
			. $this->_contextId . ' did not finish (stopped by a PHP time or memory limit, or by the server);'
			. ' next automatic attempt after ' . date('Y-m-d H:i:s', $this->_retryAt($state)));
		return $state;
	}

	/**
	 * Build and keep the build state: "started" while it runs, the
	 * failure count and reason when it fails. Callers hold the build lock.
	 *
	 * @return array|false the snapshot core, false on failure
	 */
	private function _runBuild() {
		$state = $this->_cache->getState();
		$state['started'] = time();
		$this->_cache->setState($state);
		$this->_startClock();
		try {
			$snapshot = $this->build();
			$this->_cache->setState(array());
			return $snapshot;
		} catch (\Throwable $e) {
			$state['started'] = 0;
			$state = $this->_addFailure($state, time(), $e instanceof ArticleRankingsTimeLimit ? 'timeLimit' : $e->getMessage());
			$state['limit'] = $this->_clock ? (int) $this->_clock[0] : 0;
			$this->_cache->setState($state);
			error_log('articleRankings: rebuild failed for journal ' . $this->_contextId . ': ' . $e->getMessage()
				. '; next automatic attempt after ' . date('Y-m-d H:i:s', $this->_retryAt($state)));
			return false;
		} finally {
			$this->_clock = null;
		}
	}

	/**
	 * Start the time budget of a build. PHP stops a script at its time
	 * limit; the build stops itself a little earlier, cleanly. The limit is
	 * wall-clock time on Windows and CPU time elsewhere (waiting for the
	 * database does not count there).
	 */
	private function _startClock() {
		$granted = function_exists('set_time_limit') && @set_time_limit(self::TIME_LIMIT) !== false;
		$limit = $granted ? self::TIME_LIMIT : (int) ini_get('max_execution_time');
		$wall = DIRECTORY_SEPARATOR === '\\' || !function_exists('getrusage');
		if ($limit > 0 && !$granted && $wall && isset($_SERVER['REQUEST_TIME_FLOAT'])) {
			// The limit counts from the start of the request.
			$start = (float) $_SERVER['REQUEST_TIME_FLOAT'];
		} else {
			$start = $wall ? microtime(true) : $this->_cpuTime();
		}
		$this->_clock = array($limit, min(15, max(3, (int) ($limit / 10))), $start, $wall);
	}

	/**
	 * @return float CPU seconds used by this process
	 */
	private function _cpuTime() {
		$usage = getrusage();
		return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6
			+ $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
	}

	/**
	 * Stop the build when it comes close to PHP's time limit.
	 *
	 * @param string $stage
	 */
	private function _checkTime($stage) {
		if (!$this->_clock || $this->_clock[0] <= 0) return;
		list($limit, $margin, $start, $wall) = $this->_clock;
		$used = ($wall ? microtime(true) : $this->_cpuTime()) - $start;
		if ($used >= $limit - $margin) {
			throw new ArticleRankingsTimeLimit(sprintf(
				'stopped at "%s" after %.1f s, %d s before the PHP time limit of %d s (max_execution_time)',
				$stage, $used, $margin, $limit
			));
		}
	}

	/**
	 * Run the aggregate query and store a new snapshot. Callers hold the
	 * build lock.
	 *
	 * @return array the snapshot core
	 */
	public function build() {
		$started = microtime(true);
		$dataSource = new ArticleRankingsDataSource();

		$today = new \DateTime('today');
		$monthStart = new \DateTime($today->format('Y-m-01'));
		$months = array(); // TREND_MONTHS complete months, then the current one
		for ($i = self::TREND_MONTHS; $i >= 0; $i--) {
			$m = clone $monthStart;
			$m->modify('-' . $i . ' month');
			$months[] = $m->format('Ym');
		}
		$currentMonth = $months[self::TREND_MONTHS];
		$lastMonth = $months[self::TREND_MONTHS - 1];
		$last30 = clone $today;
		$last30->modify('-29 day');  // today and the 29 days before
		$prev30 = clone $today;
		$prev30->modify('-59 day');  // the 30 days before those

		$index = $dataSource->fetchArticleIndex($this->_contextId);
		$this->_checkTime('article index');
		$usage = $dataSource->fetchUsage($this->_contextId, $months[0], $last30->format('Ymd'), $prev30->format('Ymd'));
		$this->_checkTime('usage query');

		// Filter lists cover every published article, used or not.
		$present = array('sections' => array(), 'pubs' => array(), 'langs' => array());
		foreach ($index as $meta) {
			$present['sections'][(int) $meta[0]] = true;
			if ($meta[2]) {
				if (!isset($present['pubs'][(int) $meta[2]])) $present['pubs'][(int) $meta[2]] = array();
				if ($meta[1]) $present['pubs'][(int) $meta[2]][(int) $meta[1]] = true;
			}
			if ($meta[3] !== '') $present['langs'][$meta[3]] = true;
		}
		krsort($present['pubs']);
		foreach ($present['pubs'] as $year => $issues) $present['pubs'][$year] = array_keys($issues);
		$present['sections'] = array_keys($present['sections']);
		$present['langs'] = array_keys($present['langs']);

		// Years with usage of a published article, newest first; published
		// articles with any usage.
		$years = array();
		$used = array();
		foreach ($usage['years'] as $year => $pair) {
			foreach (array('v', 'd') as $kind) {
				foreach ($pair[$kind] as $sid => $n) {
					if ($n > 0 && isset($index[$sid])) {
						$years[$year] = true;
						$used[$sid] = true;
					}
				}
			}
		}
		krsort($years);
		$years = array_keys($years);

		$core = array(
			'ids' => array(), 'sec' => array(), 'iss' => array(), 'pyear' => array(), 'lang' => array(),
			'l30v' => array(), 'l30d' => array(), 'p30v' => array(), 'p30d' => array(),
			'cmv' => array(), 'cmd' => array(), 'pmv' => array(), 'pmd' => array(),
		);
		$langCodes = array();
		$parts = array('all' => array('v' => array(), 'd' => array()), 'trend' => array());
		foreach ($years as $y) $parts['y' . $y] = array('v' => array(), 'd' => array());
		$monthly = $usage['months'];
		$get = function ($map, $sid) {
			return isset($map[$sid]) ? $map[$sid] : 0;
		};

		$done = 0;
		foreach ($index as $sid => $meta) {
			if (!isset($used[$sid])) continue;
			if (++$done % 2000 === 0) $this->_checkTime('columns');
			if (!isset($langCodes[$meta[3]])) $langCodes[$meta[3]] = count($langCodes);
			$core['ids'][] = (int) $sid;
			$core['sec'][] = (int) $meta[0];
			$core['iss'][] = (int) $meta[1];
			$core['pyear'][] = (int) $meta[2];
			$core['lang'][] = $langCodes[$meta[3]];

			$allV = $allD = 0;
			foreach ($years as $y) {
				$v = $get($usage['years'][$y]['v'], $sid);
				$d = $get($usage['years'][$y]['d'], $sid);
				$parts['y' . $y]['v'][] = $v;
				$parts['y' . $y]['d'][] = $d;
				$allV += $v;
				$allD += $d;
			}
			$parts['all']['v'][] = $allV;
			$parts['all']['d'][] = $allD;

			foreach (array('l30v', 'l30d', 'p30v', 'p30d') as $col) $core[$col][] = $get($usage[$col], $sid);
			$core['cmv'][] = isset($monthly[$currentMonth]) ? $get($monthly[$currentMonth]['v'], $sid) : 0;
			$core['cmd'][] = isset($monthly[$currentMonth]) ? $get($monthly[$currentMonth]['d'], $sid) : 0;
			$core['pmv'][] = isset($monthly[$lastMonth]) ? $get($monthly[$lastMonth]['v'], $sid) : 0;
			$core['pmd'][] = isset($monthly[$lastMonth]) ? $get($monthly[$lastMonth]['d'], $sid) : 0;

			$trend = array();
			$nonZero = false;
			for ($i = 0; $i < self::TREND_MONTHS; $i++) {
				$ym = $months[$i];
				$v = isset($monthly[$ym]) ? $get($monthly[$ym]['v'], $sid) : 0;
				$d = isset($monthly[$ym]) ? $get($monthly[$ym]['d'], $sid) : 0;
				$trend[] = $v;
				$trend[] = $d;
				if ($v || $d) $nonZero = true;
			}
			$parts['trend'][] = $nonZero ? implode(',', $trend) : '';
		}
		unset($usage, $monthly);

		$core = array_merge(array(
			'v'       => self::SNAPSHOT_VERSION,
			'builtAt' => time(),
			'buildMs' => 0,
			'today'   => $today->format('Ymd'),
			'months'  => $months,
			'years'   => $years,
			'count'   => count($core['ids']),
			'langs'   => array_keys($langCodes),
			'present' => $present,
		), $core);
		$core['buildMs'] = (int) round((microtime(true) - $started) * 1000);
		$this->_checkTime('writing');
		if (!$this->_cache->putSnapshot($core, $parts)) {
			throw new \RuntimeException('the cache directory is not writable');
		}
		return $core;
	}

	// ------------------------------------------------------------------
	//  Ranking
	// ------------------------------------------------------------------

	/**
	 * Periods offered for a snapshot: the fixed ones, then every year with
	 * usage that is not already "this year" / "last year".
	 *
	 * @param array $snapshot
	 * @return array period keys
	 */
	public function getPeriods($snapshot) {
		$periods = self::PERIODS;
		$current = (int) substr($snapshot['today'], 0, 4);
		foreach ($snapshot['years'] as $year) {
			$year = (int) $year;
			if ($year === $current || $year === $current - 1) continue;
			$periods[] = 'y' . $year;
		}
		return $periods;
	}

	/**
	 * Views and downloads columns of a period.
	 *
	 * @param array $snapshot
	 * @param string $period
	 * @return array [views[], downloads[]]
	 */
	private function _periodColumns($snapshot, $period) {
		$currentYear = (int) substr($snapshot['today'], 0, 4);
		if ($period === 'month') return array($snapshot['cmv'], $snapshot['cmd']);
		if ($period === 'd30') return array($snapshot['l30v'], $snapshot['l30d']);
		if ($period === 'year') $part = 'y' . $currentYear;
		elseif ($period === 'lastyear') $part = 'y' . ($currentYear - 1);
		else $part = $period; // 'all' or 'yYYYY'
		$data = $this->_cache->getPart($snapshot, $part);
		if (!$data) {
			$zeros = array_fill(0, count($snapshot['ids']), 0);
			return array($zeros, $zeros);
		}
		return array($data['v'], $data['d']);
	}

	/**
	 * Rank the articles of a snapshot.
	 *
	 * Every row carries what any of the five views needs: the tab value,
	 * views and downloads of the period (bar view), the 30-day growth
	 * (card view), the rank movement against the previous period (editorial
	 * view) and the monthly trend (table and card views).
	 *
	 * @param array $snapshot core
	 * @param array $query Validated: tab, period, section, pub, lang
	 * @param int $limit
	 * @return array ['rows' => [row, ...], 'total' => int, 'movement' => bool]
	 */
	public function rank($snapshot, $query, $limit) {
		$tab = $query['tab'];
		$period = $tab === 'rising' ? 'd30' : $query['period'];
		$currentYear = (int) substr($snapshot['today'], 0, 4);

		// Rank movement compares with the same period one step earlier:
		// this month vs last month, last 30 days vs the 30 before, all time
		// and this year vs their state 30 days ago. Closed years and the
		// rising tab have no movement.
		$last30Start = \DateTime::createFromFormat('Ymd', $snapshot['today']);
		$last30Start->modify('-29 day');
		$movement = $tab !== 'rising' && (
			$period === 'month' || $period === 'd30' || $period === 'all'
			|| ($period === 'year' && (int) $last30Start->format('Y') === $currentYear)
		);

		list($views, $downloads) = $this->_periodColumns($snapshot, $period);
		if ($movement) {
			if ($period === 'month') {
				$prevViews = $snapshot['pmv'];
				$prevDownloads = $snapshot['pmd'];
			} elseif ($period === 'd30') {
				$prevViews = $snapshot['p30v'];
				$prevDownloads = $snapshot['p30d'];
			} else { // all, year: the same total 30 days ago
				$prevViews = $prevDownloads = array();
				foreach ($views as $i => $v) {
					$prevViews[] = max(0, $v - $snapshot['l30v'][$i]);
					$prevDownloads[] = max(0, $downloads[$i] - $snapshot['l30d'][$i]);
				}
			}
		}

		$pubYear = $pubIssue = 0;
		if (preg_match('/^y(\d{4})$/', $query['pub'], $m)) $pubYear = (int) $m[1];
		elseif (preg_match('/^i(\d+)$/', $query['pub'], $m)) $pubIssue = (int) $m[1];
		$lang = -1;
		if ($query['lang'] !== '') {
			$lang = array_search($query['lang'], $snapshot['langs'], true);
			if ($lang === false) return array('rows' => array(), 'total' => 0, 'movement' => $movement);
		}
		$section = (int) $query['section'];

		// Sort keys pack the order into one integer so PHP sorts in C, without
		// a comparison callback: value (rising: increase, then value)
		// descending, then article id ascending (ids are stored ascending).
		$keys = array();
		$previous = array();    // index => previous value (movement)
		$n = count($snapshot['ids']);
		$slot = 1000000;        // > number of articles
		for ($i = 0; $i < $n; $i++) {
			if ($section && $snapshot['sec'][$i] !== $section) continue;
			if ($pubIssue && $snapshot['iss'][$i] !== $pubIssue) continue;
			if ($pubYear && $snapshot['pyear'][$i] !== $pubYear) continue;
			if ($lang !== -1 && $snapshot['lang'][$i] !== $lang) continue;

			if ($tab === 'rising') {
				$value = $snapshot['l30v'][$i] + $snapshot['l30d'][$i];
				$increase = $value - $snapshot['p30v'][$i] - $snapshot['p30d'][$i];
				if ($value < self::RISING_MIN || $increase <= 0) continue;
				$keys[] = (min($increase, 9000000) * $slot + min($value, $slot - 1)) * $slot + ($slot - 1 - $i);
				continue;
			}
			$value = $tab === 'read' ? $views[$i] : ($tab === 'download' ? $downloads[$i] : $views[$i] + $downloads[$i]);
			if ($movement) {
				$prev = $tab === 'read' ? $prevViews[$i] : ($tab === 'download' ? $prevDownloads[$i] : $prevViews[$i] + $prevDownloads[$i]);
				if ($prev > 0) $previous[$i] = $prev;
			}
			if ($value > 0) $keys[] = $value * $slot + ($slot - 1 - $i);
		}
		rsort($keys, SORT_NUMERIC);
		$total = count($keys);
		$candidates = array();  // [index, value, increase]
		foreach (array_slice($keys, 0, $limit) as $key) {
			$i = $slot - 1 - ($key % $slot);
			if ($tab === 'rising') {
				$value = $snapshot['l30v'][$i] + $snapshot['l30d'][$i];
				$candidates[] = array($i, $value, $value - $snapshot['p30v'][$i] - $snapshot['p30d'][$i]);
			} else {
				$candidates[] = array($i, intdiv($key, $slot), null);
			}
		}
		$ids = $snapshot['ids'];

		// Previous ranks of the listed articles (editorial view).
		$previousRanks = array();
		if ($movement && $previous) {
			arsort($previous);
			$position = 0;
			$prevRank = 0;
			$prevValue = null;
			foreach ($previous as $i => $value) {
				$position++;
				if ($value !== $prevValue) $prevRank = $position;
				$prevValue = $value;
				$previousRanks[$i] = $prevRank;
			}
		}

		$trends = $candidates ? $this->_cache->getPart($snapshot, 'trend') : null;
		$rows = array();
		$rank = 0;
		$lastKey = null;
		foreach ($candidates as $position => $c) {
			$i = $c[0];
			// Competition ranking: equal values share a rank (1, 2, 2, 4).
			$key = $c[1] . '|' . $c[2];
			if ($key !== $lastKey) $rank = $position + 1;
			$lastKey = $key;
			$last = $snapshot['l30v'][$i] + $snapshot['l30d'][$i];
			$before = $snapshot['p30v'][$i] + $snapshot['p30d'][$i];
			$row = array(
				'id'        => $ids[$i],
				'rank'      => $rank,
				'value'     => $c[1],
				'views'     => $tab === 'rising' ? $snapshot['l30v'][$i] : $views[$i],
				'downloads' => $tab === 'rising' ? $snapshot['l30d'][$i] : $downloads[$i],
				'increase'  => $c[2],
				'last30'    => $last,
				'prev30'    => $before,
				'growth'    => $before > 0 ? ($last - $before) / $before : null,
				'trend'     => $this->_trend($trends ? $trends[$i] : '', $tab),
			);
			if ($movement) {
				$row['move'] = isset($previousRanks[$i]) ? $previousRanks[$i] - $rank : 'new';
			}
			$rows[] = $row;
		}
		return array('rows' => $rows, 'total' => $total, 'movement' => $movement);
	}

	/**
	 * Monthly values of one tab for the trend line.
	 *
	 * @param string $trend "v0,d0,v1,d1,..." or ''
	 * @param string $tab
	 * @return int[] TREND_MONTHS complete months, oldest first (empty when no data)
	 */
	private function _trend($trend, $tab) {
		if ($trend === '' || $trend === null) return array();
		$values = array_map('intval', explode(',', $trend));
		$out = array();
		for ($i = 0; $i < self::TREND_MONTHS; $i++) {
			$v = isset($values[$i * 2]) ? $values[$i * 2] : 0;
			$d = isset($values[$i * 2 + 1]) ? $values[$i * 2 + 1] : 0;
			$out[] = $tab === 'read' ? $v : ($tab === 'download' ? $d : $v + $d);
		}
		return $out;
	}

	/**
	 * A ready-to-render list for a validated query, from the list cache
	 * when possible. Display data is read only for the listed articles.
	 *
	 * The cache holds article ids, not addresses: links are made here for
	 * each request, so no address derived from one request's headers is
	 * ever served to another visitor.
	 *
	 * @param PKPRequest $request
	 * @param array $snapshot core, or getSnapshotMeta() (the core is then
	 *  read only when the list is not cached)
	 * @param array $query
	 * @param int $limit
	 * @return array ['rows' => [...], 'total' => int, 'movement' => bool]
	 */
	public function getList($request, $snapshot, $query, $limit) {
		$keep = $this->_isDefaultQuery($query);
		$key = $this->_listKey($snapshot, $query, $limit);
		$list = $this->_cache->getList($key, $keep);
		if ($list === null) {
			if (!isset($snapshot['ids'])) {
				$snapshot = $this->_cache->getSnapshot();
				if (!$snapshot) return array('rows' => array(), 'total' => 0, 'movement' => false);
				$key = $this->_listKey($snapshot, $query, $limit);
			}
			$ranked = $this->rank($snapshot, $query, $limit);
			$sids = array();
			foreach ($ranked['rows'] as $row) $sids[] = $row['id'];
			$dataSource = new ArticleRankingsDataSource();
			$display = $dataSource->hydrate($sids);

			$rows = array();
			foreach ($ranked['rows'] as $row) {
				if (!isset($display[$row['id']])) continue; // unpublished or removed since the build
				$rows[] = array_merge($display[$row['id']], $row);
			}
			$list = array('rows' => $rows, 'total' => $ranked['total'], 'movement' => $ranked['movement']);
			$this->_cache->putList($key, $list, $keep);
		}

		$dispatcher = $request->getDispatcher();
		foreach ($list['rows'] as $i => $row) {
			$list['rows'][$i]['url'] = $dispatcher->url($request, PKPApplication::ROUTE_PAGE, null, 'article', 'view', array($row['bestId']));
		}
		return $list;
	}

	/**
	 * @return string cache key of a list ("list2": rows carry bestId, no url)
	 */
	private function _listKey($snapshot, $query, $limit) {
		return sha1(json_encode(array(
			'list2', (int) $snapshot['builtAt'], $query, (int) $limit, Locale::getLocale(),
		)));
	}

	/**
	 * Lists most visitors read: a tab without filters, in the default
	 * period, the block's period or the rising window. They are never
	 * evicted from the list cache.
	 *
	 * @param array $query
	 * @return bool
	 */
	private function _isDefaultQuery($query) {
		if ((int) $query['section'] || $query['pub'] !== '' || $query['lang'] !== '') return false;
		$periods = array(
			'd30',
			$this->_plugin->getSettingValue($this->_contextId, 'defaultPeriod'),
			$this->_plugin->getSettingValue($this->_contextId, 'blockPeriod'),
		);
		return in_array($query['period'], $periods, true);
	}

	/**
	 * Filter choices present in the snapshot, in the interface language.
	 *
	 * @param array $snapshot
	 * @return array ['sections' => [id => title], 'pubs' => [year => [issueId => label]], 'langs' => [locale => name]]
	 */
	public function getFilterOptions($snapshot) {
		$key = sha1(json_encode(array('filters', $snapshot['builtAt'], Locale::getLocale())));
		$cached = $this->_cache->getList($key, true);
		if ($cached !== null) return $cached;

		$present = $snapshot['present'];
		$dataSource = new ArticleRankingsDataSource();
		$sectionIds = array_flip($present['sections']);
		$sections = array();
		foreach ($dataSource->getSectionTitles($this->_contextId) as $id => $title) {
			if (isset($sectionIds[$id])) $sections[$id] = $title;
		}

		$issueLabels = $dataSource->getIssueLabels($this->_contextId);
		$pubs = array();
		foreach ($present['pubs'] as $year => $issueIds) {
			$issueIds = array_flip($issueIds);
			$pubs[$year] = array();
			foreach ($issueLabels as $issueId => $label) { // newest first
				if (isset($issueIds[$issueId])) $pubs[$year][$issueId] = $label;
			}
		}

		$langs = $dataSource->getLocaleNames($present['langs']);
		asort($langs);

		$options = array('sections' => $sections, 'pubs' => $pubs, 'langs' => $langs);
		$this->_cache->putList($key, $options, true);
		return $options;
	}

	/**
	 * Publication years and issues that have usage in each period. Links
	 * the period and the "year / issue" filters: a period offers only the
	 * years and issues with a list in it, and the other way round. Worked
	 * out once per snapshot.
	 *
	 * @param array $snapshot core
	 * @return array ['v' => period => ['y2024', 'i12', ...] (views),
	 *  'd' => period => [...] (downloads), 'rising' => [...] (rising tab)]
	 */
	public function getPubUsage($snapshot) {
		$key = sha1(json_encode(array('pubUsage', $snapshot['builtAt'])));
		$cached = $this->_cache->getList($key, true);
		if ($cached !== null) return $cached;

		$n = count($snapshot['ids']);
		$pubKeys = function ($i) use ($snapshot) {
			$keys = array();
			if (!empty($snapshot['pyear'][$i])) $keys[] = 'y' . (int) $snapshot['pyear'][$i];
			if (!empty($snapshot['iss'][$i])) $keys[] = 'i' . (int) $snapshot['iss'][$i];
			return $keys;
		};
		$out = array('v' => array(), 'd' => array(), 'rising' => array());
		foreach ($this->getPeriods($snapshot) as $period) {
			list($views, $downloads) = $this->_periodColumns($snapshot, $period);
			$v = $d = array();
			for ($i = 0; $i < $n; $i++) {
				if (empty($views[$i]) && empty($downloads[$i])) continue;
				foreach ($pubKeys($i) as $pub) {
					if (!empty($views[$i])) $v[$pub] = true;
					if (!empty($downloads[$i])) $d[$pub] = true;
				}
			}
			$out['v'][$period] = array_keys($v);
			$out['d'][$period] = array_keys($d);
		}
		$rising = array();
		for ($i = 0; $i < $n; $i++) {
			$value = $snapshot['l30v'][$i] + $snapshot['l30d'][$i];
			if ($value < self::RISING_MIN || $value - $snapshot['p30v'][$i] - $snapshot['p30d'][$i] <= 0) continue;
			foreach ($pubKeys($i) as $pub) $rising[$pub] = true;
		}
		$out['rising'] = array_keys($rising);
		$this->_cache->putList($key, $out, true);
		return $out;
	}
}

/**
 * A build stopped itself before PHP's time limit would have ended it.
 */
class ArticleRankingsTimeLimit extends \RuntimeException {
}
