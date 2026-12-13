<?php
/**
 * @file plugins/generic/articleRankings/classes/ArticleRankingsDataSource.inc.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsDataSource
 * @brief Every database read of the plugin, OJS 3.3 edition.
 *
 * Usage comes from the 3.3 `metrics` table:
 *   assoc_type 1048585 (ASSOC_TYPE_SUBMISSION)      = abstract page views
 *   assoc_type 515     (ASSOC_TYPE_SUBMISSION_FILE) = galley file downloads
 *   metric_type 'ojs::counter', month = YYYYMM, day = YYYYMMDD
 *
 * The aggregate query runs ONLY while the ranking cache is (re)built —
 * never per page view. It uses only SUBSTR() and CASE, so it behaves
 * the same on MySQL/MariaDB and PostgreSQL.
 *
 * Only columns every OJS 3.3 database has are read. The article language
 * is submissions.locale, the column OJS 3.3 itself reads:
 * publications.locale exists on fresh 3.3 installs only (the 3.2 -> 3.3
 * upgrade moves the language to submissions and drops it).
 */

class ArticleRankingsDataSource {

	const ASSOC_SUBMISSION = 1048585;
	const ASSOC_SUBMISSION_FILE = 515;
	const METRIC_TYPE = 'ojs::counter';
	const STATUS_PUBLISHED = 3;

	/**
	 * Usage of every article in ONE pass over the journal's metrics rows
	 * (the 3.3 table has no index on month/day, so every extra query would
	 * be another full pass). Rows inside the recent window are grouped by
	 * month, older rows by year; the two 30-day windows are summed in the
	 * same pass.
	 *
	 * @param int $contextId
	 * @param string $windowStart First month grouped by month (YYYYMM)
	 * @param string $last30From First day of the last 30 days (YYYYMMDD)
	 * @param string $prev30From First day of the previous 30 days (YYYYMMDD)
	 * @return array [
	 *   'years'  => [YYYY => ['v' => [sid => n], 'd' => [sid => n]]],  (all months included)
	 *   'months' => [YYYYMM => ['v' => [sid => n], 'd' => [sid => n]]], (window only)
	 *   'l30v', 'l30d', 'p30v', 'p30d' => [sid => n],
	 *   'groups' => number of grouped rows read ]
	 */
	public function fetchUsage($contextId, $windowStart, $last30From, $prev30From) {
		$v = self::ASSOC_SUBMISSION;
		$d = self::ASSOC_SUBMISSION_FILE;
		$key = 'CASE WHEN m.month >= ? THEN m.month ELSE SUBSTR(m.month, 1, 4) END';
		$rows = $this->_select(
			"SELECT m.submission_id AS sid, $key AS k,
				SUM(CASE WHEN m.assoc_type = $v THEN m.metric ELSE 0 END) AS v,
				SUM(CASE WHEN m.assoc_type = $d THEN m.metric ELSE 0 END) AS d,
				SUM(CASE WHEN m.assoc_type = $v AND m.day >= ? THEN m.metric ELSE 0 END) AS lv,
				SUM(CASE WHEN m.assoc_type = $d AND m.day >= ? THEN m.metric ELSE 0 END) AS ld,
				SUM(CASE WHEN m.assoc_type = $v AND m.day >= ? AND m.day < ? THEN m.metric ELSE 0 END) AS pv,
				SUM(CASE WHEN m.assoc_type = $d AND m.day >= ? AND m.day < ? THEN m.metric ELSE 0 END) AS pd
			FROM metrics m
			WHERE m.metric_type = ? AND m.context_id = ?
				AND m.assoc_type IN ($v, $d)
				AND m.submission_id IS NOT NULL AND m.month IS NOT NULL
			GROUP BY m.submission_id, k",
			array(
				(string) $windowStart,
				$last30From, $last30From,
				$prev30From, $last30From, $prev30From, $last30From,
				self::METRIC_TYPE, (int) $contextId,
			)
		);
		$out = array('years' => array(), 'months' => array(),
			'l30v' => array(), 'l30d' => array(), 'p30v' => array(), 'p30d' => array(), 'groups' => 0);
		foreach ($rows as $row) {
			$out['groups']++;
			$sid = (int) $row->sid;
			$k = (string) $row->k;
			$views = (int) $row->v;
			$downloads = (int) $row->d;
			$year = (int) substr($k, 0, 4);
			if (!isset($out['years'][$year])) $out['years'][$year] = array('v' => array(), 'd' => array());
			$out['years'][$year]['v'][$sid] = (isset($out['years'][$year]['v'][$sid]) ? $out['years'][$year]['v'][$sid] : 0) + $views;
			$out['years'][$year]['d'][$sid] = (isset($out['years'][$year]['d'][$sid]) ? $out['years'][$year]['d'][$sid] : 0) + $downloads;
			if (strlen($k) === 6) {
				if (!isset($out['months'][$k])) $out['months'][$k] = array('v' => array(), 'd' => array());
				$out['months'][$k]['v'][$sid] = $views;
				$out['months'][$k]['d'][$sid] = $downloads;
				foreach (array('lv' => 'l30v', 'ld' => 'l30d', 'pv' => 'p30v', 'pd' => 'p30d') as $col => $target) {
					$n = (int) $row->$col;
					if ($n) $out[$target][$sid] = (isset($out[$target][$sid]) ? $out[$target][$sid] : 0) + $n;
				}
			}
		}
		return $out;
	}

