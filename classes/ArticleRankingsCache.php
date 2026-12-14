<?php
/**
 * @file plugins/generic/articleRankings/classes/ArticleRankingsCache.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsCache
 * @brief File cache of one journal: the usage snapshot, rendered lists,
 *  the build state and the build lock.
 *
 * Layout under the OJS cache directory:
 *   articleRankings/<journalId>/snapshot.php         core (see ArticleRankingsService)
 *   articleRankings/<journalId>/meta.php             build time of the core (block, list keys)
 *   articleRankings/<journalId>/part-<built>-<name>.php  period columns, trend
 *   articleRankings/<journalId>/state.php            running / failed builds (back-off)
 *   articleRankings/<journalId>/build.lock           flock() target: one build at a time
 *   articleRankings/<journalId>/handoff.txt          time of the last build handed to "refresh"
 *   articleRankings/<journalId>/request.txt          "Refresh the cache now" asked, build not started yet
 *   articleRankings/<journalId>/deferred.txt         build left to the next request (server answering one request at a time)
 *   articleRankings/<journalId>/lists/<key>.php     ready-to-render lists (evicted oldest first)
 *   articleRankings/<journalId>/lists/keep-<key>.php default lists and filter names (never evicted)
 *
 * The OJS cache directory is usually inside the web root. Data files are
 * PHP files that stop at their first line (as the core's own file cache
 * does), so a browser asking for them gets an empty answer. The JSON
 * escapes "<" and ">", so no title or name can form a PHP tag, and
 * temporary files end in .php as well.
 *
 * Parts carry the build time of their core. A new build writes its parts
 * first and the core last, and keeps the previous generation's parts, so a
 * request that read the old core can still read its parts.
 *
 * Nothing here is stored in plugin_settings: plugin settings are loaded on
 * every request, the snapshot of a large journal is megabytes.
 */

namespace APP\plugins\generic\articleRankings\classes;

use PKP\core\Core;

class ArticleRankingsCache {

	/** Upper bound of evictable rendered lists per journal */
	const MAX_LISTS = 400;

	/** First line of every data file */
	const GUARD = "<?php exit; ?>\n";

	/** @var int */
	private $_contextId;

	/** @var resource|null open lock handle while this request holds the build lock */
	private $_lockHandle = null;

	/** @var array parts read in this request, path => data */
	private $_parts = array();

	/**
	 * @param int $contextId
	 */
	public function __construct($contextId) {
		$this->_contextId = (int) $contextId;
	}

	/**
	 * @return string Journal cache directory (created on demand)
	 */
	public function getDir() {
		$dir = Core::getBaseDir() . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'articleRankings'
			. DIRECTORY_SEPARATOR . $this->_contextId;
		if (!is_dir($dir)) @mkdir($dir, 0775, true);
		return $dir;
	}

	// ------------------------------------------------------------------
	//  Snapshot
	// ------------------------------------------------------------------

	/**
	 * @return array|null The stored snapshot, or null when there is none
	 *  (or it was written by an incompatible plugin version).
	 */
	public function getSnapshot() {
		$data = $this->_read($this->getDir() . DIRECTORY_SEPARATOR . 'snapshot.php');
		if (!is_array($data) || !isset($data['v']) || $data['v'] !== ArticleRankingsService::SNAPSHOT_VERSION) {
			return null;
		}
		return $data;
	}

	/**
	 * The few fields of the snapshot most requests need (build time, day),
	 * without decoding the columns.
	 *
	 * @return array|null ['v', 'builtAt', 'today', 'count']
	 */
	public function getMeta() {
		$data = $this->_read($this->getDir() . DIRECTORY_SEPARATOR . 'meta.php');
		if (!is_array($data) || !isset($data['v']) || $data['v'] !== ArticleRankingsService::SNAPSHOT_VERSION) {
			return null;
		}
		return $data;
	}

	/**
	 * Store a new snapshot (parts first, core and meta last) and drop the
	 * lists rendered from the old one.
	 *
	 * @param array $core
	 * @param array $parts name => data
	 * @return bool
	 */
	public function putSnapshot($core, $parts) {
		$dir = $this->getDir();
		$previous = $this->getMeta();
		foreach ($parts as $name => $data) {
			if (!$this->_write($this->_partPath($core['builtAt'], $name), $data)) return false;
		}
		$ok = $this->_write($dir . DIRECTORY_SEPARATOR . 'snapshot.php', $core)
			&& $this->_write($dir . DIRECTORY_SEPARATOR . 'meta.php', array(
				'v' => $core['v'], 'builtAt' => $core['builtAt'], 'today' => $core['today'], 'count' => $core['count'],
				'buildMs' => isset($core['buildMs']) ? (int) $core['buildMs'] : 0,
			));
		$keep = array((string) $core['builtAt']);
		if ($previous) $keep[] = (string) $previous['builtAt'];
		foreach ((array) glob($dir . DIRECTORY_SEPARATOR . 'part-*.php') as $file) {
			if (preg_match('/part-(\d+)-/', basename($file), $m) && !in_array($m[1], $keep, true)) @unlink($file);
		}
		// Plain JSON files of an older cache format.
		foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.json') as $file) @unlink($file);
		$this->clearLists();
		return $ok;
	}

