<?php
/**
 * @file plugins/generic/articleRankings/classes/ArticleRankingsPresenter.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsPresenter
 * @brief Turns a ranked list into the view model every view template reads.
 *
 * All five views (table, podium, cards, bars, editorial) receive the same
 * array; numbers are already formatted for the interface language, the
 * trend line is precomputed and everything a template prints is either
 * plain text (escaped in the template) or markup built here from escaped
 * parts.
 */

namespace APP\plugins\generic\articleRankings\classes;

use APP\plugins\generic\articleRankings\ArticleRankingsPlugin;
use PKP\core\PKPApplication;
use PKP\facades\Locale;

class ArticleRankingsPresenter {

	/** @var ArticleRankingsPlugin */
	private $_plugin;

	/** @var ArticleRankingsService */
	private $_service;

	/**
	 * @param ArticleRankingsPlugin $plugin
	 * @param ArticleRankingsService $service
	 */
	public function __construct($plugin, $service) {
		$this->_plugin = $plugin;
		$this->_service = $service;
	}

	// ------------------------------------------------------------------
	//  Query validation
	// ------------------------------------------------------------------

	/**
	 * Validate request parameters against the settings and the snapshot.
	 * Anything unknown falls back to the default: invented parameters only
	 * ever reach the cached default lists.
	 *
	 * @param array $params raw request values
	 * @param array $settings
	 * @param array $snapshot
	 * @param array $filters getFilterOptions()
	 * @return array tab, period, section, pub, lang
	 */
	public function validateQuery($params, $settings, $snapshot, $filters) {
		$tabs = $settings['tabs'];
		$default = in_array($settings['defaultTab'], $tabs, true) ? $settings['defaultTab'] : $tabs[0];
		$tab = isset($params['tab']) && in_array($params['tab'], $tabs, true) ? $params['tab'] : $default;

		$periods = $this->_service->getPeriods($snapshot);
		$period = isset($params['period']) && in_array($params['period'], $periods, true)
			? $params['period'] : $settings['defaultPeriod'];

		$query = array('tab' => $tab, 'period' => $period, 'section' => 0, 'pub' => '', 'lang' => '');
		if (!$settings['showFilters']) return $query;

		// Array values (?pub[]=x) are ignored like any other unknown value.
		$section = isset($params['section']) && is_scalar($params['section']) ? (int) $params['section'] : 0;
		if ($section && isset($filters['sections'][$section])) $query['section'] = $section;

		$pub = isset($params['pub']) && is_scalar($params['pub']) ? (string) $params['pub'] : '';
		if (preg_match('/^y(\d{4})$/', $pub, $m) && isset($filters['pubs'][(int) $m[1]])) {
			$query['pub'] = $pub;
		} elseif (preg_match('/^i(\d+)$/', $pub, $m)) {
			foreach ($filters['pubs'] as $issues) {
				if (isset($issues[(int) $m[1]])) {
					$query['pub'] = $pub;
					break;
				}
			}
		}

		$lang = isset($params['lang']) && is_scalar($params['lang']) ? (string) $params['lang'] : '';
		if ($lang !== '' && isset($filters['langs'][$lang])) $query['lang'] = $lang;

		// A year or issue without usage in the period (an old link, or a
		// choice sent without the page script) gives no list: fall back to
		// the issue's year, then to all publications.
		if ($query['pub'] !== '') {
			$valid = $this->validPubs($snapshot, $tab, $period);
			if (!isset($valid[$query['pub']])) {
				$year = $this->_issueYear($filters, $query['pub']);
				$query['pub'] = $year && isset($valid['y' . $year]) ? 'y' . $year : '';
			}
		}
		return $query;
	}

	/**
	 * Years and issues ("y2024", "i12") with usage in a period, for a tab.
	 *
	 * @param array $snapshot
	 * @param string $tab
	 * @param string $period
	 * @return array pub key => true
	 */
	public function validPubs($snapshot, $tab, $period) {
		$usage = $this->_service->getPubUsage($snapshot);
		if ($tab === 'rising') return array_fill_keys($usage['rising'], true);
		$views = isset($usage['v'][$period]) ? $usage['v'][$period] : array();
		$downloads = isset($usage['d'][$period]) ? $usage['d'][$period] : array();
		if ($tab === 'read') return array_fill_keys($views, true);
		if ($tab === 'download') return array_fill_keys($downloads, true);
		return array_fill_keys(array_merge($views, $downloads), true);
	}