	/**
	 * Every currently published article with what the filters need.
	 * Articles in an unpublished issue are left out.
	 *
	 * @param int $contextId
	 * @return array submissionId => [sectionId, issueId, publicationYear, locale]
	 */
	public function fetchArticleIndex($contextId) {
		$issues = array();
		foreach ($this->_select(
			'SELECT i.issue_id, i.year, i.date_published FROM issues i WHERE i.journal_id = ? AND i.published = 1',
			array((int) $contextId)
		) as $row) {
			$year = (int) $row->year;
			if (!$year && $row->date_published) $year = (int) substr($row->date_published, 0, 4);
			$issues[(int) $row->issue_id] = $year;
		}

		$issueIds = array();
		foreach ($this->_select(
			"SELECT ps.publication_id, ps.setting_value
			FROM publication_settings ps
			JOIN submissions s ON s.current_publication_id = ps.publication_id
			WHERE s.context_id = ? AND s.status = ? AND ps.setting_name = 'issueId'",
			array((int) $contextId, self::STATUS_PUBLISHED)
		) as $row) {
			$issueIds[(int) $row->publication_id] = (int) $row->setting_value;
		}

		$out = array();
		foreach ($this->_select(
			'SELECT s.submission_id, p.publication_id, p.section_id, s.locale, p.date_published
			FROM submissions s
			JOIN publications p ON p.publication_id = s.current_publication_id
			WHERE s.context_id = ? AND s.status = ?
			ORDER BY s.submission_id',
			array((int) $contextId, self::STATUS_PUBLISHED)
		) as $row) {
			$issueId = isset($issueIds[(int) $row->publication_id]) ? $issueIds[(int) $row->publication_id] : 0;
			if ($issueId && !isset($issues[$issueId])) continue; // issue not published
			$year = $issueId ? $issues[$issueId] : 0;
			if (!$year && $row->date_published) $year = (int) substr($row->date_published, 0, 4);
			$out[(int) $row->submission_id] = array(
				(int) $row->section_id,
				$issueId,
				$year,
				(string) $row->locale,
			);
		}
		return $out;
	}

	/**
	 * Display data for the listed articles (at most one list length).
	 *
	 * No address is made here: the result is cached and shared by all
	 * visitors, links are added for each request (see getList()).
	 *
	 * @param array $submissionIds
	 * @return array submissionId => ['title', 'titleHtml', 'authors', 'issue', 'bestId']
	 *  (articles no longer published are left out)
	 */
	public function hydrate($submissionIds) {
		$out = array();
		if (empty($submissionIds)) return $out;
		$issueDao = DAORegistry::getDAO('IssueDAO');
		$issueLabels = array();
		foreach ($submissionIds as $sid) {
			$submission = Services::get('submission')->get((int) $sid);
			if (!$submission || (int) $submission->getData('status') !== self::STATUS_PUBLISHED) continue;
			$publication = $submission->getCurrentPublication();
			if (!$publication) continue;

			$authors = array();
			foreach ((array) $publication->getData('authors') as $author) {
				$name = trim($author->getFullName());
				if ($name !== '') $authors[] = $name;
			}

			$issueId = (int) $publication->getData('issueId');
			if ($issueId && !array_key_exists($issueId, $issueLabels)) {
				$issue = $issueDao->getById($issueId, $submission->getData('contextId'));
				$issueLabels[$issueId] = $issue ? $issue->getIssueIdentification() : '';
			}

			$title = trim((string) $publication->getLocalizedFullTitle());
			$out[(int) $sid] = array(
				'title'     => $title,
				// 3.3 titles are plain text: the template escapes them.
				'titleHtml' => htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
				'authors'   => $authors,
				'issue'     => $issueId ? $issueLabels[$issueId] : '',
				'bestId'    => (string) $submission->getBestId(),
			);
		}
		return $out;
	}

	/**
	 * Section titles of a journal in the interface language.
	 *
	 * @param int $contextId
	 * @return array sectionId => title
	 */
	public function getSectionTitles($contextId) {
		$out = array();
		$sections = DAORegistry::getDAO('SectionDAO')->getByContextId((int) $contextId);
		while ($section = $sections->next()) {
			$out[(int) $section->getId()] = (string) $section->getLocalizedTitle();
		}
		return $out;
	}

	/**
	 * Published issue labels, newest first.
	 *
	 * @param int $contextId
	 * @return array issueId => label
	 */
	public function getIssueLabels($contextId) {
		$out = array();
		$issues = DAORegistry::getDAO('IssueDAO')->getPublishedIssues((int) $contextId);
		while ($issue = $issues->next()) {
			$out[(int) $issue->getId()] = (string) $issue->getIssueIdentification();
		}
		return $out;
	}

	/**
	 * Display names of locale codes.
	 *
	 * @param array $locales
	 * @return array locale => name
	 */
	public function getLocaleNames($locales) {
		$all = AppLocale::getAllLocales();
		$out = array();
		foreach ($locales as $locale) {
			$out[$locale] = isset($all[$locale]) ? $all[$locale] : $locale;
		}
		return $out;
	}

	/**
	 * @return iterable of stdClass rows
	 */
	private function _select($sql, $params) {
		return DAORegistry::getDAO('UserDAO')->retrieve($sql, $params);
	}
}