	/**
	 * A part of a snapshot (read once per request).
	 *
	 * @param array $core
	 * @param string $name 'all', 'yYYYY' or 'trend'
	 * @return array|null
	 */
	public function getPart($core, $name) {
		$path = $this->_partPath($core['builtAt'], $name);
		if (!array_key_exists($path, $this->_parts)) {
			$data = $this->_read($path);
			$this->_parts[$path] = is_array($data) ? $data : null;
		}
		return $this->_parts[$path];
	}

	private function _partPath($builtAt, $name) {
		return $this->getDir() . DIRECTORY_SEPARATOR . 'part-' . (int) $builtAt . '-'
			. preg_replace('/[^a-z0-9]/', '', (string) $name) . '.php';
	}

	/**
	 * Remove every file of this journal (plugin disabled).
	 */
	public function clearAll() {
		$this->clearLists();
		$dir = $this->getDir();
		foreach (array('snapshot.php', 'meta.php', 'state.php', 'handoff.txt', 'request.txt', 'deferred.txt') as $name) {
			@unlink($dir . DIRECTORY_SEPARATOR . $name);
		}
		foreach ((array) glob($dir . DIRECTORY_SEPARATOR . 'part-*') as $file) @unlink($file);
		foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.json') as $file) @unlink($file);
		// Temporary files a stopped process left behind (snapshot.php.<pid>.<n>.tmp.php ...).
		foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.tmp.php') as $file) @unlink($file);
		@rmdir($dir . DIRECTORY_SEPARATOR . 'lists');
		if (!$this->_lockHandle) @unlink($dir . DIRECTORY_SEPARATOR . 'build.lock');
		@rmdir($dir);
	}

	// ------------------------------------------------------------------
	//  Rendered lists
	// ------------------------------------------------------------------

	/**
	 * @param string $key
	 * @param bool $keep a list that is never evicted (see putList())
	 * @return array|null
	 */
	public function getList($key, $keep = false) {
		$path = $this->_listPath($key, $keep);
		$data = $this->_read($path);
		if (!is_array($data)) return null;
		// Least recently used go first: mark the use (at most hourly).
		if (!$keep && @filemtime($path) < time() - 3600) @touch($path);
		return $data;
	}

