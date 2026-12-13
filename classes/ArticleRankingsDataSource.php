<?php
/**
 * @file plugins/generic/articleRankings/classes/ArticleRankingsDataSource.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsDataSource
 * @brief Every database read of the plugin, OJS 3.4 / 3.5 edition.
 *
 * Usage comes from `metrics_submission` (the table behind OJS's own article
 * statistics):
 *   assoc_type 1048585 (ASSOC_TYPE_SUBMISSION)      = abstract page views
 *   assoc_type 515     (ASSOC_TYPE_SUBMISSION_FILE) = galley file downloads
 *   date = day of the usage
 * Supplementary file downloads (assoc_type 531) are not counted, so the
 * numbers mean the same as on OJS 3.3.
 *
 * The aggregate query runs ONLY while the ranking cache is (re)built —
 * never per page view. It uses only EXTRACT() and CASE, so it behaves the
 * same on MySQL/MariaDB and PostgreSQL.
 *
 * 3.4 ↔ 3.5 difference (picked by the database schema, not the version;
 * the answer is cached, see hasColumn()):
 *   issue of a publication   3.4 publication_settings 'issueId' | 3.5 publications.issue_id
 * The language of an article is submissions.locale on both, the column the
 * core reads (PKP\publication\DAO). publications.locale is a leftover on
 * sites upgraded from a fresh 3.3 install, no longer kept up to date.
 */

namespace APP\plugins\generic\articleRankings\classes;

