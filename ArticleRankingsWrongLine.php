<?php
/**
 * @file plugins/generic/articleRankings/ArticleRankingsWrongLine.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsPlugin
 * @brief Placeholder that index.php loads instead of the plugin when this
 *  OJS 3.3 package sits in OJS 3.4 or later (wrong package uploaded, or OJS
 *  upgraded). It adds no hooks and cannot be enabled; the plugin list says
 *  what to do, and the plugin can be deleted there. Its texts are inline:
 *  the locale files of this package use the OJS 3.3 folder names.
 */

class ArticleRankingsPlugin extends \PKP\plugins\GenericPlugin {

	/** @var array language => [name, description] */
	const TEXTS = array(
		'en' => array(
			'Article Rankings: wrong package',
			'This copy of Article Rankings is the package for OJS 3.3 and does not run on this OJS version. Delete it here, then upload articleRankings-ojs3.4-3.5-<version>.tar.gz with "Upload A New Plugin". The settings stay.',
		),
		'tr' => array(
			'Article Rankings (Makale Sıralamaları): yanlış paket',
			'Bu Makale Sıralamaları kopyası OJS 3.3 paketidir ve bu OJS sürümünde çalışmaz. Burada silin, ardından articleRankings-ojs3.4-3.5-<sürüm>.tar.gz dosyasını "Yeni Bir Eklenti Yükle" ile yükleyin. Ayarlar korunur.',
		),
		'es' => array(
			'Article Rankings (Clasificación de artículos): paquete incorrecto',
			'Esta copia de Article Rankings es el paquete para OJS 3.3 y no funciona en esta versión de OJS. Elimínela aquí y luego suba articleRankings-ojs3.4-3.5-<versión>.tar.gz con "Cargar un nuevo módulo". La configuración se conserva.',
		),
	);

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		return parent::register($category, $path, $mainContextId);
	}

	public function getDisplayName() {
		return $this->_text(0);
	}

	public function getDescription() {
		return $this->_text(1);
	}

	public function getCanEnable() {
		return false;
	}

	public function isSitePlugin() {
		return false;
	}

	private function _text($i) {
		// This file runs only on OJS 3.4+ (see index.php); no class_exists()
		// here, so nothing in the OJS 3.3 package asks the autoloaders.
		try {
			$locale = (string) \PKP\facades\Locale::getLocale();
		} catch (\Throwable $e) {
			$locale = 'en';
		}
		$language = substr($locale, 0, 2);
		$texts = isset(self::TEXTS[$language]) ? self::TEXTS[$language] : self::TEXTS['en'];
		return $texts[$i];
	}
}
