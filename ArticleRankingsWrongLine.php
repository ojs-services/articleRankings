<?php
/**
 * @file plugins/generic/articleRankings/ArticleRankingsWrongLine.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ArticleRankingsPlugin
 * @brief Placeholder that index.php loads instead of the plugin when this
 *  OJS 3.4–3.5 package sits in OJS 3.3 (wrong package uploaded). It is
 *  written for OJS 3.3 and PHP 7.4, adds no hooks and cannot be enabled;
 *  the plugin list says what to do, and the plugin can be deleted there.
 *  Its texts are inline: the locale files of this package use the OJS 3.4
 *  folder names.
 */

if (!class_exists('GenericPlugin', false)) {
	require_once BASE_SYS_DIR . '/lib/pkp/classes/plugins/GenericPlugin.inc.php';
}

class ArticleRankingsPlugin extends GenericPlugin {

	/** @var array language => [name, description] */
	const TEXTS = array(
		'en' => array(
			'Article Rankings: wrong package',
			'This copy of Article Rankings is the package for OJS 3.4 and 3.5 and does not run on OJS 3.3. Delete it here, then upload articleRankings-ojs3.3-<version>.tar.gz with "Upload A New Plugin". The settings stay.',
		),
		'tr' => array(
			'Article Rankings (Makale Sıralamaları): yanlış paket',
			'Bu Makale Sıralamaları kopyası OJS 3.4 ve 3.5 paketidir ve OJS 3.3\'te çalışmaz. Burada silin, ardından articleRankings-ojs3.3-<sürüm>.tar.gz dosyasını "Yeni Bir Eklenti Yükle" ile yükleyin. Ayarlar korunur.',
		),
		'es' => array(
			'Article Rankings (Clasificación de artículos): paquete incorrecto',
			'Esta copia de Article Rankings es el paquete para OJS 3.4 y 3.5 y no funciona en OJS 3.3. Elimínela aquí y luego suba articleRankings-ojs3.3-<versión>.tar.gz con "Cargar un nuevo módulo". La configuración se conserva.',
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
		$locale = class_exists('AppLocale', false) ? (string) call_user_func(array('AppLocale', 'getLocale')) : 'en';
		$language = substr($locale, 0, 2);
		$texts = isset(self::TEXTS[$language]) ? self::TEXTS[$language] : self::TEXTS['en'];
		return $texts[$i];
	}
}