	/**
	 * @param array $filters getFilterOptions()
	 * @param string $pub "i<issue id>"
	 * @return int the year the issue is listed under, 0 when not an issue
	 */
	private function _issueYear($filters, $pub) {
		if (!preg_match('/^i(\d+)$/', $pub, $m)) return 0;
		foreach ($filters['pubs'] as $year => $issues) {
			if (isset($issues[(int) $m[1]])) return (int) $year;
		}
		return 0;
	}

	// ------------------------------------------------------------------
	//  View model
	// ------------------------------------------------------------------

	/**
	 * @param PKPRequest $request
	 * @param array $settings
	 * @param array $snapshot
	 * @param array $query validated
	 * @param array $filters getFilterOptions()
	 * @param array $options 'preview' => bool (no links in tabs/filters)
	 * @return array
	 */
	public function build($request, $settings, $snapshot, $query, $filters, $options = array()) {
		$preview = !empty($options['preview']);
		$list = $this->_service->getList($request, $snapshot, $query, $settings['listLength']);
		$tab = $query['tab'];
		$currentYear = (int) substr($snapshot['today'], 0, 4);

		$tabs = array();
		foreach ($settings['tabs'] as $key) {
			$tabs[] = array(
				'key'     => $key,
				'label'   => __('plugins.generic.articleRankings.tab.' . $key),
				'url'     => $preview ? '' : $this->_url($request, array_merge($query, array('tab' => $key))),
				'current' => $key === $tab,
			);
		}

		// Linked filters: with a year or issue chosen, only the periods it has
		// usage in; with a period chosen, only the years and issues with
		// usage in it (the page script does the same while choosing).
		$linked = !$preview && $settings['showFilters'];
		$periods = array();
		$link = array('periods' => array(), 'pubs' => array(), 'valid' => array());
		foreach ($this->_service->getPeriods($snapshot) as $key) {
			$label = $this->periodLabel($key, $currentYear);
			if ($linked && $tab !== 'rising') {
				$valid = $this->validPubs($snapshot, $tab, $key);
				$link['periods'][] = array($key, $label);
				$link['valid'][$key] = array_keys($valid);
				if ($query['pub'] !== '' && !isset($valid[$query['pub']])) continue;
			}
			$periods[] = array('key' => $key, 'label' => $label, 'selected' => $key === $query['period']);
		}
		$validPubs = $linked ? $this->validPubs($snapshot, $tab, $query['period']) : null;
		if ($linked) {
			foreach ($filters['pubs'] as $year => $issues) {
				$link['pubs'][] = array('y' . $year, (string) $year, '');
				foreach ($issues as $issueId => $label) $link['pubs'][] = array('i' . $issueId, $label, 'y' . $year);
			}
		}

		$maxBar = $maxValue = 0;
		foreach ($list['rows'] as $row) {
			$maxBar = max($maxBar, $row['views'] + $row['downloads']);
			$maxValue = max($maxValue, $row['value']);
		}

		$rows = array();
		foreach ($list['rows'] as $row) {
			$rows[] = $this->_row($row, $tab, $maxBar, $maxValue, $list['movement']);
		}

		$accent = $settings['accentColor'];
		return array(
			'preview'     => $preview,
			'view'        => $settings['view'],
			'look'        => $settings['look'],
			'accent'      => $accent,
			'onAccent'    => $accent ? self::textOn($accent) : '',
			'tabs'        => $tabs,
			'showTabs'    => count($tabs) > 1,
			'tab'         => $tab,
			'tabLabel'    => __('plugins.generic.articleRankings.tab.' . $tab),
			'valueHeading' => __('plugins.generic.articleRankings.col.value.' . $tab),
			'periods'     => $periods,
			'period'      => $query['period'],
			'periodLabel' => $tab === 'rising'
				? __('plugins.generic.articleRankings.period.risingWindow')
				: $this->periodLabel($query['period'], $currentYear),
			'showPeriod'  => $tab !== 'rising',
			'query'       => $query,
			'showFilters' => (bool) $settings['showFilters'] && !$preview,
			'filters'     => $this->_filterChoices($filters, $query, $validPubs),
			// For js/articleRankings.js; no HTML tags can form (JSON_HEX_*), the template escapes it as an attribute.
			'linkJson'    => $linked && $tab !== 'rising' && $link['pubs']
				? json_encode($link, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '',
			'formAction'  => $preview ? '' : $this->_url($request, array()),
			'resetUrl'    => $preview ? '' : $this->_url($request, array('tab' => $tab)),
			'rows'        => $rows,
			'rowCount'    => count($rows),
			'total'       => (int) $list['total'],
			'movement'    => (bool) $list['movement'],
			'updated'     => $this->formatDateTime((int) $snapshot['builtAt']),
		);
	}

	/**
	 * One display row.
	 */
	private function _row($row, $tab, $maxBar, $maxValue, $movement) {
		$out = array(
			'rank'      => (int) $row['rank'],
			'url'       => $row['url'],
			'titleHtml' => $row['titleHtml'],
			'title'     => $row['title'],
			'authors'   => $this->authorLine($row['authors'], 3),
			'authorsShort' => $this->authorLine($row['authors'], 2),
			'issue'     => $row['issue'],
			'value'     => self::formatNumber($row['value']),
			'views'     => self::formatNumber($row['views']),
			'downloads' => self::formatNumber($row['downloads']),
			'barViews'  => $maxBar ? round($row['views'] / $maxBar * 100, 1) : 0,
			'barDownloads' => $maxBar ? round($row['downloads'] / $maxBar * 100, 1) : 0,
			'barValue'  => $maxValue ? round($row['value'] / $maxValue * 100, 1) : 0,
			'trend'     => self::trendPoints($row['trend'], 96, 28),
			'increase'  => $row['increase'] !== null ? self::formatNumber($row['increase']) : '',
			'unit'      => self::countText('plugins.generic.articleRankings.unit.' . $tab, $row['value']),
			'split'     => __('plugins.generic.articleRankings.split', array(
				'views'     => self::countText('plugins.generic.articleRankings.count.views', $row['views'], array('count' => self::formatNumber($row['views']))),
				'downloads' => self::countText('plugins.generic.articleRankings.count.downloads', $row['downloads'], array('count' => self::formatNumber($row['downloads']))),
			)),
		);

		// 30-day growth (cards): views + downloads, last 30 vs previous 30 days.
		if ($row['prev30'] > 0) {
			$pct = (int) round($row['growth'] * 100);
			$out['growth'] = array(
				'dir'  => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'same'),
				'text' => self::formatPercent(abs($pct)),
			);
		} elseif ($row['last30'] > 0) {
			$out['growth'] = array('dir' => 'new', 'text' => __('plugins.generic.articleRankings.move.new'));
		} else {
			$out['growth'] = null;
		}

		// Rank movement (editorial).
		$out['move'] = null;
		if ($movement && isset($row['move'])) {
			if ($row['move'] === 'new') {
				$out['move'] = array('dir' => 'new', 'text' => __('plugins.generic.articleRankings.move.new'),
					'label' => __('plugins.generic.articleRankings.move.newLabel'));
			} elseif ($row['move'] > 0) {
				$out['move'] = array('dir' => 'up', 'text' => '▲ ' . $row['move'],
					'label' => self::countText('plugins.generic.articleRankings.move.upLabel', $row['move'], array('places' => $row['move'])));
			} elseif ($row['move'] < 0) {
				$out['move'] = array('dir' => 'down', 'text' => '▼ ' . abs($row['move']),
					'label' => self::countText('plugins.generic.articleRankings.move.downLabel', abs($row['move']), array('places' => abs($row['move']))));
			} else {
				$out['move'] = array('dir' => 'same', 'text' => '=',
					'label' => __('plugins.generic.articleRankings.move.sameLabel'));
			}
		}
		return $out;
	}

