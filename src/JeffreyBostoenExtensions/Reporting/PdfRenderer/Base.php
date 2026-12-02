<?php

/**
 * @copyright   Copyright (c) 2019-2025 Jeffrey Bostoen
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 * @version     3.2.250504
 */

namespace JeffreyBostoenExtensions\Reporting\PdfRenderer;

/**
 * Interface iBase. Implemented by every PDF renderer.
 */
interface iBase {

	/**
	 * Renders HTML to a PDF.
	 *
	 * @param string $sHTML Complete HTML document.
	 * @param string $sPageFormat Page format, e.g. "A4".
	 * @param int $iTimeout Timeout in seconds.
	 *
	 * @return string Base64 encoded PDF.
	 *
	 * @throws \Exception When the PDF could not be rendered.
	 */
	public static function Render(string $sHTML, string $sPageFormat, int $iTimeout) : string;

}
