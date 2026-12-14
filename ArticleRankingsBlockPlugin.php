<?php
/**
 * @file plugins/generic/articleRankings/ArticleRankingsBlockPlugin.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsBlockPlugin
 * @brief Optional sidebar block: the first few articles of one ranking and a
 *  "see all" link to the page. It does not replace any other block.
 *
 * The block is shown on every page of the site, so it never runs the
 * aggregate query itself: without a cached snapshot it stays empty and
 * the build is scheduled after the response.
 */

namespace APP\plugins\generic\articleRankings;

use APP\plugins\generic\articleRankings\classes\ArticleRankingsPresenter;
use PKP\core\PKPApplication;
use PKP\plugins\BlockPlugin;

class ArticleRankingsBlockPlugin extends BlockPlugin
{
    /** @var ArticleRankingsPlugin */
    protected $_parentPlugin;

    public function __construct(ArticleRankingsPlugin $parentPlugin)
    {
        $this->_parentPlugin = $parentPlugin;
        parent::__construct();
    }

    // getName() is not overridden: the lower-cased class name
    // ('articlerankingsblockplugin') is what the sidebar setting stores.

    public function getHideManagement()
    {
        return true;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.articleRankings.block.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.articleRankings.block.description');
    }

    public function getPluginPath()
    {
        return $this->_parentPlugin->getPluginPath();
    }

    /**
     * @copydoc BlockPlugin::getContents()
     */
    public function getContents($templateMgr, $request = null)
    {
        $context = $request ? $request->getContext() : null;
        if (!$context) {
            return '';
        }
        try {
            $plugin = $this->_parentPlugin;
            $settings = $plugin->getAllSettings($context->getId());
            $service = $plugin->getService($context->getId());
            // The block is on every page: read only the build time here; the
            // snapshot itself is read when its list is not cached.
            $snapshot = $service->getSnapshotMeta();
            if (!$snapshot) {
                return '';
            }

            $query = [
                'tab' => $settings['blockTab'], 'period' => $settings['blockPeriod'],
                'section' => 0, 'pub' => '', 'lang' => '',
            ];
            $list = $service->getList($request, $snapshot, $query, $settings['blockCount']);
            if (empty($list['rows'])) {
                return '';
            }

            $presenter = new ArticleRankingsPresenter($plugin, $service);
            $rows = [];
            foreach ($list['rows'] as $row) {
                $rows[] = [
                    'rank' => (int) $row['rank'],
                    'url' => $row['url'],
                    'titleHtml' => $row['titleHtml'],
                    'value' => ArticleRankingsPresenter::formatNumber($row['value']),
                    'unit' => ArticleRankingsPresenter::countText('plugins.generic.articleRankings.unit.' . $query['tab'], $row['value']),
                ];
            }
            $params = [];
            if ($query['tab'] !== $settings['defaultTab']) {
                $params['tab'] = $query['tab'];
            }
            if ($query['period'] !== $settings['defaultPeriod']) {
                $params['period'] = $query['period'];
            }

            $templateMgr->assign([
                'arnkBlock' => [
                    'title' => __('plugins.generic.articleRankings.tab.' . $query['tab']),
                    'period' => $query['tab'] === 'rising'
                        ? __('plugins.generic.articleRankings.period.d30')
                        : $presenter->periodLabel($query['period'], (int) substr($snapshot['today'], 0, 4)),
                    'look' => $settings['look'],
                    'accent' => $settings['accentColor'],
                    'onAccent' => $settings['accentColor'] ? ArticleRankingsPresenter::textOn($settings['accentColor']) : '',
                    'rows' => $rows,
                    'allUrl' => $request->getDispatcher()->url($request, PKPApplication::ROUTE_PAGE, null, ArticleRankingsPlugin::PAGE, null, null, $params),
                ],
            ]);
            return parent::getContents($templateMgr, $request);
        } catch (\Throwable $e) {
            error_log('articleRankings block: ' . $e->getMessage());
            return '';
        }
    }
}