	/**
	 * Select options of the filter form, marked with the current choice.
	 *
	 * @param array $filters getFilterOptions()
	 * @param array $query
	 * @param array|null $validPubs validPubs() of the chosen period: years
	 *  and issues without usage in it are left out (null: all)
	 */
	private function _filterChoices($filters, $query, $validPubs = null) {
		$pubs = array();
		foreach ($filters['pubs'] as $year => $issues) {
			$group = array('year' => (int) $year, 'value' => 'y' . $year, 'selected' => $query['pub'] === 'y' . $year, 'issues' => array());
			foreach ($issues as $issueId => $label) {
				if ($validPubs !== null && !isset($validPubs['i' . $issueId])) continue;
				$group['issues'][] = array('value' => 'i' . $issueId, 'label' => $label, 'selected' => $query['pub'] === 'i' . $issueId);
			}
			// A year listed only for its issues (its articles carry another year) cannot be chosen itself.
			$group['disabled'] = $validPubs !== null && !isset($validPubs['y' . $year]);
			if ($group['disabled'] && !$group['issues']) continue;
			$pubs[] = $group;
		}
		return array(
			'sections' => count($filters['sections']) > 1 ? $filters['sections'] : array(),
			'pubs'     => $pubs,
			'langs'    => count($filters['langs']) > 1 ? $filters['langs'] : array(),
		);
	}