	/**
	 * Keep the directory bounded: a crawler walking every filter
	 * combination must neither fill the disk nor push out the lists most
	 * visitors read. When MAX_LISTS evictable lists exist, the least
	 * recently used quarter goes; "keep" lists (default lists of each tab,
	 * filter names) never count and are never evicted.
	 *
	 * @param string $key
	 * @param array $list
	 * @param bool $keep
	 */
	public function putList($key, $list, $keep = false) {
		$dir = $this->getDir() . DIRECTORY_SEPARATOR . 'lists';
		if (!is_dir($dir)) @mkdir($dir, 0775, true);
		if (!$keep) {
			$times = array();
			foreach ((array) glob($dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
				if (strpos(basename($file), 'keep-') !== 0) $times[$file] = (int) @filemtime($file);
			}
			if (count($times) >= self::MAX_LISTS) {
				asort($times);
				foreach (array_slice(array_keys($times), 0, (int) (self::MAX_LISTS / 4)) as $file) @unlink($file);
			}
		}
		$this->_write($this->_listPath($key, $keep), $list);
	}

	/**
	 * Drop every rendered list (new snapshot, settings saved, article
	 * unpublished).
	 */
	public function clearLists() {
		$dir = $this->getDir() . DIRECTORY_SEPARATOR . 'lists';
		$files = glob($dir . DIRECTORY_SEPARATOR . '*');
		if ($files) foreach ($files as $file) @unlink($file);
	}

	private function _listPath($key, $keep) {
		return $this->getDir() . DIRECTORY_SEPARATOR . 'lists' . DIRECTORY_SEPARATOR
			. ($keep ? 'keep-' : '') . preg_replace('/[^a-f0-9]/', '', (string) $key) . '.php';
	}

	// ------------------------------------------------------------------
	//  Build state and hand-off
	// ------------------------------------------------------------------

	/**
	 * @return array ['started' => time of a build that has not ended (0: none),
	 *  'failures' => failed builds in a row, 'failedAt' => time of the last,
	 *  'error' => 'unfinished' | 'timeLimit' | exception message, 'limit' => seconds,
	 *  'version' => plugin version that recorded the failures]
	 */
	public function getState() {
		$data = $this->_read($this->getDir() . DIRECTORY_SEPARATOR . 'state.php');
		$state = array('started' => 0, 'failures' => 0, 'failedAt' => 0, 'error' => '', 'limit' => 0, 'version' => '');
		if (is_array($data)) {
			foreach ($state as $name => $default) {
				if (isset($data[$name])) $state[$name] = is_int($default) ? (int) $data[$name] : (string) $data[$name];
			}
		}
		return $state;
	}

	/**
	 * @param array $state see getState(); an empty array clears it
	 */
	public function setState($state) {
		$path = $this->getDir() . DIRECTORY_SEPARATOR . 'state.php';
		if (empty($state)) {
			@unlink($path);
			return;
		}
		$this->_write($path, $state);
	}

	/**
	 * @return int time of the last hand-off to the refresh request (0: none)
	 */
	public function getHandoffTime() {
		$file = $this->getDir() . DIRECTORY_SEPARATOR . 'handoff.txt';
		return is_file($file) ? (int) @file_get_contents($file) : 0;
	}

	/**
	 * @param int $time
	 */
	public function setHandoffTime($time) {
		@file_put_contents($this->getDir() . DIRECTORY_SEPARATOR . 'handoff.txt', (string) (int) $time);
	}

	/**
	 * @return int time a build was left to the next request (0: none)
	 */
	public function getDeferredTime() {
		$file = $this->getDir() . DIRECTORY_SEPARATOR . 'deferred.txt';
		return is_file($file) ? (int) @file_get_contents($file) : 0;
	}

	/**
	 * @param int $time 0 removes the mark
	 */
	public function setDeferredTime($time) {
		$file = $this->getDir() . DIRECTORY_SEPARATOR . 'deferred.txt';
		if ($time) {
			@file_put_contents($file, (string) (int) $time);
		} else {
			@unlink($file);
		}
	}

	/**
	 * @return int time an editor asked for "Refresh the cache now" and no
	 *  build has taken the request yet (0: none)
	 */
	public function getRequestTime() {
		$file = $this->getDir() . DIRECTORY_SEPARATOR . 'request.txt';
		return is_file($file) ? (int) @file_get_contents($file) : 0;
	}

	/**
	 * @param int $time 0 removes the request
	 */
	public function setRequestTime($time) {
		$file = $this->getDir() . DIRECTORY_SEPARATOR . 'request.txt';
		if ($time) {
			@file_put_contents($file, (string) (int) $time);
		} else {
			@unlink($file);
		}
	}

	// ------------------------------------------------------------------
	//  Build lock
	// ------------------------------------------------------------------

	/**
	 * Try to take the build lock without waiting. The OS releases it if
	 * the process dies, so a crashed build never blocks the next one.
	 *
	 * @param int $waitMs keep trying this long: isLocked() in another
	 *  request holds the lock for a moment only
	 * @return bool true when this request now holds the lock
	 */
	public function acquireLock($waitMs = 0) {
		if ($this->_lockHandle) return true;
		$handle = @fopen($this->getDir() . DIRECTORY_SEPARATOR . 'build.lock', 'c');
		if (!$handle) return false;
		$tries = 1 + (int) ceil(max(0, $waitMs) / 100);
		while (!flock($handle, LOCK_EX | LOCK_NB)) {
			if (--$tries <= 0) {
				fclose($handle);
				return false;
			}
			usleep(100000);
		}
		$this->_lockHandle = $handle;
		return true;
	}

	public function releaseLock() {
		if (!$this->_lockHandle) return;
		flock($this->_lockHandle, LOCK_UN);
		fclose($this->_lockHandle);
		$this->_lockHandle = null;
	}

	/**
	 * @return bool true when another request is building now
	 */
	public function isLocked() {
		if ($this->_lockHandle) return false;
		if (!$this->acquireLock()) return true;
		$this->releaseLock();
		return false;
	}

	// ------------------------------------------------------------------
	//  Files
	// ------------------------------------------------------------------

	private function _read($path) {
		if (!is_file($path)) return null;
		$raw = @file_get_contents($path);
		if ($raw === false || strpos($raw, self::GUARD) !== 0) return null;
		return json_decode(substr($raw, strlen(self::GUARD)), true);
	}

	/**
	 * Atomic write: readers see the old file or the new one, never half.
	 */
	private function _write($path, $data) {
		// No "<" or ">" in the data: titles and names can never form a PHP tag.
		$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
		if ($json === false) return false;
		$tmp = $path . '.' . getmypid() . '.' . mt_rand() . '.tmp.php'; // also a PHP file that stops at its first line
		if (@file_put_contents($tmp, self::GUARD . $json) === false) return false;
		if (!@rename($tmp, $path)) {
			// Windows may refuse to replace a file another process is reading.
			@unlink($path);
			if (!@rename($tmp, $path)) {
				@unlink($tmp);
				return false;
			}
		}
		return true;
	}
}