use APP\facades\Repo;
use APP\issue\Collector as IssueCollector;
use PKP\core\PKPString;
use PKP\facades\Locale;
use PKP\submission\PKPSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ArticleRankingsDataSource
{
    public const ASSOC_SUBMISSION = 1048585;
    public const ASSOC_SUBMISSION_FILE = 515;

    /**
     * Does a table have a column? Only for columns whose presence differs
     * between OJS versions. Asked once and kept in
     * <OJS>/cache/articleRankings/schema.php with the OJS release it was
     * asked on: an OJS upgrade (which changes the schema) asks again.
     */
    public static function hasColumn(string $table, string $column): bool
    {
        static $known = null;
        $file = \PKP\core\Core::getBaseDir() . '/cache/articleRankings/schema.php';
        if ($known === null) {
            $xml = (string) @file_get_contents(\PKP\core\Core::getBaseDir() . '/dbscripts/xml/version.xml');
            $release = preg_match('#<release>\s*([^<\s]+)\s*</release>#', $xml, $m) ? $m[1] : '';
            $known = ['release' => $release, 'columns' => []];
            $raw = @file_get_contents($file);
            if (is_string($raw) && strpos($raw, ArticleRankingsCache::GUARD) === 0) {
                $data = json_decode(substr($raw, strlen(ArticleRankingsCache::GUARD)), true);
                if (is_array($data) && ($data['release'] ?? null) === $release && is_array($data['columns'] ?? null)) {
                    $known = $data;
                }
            }
        }
        $key = $table . '.' . $column;
        if (!array_key_exists($key, $known['columns'])) {
            $known['columns'][$key] = Schema::hasColumn($table, $column);
            if (!is_dir(dirname($file))) {
                @mkdir(dirname($file), 0775, true);
            }
            $tmp = $file . '.' . getmypid() . '.tmp.php';
            if (@file_put_contents($tmp, ArticleRankingsCache::GUARD . json_encode($known, JSON_HEX_TAG)) !== false) {
                if (!@rename($tmp, $file)) {
                    @unlink($file);
                    if (!@rename($tmp, $file)) {
                        @unlink($tmp);
                    }
                }
            }
        }
        return (bool) $known['columns'][$key];
    }

    /**
     * Usage of every article in ONE pass over the journal's rows. Rows
     * inside the recent window are grouped by month, older rows by year;
     * the two 30-day windows are summed in the same pass.
     *
     * @param int $contextId
     * @param string $windowStart First month grouped by month (YYYYMM)
     * @param string $last30From First day of the last 30 days (YYYYMMDD)
     * @param string $prev30From First day of the previous 30 days (YYYYMMDD)
     * @return array see the 3.3 edition: years, months, l30v, l30d, p30v, p30d, groups
     */
    public function fetchUsage($contextId, $windowStart, $last30From, $prev30From): array
    {
        $v = self::ASSOC_SUBMISSION;
        $d = self::ASSOC_SUBMISSION_FILE;
        $window = substr($windowStart, 0, 4) . '-' . substr($windowStart, 4, 2) . '-01';
        $l30 = self::isoDate($last30From);
        $p30 = self::isoDate($prev30From);
        // k = YYYYMM inside the window, YYYY before it.
        $key = 'CASE WHEN m.date >= ? THEN EXTRACT(YEAR FROM m.date) * 100 + EXTRACT(MONTH FROM m.date) ELSE EXTRACT(YEAR FROM m.date) END';
        $rows = DB::cursor(
            "SELECT m.submission_id AS sid, {$key} AS k,
                SUM(CASE WHEN m.assoc_type = {$v} THEN m.metric ELSE 0 END) AS v,
                SUM(CASE WHEN m.assoc_type = {$d} THEN m.metric ELSE 0 END) AS d,
                SUM(CASE WHEN m.assoc_type = {$v} AND m.date >= ? THEN m.metric ELSE 0 END) AS lv,
                SUM(CASE WHEN m.assoc_type = {$d} AND m.date >= ? THEN m.metric ELSE 0 END) AS ld,
                SUM(CASE WHEN m.assoc_type = {$v} AND m.date >= ? AND m.date < ? THEN m.metric ELSE 0 END) AS pv,
                SUM(CASE WHEN m.assoc_type = {$d} AND m.date >= ? AND m.date < ? THEN m.metric ELSE 0 END) AS pd
            FROM metrics_submission m
            WHERE m.context_id = ? AND m.assoc_type IN ({$v}, {$d})
            GROUP BY m.submission_id, k",
            [$window, $l30, $l30, $p30, $l30, $p30, $l30, (int) $contextId]
        );
        $out = ['years' => [], 'months' => [],
            'l30v' => [], 'l30d' => [], 'p30v' => [], 'p30d' => [], 'groups' => 0];
        foreach ($rows as $row) {
            $out['groups']++;
            $sid = (int) $row->sid;
            $k = (int) $row->k;
            $views = (int) $row->v;
            $downloads = (int) $row->d;
            $year = $k >= 100000 ? intdiv($k, 100) : $k;
            $out['years'][$year]['v'][$sid] = ($out['years'][$year]['v'][$sid] ?? 0) + $views;
            $out['years'][$year]['d'][$sid] = ($out['years'][$year]['d'][$sid] ?? 0) + $downloads;
            if ($k >= 100000) {
                $ym = (string) $k;
                $out['months'][$ym]['v'][$sid] = $views;
                $out['months'][$ym]['d'][$sid] = $downloads;
                foreach (['lv' => 'l30v', 'ld' => 'l30d', 'pv' => 'p30v', 'pd' => 'p30d'] as $col => $target) {
                    $n = (int) $row->$col;
                    if ($n) {
                        $out[$target][$sid] = ($out[$target][$sid] ?? 0) + $n;
                    }
                }
            }
        }
        foreach ($out['years'] as $year => $pair) {
            $out['years'][$year] += ['v' => [], 'd' => []];
        }
        foreach ($out['months'] as $ym => $pair) {
            $out['months'][$ym] += ['v' => [], 'd' => []];
        }
        return $out;
    }

    /**
     * Every currently published article with what the filters need.
     * Articles in an unpublished issue are left out.
     *
     * @return array submissionId => [sectionId, issueId, publicationYear, locale]
     */
    public function fetchArticleIndex($contextId): array
    {
        $issues = [];
        foreach (DB::select(
            'SELECT i.issue_id, i.year, i.date_published FROM issues i WHERE i.journal_id = ? AND i.published = 1',
            [(int) $contextId]
        ) as $row) {
            $year = (int) $row->year;
            if (!$year && $row->date_published) {
                $year = (int) substr($row->date_published, 0, 4);
            }
            $issues[(int) $row->issue_id] = $year;
        }

        $issueColumn = self::hasColumn('publications', 'issue_id');

        $issueIds = [];
        if (!$issueColumn) {
            foreach (DB::select(
                "SELECT ps.publication_id, ps.setting_value
                FROM publication_settings ps
                JOIN submissions s ON s.current_publication_id = ps.publication_id
                WHERE s.context_id = ? AND s.status = ? AND ps.setting_name = 'issueId'",
                [(int) $contextId, PKPSubmission::STATUS_PUBLISHED]
            ) as $row) {
                $issueIds[(int) $row->publication_id] = (int) $row->setting_value;
            }
        }

        $out = [];
        foreach (DB::select(
            'SELECT s.submission_id, p.publication_id, p.section_id, s.locale, p.date_published'
                . ($issueColumn ? ', p.issue_id' : '') . '
            FROM submissions s
            JOIN publications p ON p.publication_id = s.current_publication_id
            WHERE s.context_id = ? AND s.status = ?
            ORDER BY s.submission_id',
            [(int) $contextId, PKPSubmission::STATUS_PUBLISHED]
        ) as $row) {
            $issueId = $issueColumn ? (int) $row->issue_id : ($issueIds[(int) $row->publication_id] ?? 0);
            if ($issueId && !isset($issues[$issueId])) {
                continue; // issue not published
            }
            $year = $issueId ? $issues[$issueId] : 0;
            if (!$year && $row->date_published) {
                $year = (int) substr($row->date_published, 0, 4);
            }
            $out[(int) $row->submission_id] = [
                (int) $row->section_id,
                $issueId,
                $year,
                (string) $row->locale,
            ];
        }
        return $out;
    }

    /**
     * Display data for the listed articles (at most one list length).
     *
     * No address is made here: the result is cached and shared by all
     * visitors, links are added for each request (see getList()).
     *
     * @return array submissionId => ['title', 'titleHtml', 'authors', 'issue', 'bestId']
     *  (articles no longer published are left out)
     */
    public function hydrate(array $submissionIds): array
    {
        $out = [];
        $issueLabels = [];
        foreach ($submissionIds as $sid) {
            $submission = Repo::submission()->get((int) $sid);
            if (!$submission || (int) $submission->getData('status') !== PKPSubmission::STATUS_PUBLISHED) {
                continue;
            }
            $publication = $submission->getCurrentPublication();
            if (!$publication) {
                continue;
            }

            $authors = [];
            foreach ($publication->getData('authors') ?? [] as $author) {
                $name = trim((string) $author->getFullName());
                if ($name !== '') {
                    $authors[] = $name;
                }
            }

            $issueId = (int) $publication->getData('issueId');
            if ($issueId && !array_key_exists($issueId, $issueLabels)) {
                $issue = Repo::issue()->get($issueId, (int) $submission->getData('contextId'));
                $issueLabels[$issueId] = $issue ? (string) $issue->getIssueIdentification() : '';
            }

            // Titles may carry inline markup (italics, sub/superscript) on 3.4+.
            $titleHtml = PKPString::stripUnsafeHtml((string) $publication->getLocalizedFullTitle(null, 'html'));
            $out[(int) $sid] = [
                'title' => trim((string) $publication->getLocalizedFullTitle(null, 'text')),
                'titleHtml' => $titleHtml,
                'authors' => $authors,
                'issue' => $issueId ? $issueLabels[$issueId] : '',
                'bestId' => (string) $submission->getBestId(),
            ];
        }
        return $out;
    }

    /**
     * Section titles of a journal in the interface language.
     *
     * @return array sectionId => title
     */
    public function getSectionTitles($contextId): array
    {
        $out = [];
        $sections = Repo::section()->getCollector()->filterByContextIds([(int) $contextId])->getMany();
        foreach ($sections as $section) {
            $out[(int) $section->getId()] = (string) $section->getLocalizedTitle();
        }
        return $out;
    }

    /**
     * Published issue labels, newest first.
     *
     * @return array issueId => label
     */
    public function getIssueLabels($contextId): array
    {
        $out = [];
        $issues = Repo::issue()->getCollector()
            ->filterByContextIds([(int) $contextId])
            ->filterByPublished(true)
            ->orderBy(IssueCollector::ORDERBY_PUBLISHED_ISSUES)
            ->getMany();
        foreach ($issues as $issue) {
            $out[(int) $issue->getId()] = (string) $issue->getIssueIdentification();
        }
        return $out;
    }

    /**
     * Display names of locale codes.
     *
     * @return array locale => name
     */
    public function getLocaleNames(array $locales): array
    {
        $out = [];
        foreach ($locales as $locale) {
            $metadata = Locale::getMetadata($locale);
            $out[$locale] = $metadata ? $metadata->getDisplayName() : $locale;
        }
        return $out;
    }

    /**
     * YYYYMMDD → YYYY-MM-DD
     */
    private static function isoDate(string $ymd): string
    {
        return substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2) . '-' . substr($ymd, 6, 2);
    }
}
