<?php

/**
 * @copyright   Copyright (c) 2019-2025 Jeffrey Bostoen
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 * @version     3.2.250504
 */

namespace JeffreyBostoenExtensions\Reporting\PdfRenderer;

use JeffreyBostoenExtensions\Reporting\Helper;

// iTop internals
use ApplicationException;
use MetaModel;

// spatie
use Spatie\Browsershot\Browsershot as SpatieBrowsershot;

/**
 * Class Browsershot. Renders the PDF on the web server with Spatie Browsershot (Puppeteer and Chrome).
 *
 * This renderer is optional: the library has to be installed separately (composer require spatie/browsershot:^5.5).
 */
abstract class Browsershot implements iBase {

	/**
	 * @inheritDoc
	 */
	public static function Render(string $sHTML, string $sPageFormat, int $iTimeout) : string {

		if(!class_exists(SpatieBrowsershot::class)) {
			throw new ApplicationException('PHP library spatie/browsershot is not installed. Run "composer require spatie/browsershot:^5.5" in the extension directory or use the "external" PDF renderer.');
		}

		$aSettings = array_merge([
			'node_binary' => 'node.exe', // Directory with node binary is in an environmental variable.
			'npm_binary' => 'npm.cmd', // Directory with NPM cmd file is in an environmental variable.
			'chrome_path' => 'C:/progra~1/Google/Chrome/Application/chrome.exe', // Directory with a Chrome browser executable.
			'ignore_https_errors' => false, // Set to "true" if using invalid or self signed certificates.
			'allow_local_file_access' => false, // Browsershot 5.5+ blocks file:// requests from supplied HTML by default.
		], MetaModel::GetModuleSetting(Helper::MODULE_CODE, 'browsershot', []));

		$oBrowsershot = (new SpatieBrowsershot())
			->setHTML($sHTML)
			->setNodeBinary($aSettings['node_binary'])
			->setNpmBinary($aSettings['npm_binary'])
			->setChromePath($aSettings['chrome_path'])
			->noSandbox() // Prevent E_CONNRESET error in %temp%\sf_proc_00.err (Windows/Xampp).
			->showBackground() // Necessary to display backgrounds of elements.
			->fullPage()
			->format($sPageFormat)
			->margins(0, 0, 0, 0)
			->timeout($iTimeout)
			// Document outline (bookmarks); requires the new headless mode.
			->setOption('outline', true)
			->newHeadless()
		;

		if((bool)$aSettings['ignore_https_errors']) {
			// Necessary on quickly configured local hosts with self signed certificates, otherwise linked scripts and stylesheets are ignored.
			$oBrowsershot->ignoreHttpsErrors();
		}

		// Only available since Browsershot 5.5.0.
		if((bool)$aSettings['allow_local_file_access'] && method_exists($oBrowsershot, 'allowLocalFileAccess')) {
			$oBrowsershot->allowLocalFileAccess();
		}

		return $oBrowsershot->base64pdf();

	}

}