	/**
	 * @param PKPRequest $request
	 * @param array $params non-default query values
	 * @return string
	 */
	private function _url($request, $params) {
		$clean = array();
		foreach ($params as $key => $value) {
			if ($value === '' || $value === 0 || $value === null) continue;
			$clean[$key] = $value;
		}
		return $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, null, null, $clean);
	}

	// ------------------------------------------------------------------
	//  Formatting
	// ------------------------------------------------------------------

	/**
	 * @param string $key period key
	 * @param int $currentYear
	 * @return string
	 */
	public function periodLabel($key, $currentYear) {
		if ($key === 'year') return __('plugins.generic.articleRankings.period.year', array('year' => $currentYear));
		if ($key === 'lastyear') return __('plugins.generic.articleRankings.period.lastyear', array('year' => $currentYear - 1));
		if (preg_match('/^y(\d{4})$/', $key, $m)) return $m[1];
		return __('plugins.generic.articleRankings.period.' . $key);
	}

	/**
	 * "A, B, C et al."
	 *
	 * @param string[] $authors
	 * @param int $max
	 * @return string
	 */
	public function authorLine($authors, $max) {
		if (count($authors) <= $max) return implode(', ', $authors);
		return implode(', ', array_slice($authors, 0, $max)) . ' ' . __('plugins.generic.articleRankings.etAl');
	}

	/**
	 * Thousands separator of the interface language.
	 *
	 * @param int $n
	 * @return string
	 */
	public static function formatNumber($n) {
		$locale = Locale::getLocale();
		$sep = (strpos($locale, 'en') === 0) ? ',' : '.';
		return number_format((int) $n, 0, ',', $sep);
	}

	/**
	 * Translation of a text with a count in it: the key followed by ".one"
	 * when the count is exactly one (English and Spanish use the singular
	 * there; Turkish gives both keys the same text).
	 *
	 * @param string $key
	 * @param int|float $count
	 * @param array $params
	 * @return string
	 */
	public static function countText($key, $count, $params = array()) {
		return __($key . ((int) $count === 1 ? '.one' : ''), $params);
	}

	/**
	 * @param int $n
	 * @return string "%23" in Turkish, "23%" otherwise
	 */
	public static function formatPercent($n) {
		$number = self::formatNumber($n);
		return strpos(Locale::getLocale(), 'tr') === 0 ? '%' . $number : $number . '%';
	}

	/**
	 * Date and time of the last refresh in the interface language.
	 *
	 * @param int $timestamp
	 * @return string
	 */
	public static function formatDateTime($timestamp) {
		if (class_exists('\IntlDateFormatter')) {
			$formatter = new \IntlDateFormatter(
				str_replace('_', '-', Locale::getLocale()),
				\IntlDateFormatter::LONG,
				\IntlDateFormatter::SHORT,
				date_default_timezone_get()
			);
			$text = $formatter->format($timestamp);
			if ($text) return $text;
		}
		return date('Y-m-d H:i', $timestamp);
	}

	/**
	 * SVG polyline points of a trend (empty string when no data).
	 *
	 * @param int[] $values
	 * @param int $width
	 * @param int $height
	 * @return string
	 */
	public static function trendPoints($values, $width, $height) {
		$n = count($values);
		if ($n < 2) return '';
		$max = max($values);
		$min = min($values);
		$pad = 3;
		$step = ($width - 2 * $pad) / ($n - 1);
		$points = array();
		foreach ($values as $i => $v) {
			$y = $max === $min ? $height / 2 : $height - $pad - (($v - $min) / ($max - $min)) * ($height - 2 * $pad);
			$points[] = round($pad + $i * $step, 1) . ',' . round($y, 1);
		}
		return implode(' ', $points);
	}

	/**
	 * Black or white text on a background colour (WCAG relative luminance).
	 *
	 * @param string $hex #rrggbb
	 * @return string
	 */
	public static function textOn($hex) {
		$rgb = array(hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
		$lum = 0;
		foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
			$c = $rgb[$i] / 255;
			$c = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
			$lum += $weight * $c;
		}
		// Contrast with white vs with black; pick the larger.
		return (1.05 / ($lum + 0.05)) >= (($lum + 0.05) / 0.05) ? '#ffffff' : '#000000';
	}
}
