<?php

/**
 * @copyright   Copyright (c) 2019-2025 Jeffrey Bostoen
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 * @version     3.2.250504
 */

namespace JeffreyBostoenExtensions\Reporting\PdfRenderer;

use JeffreyBostoenExtensions\Reporting\Helper;

// Generic
use Exception;

// iTop internals
use MetaModel;

/**
 * Class External. Renders the PDF through an external HTML to PDF service (for example a separate container).
 *
 * Request: POST with JSON payload `{"data": "<html>", "options": {"format": "A4", "timeout": 60}}`.
 * Response: JSON `{"error": 0, "pdf": "<base64>"}`. A non-zero error code may be accompanied by a "message".
 */
abstract class External implements iBase {

	/**
	 * @inheritDoc
	 */
	public static function Render(string $sHTML, string $sPageFormat, int $iTimeout) : string {

		$aSettings = array_merge([
			'url' => '',
			'skip_certificate_check' => false,
			'connect_timeout' => 10, // Seconds.
			'timeout' => 300, // Seconds, for the complete request.
		], MetaModel::GetModuleSetting(Helper::MODULE_CODE, 'pdf_external_renderer', []));

		$sUrl = (string)$aSettings['url'];
		if($sUrl === '') {
			throw new Exception('No URL specified (pdf_external_renderer / url setting).');
		}

		// Only plain HTTP(S) is allowed; this rules out file://, gopher:// and similar.
		$sScheme = strtolower((string)parse_url($sUrl, PHP_URL_SCHEME));
		if(!in_array($sScheme, ['http', 'https'], true)) {
			throw new Exception('The URL of the external PDF renderer must use http or https.');
		}

		$ch = curl_init($sUrl);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => json_encode([
				'data' => $sHTML,
				'options' => [
					'format' => $sPageFormat,
					'timeout' => $iTimeout,
				],
			], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
			CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
			CURLOPT_CONNECTTIMEOUT => (int)$aSettings['connect_timeout'],
			CURLOPT_TIMEOUT => (int)$aSettings['timeout'],
			CURLOPT_RETURNTRANSFER => true,
			// A renderer should answer directly.
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			// Certificates are verified, unless explicitly disabled.
			CURLOPT_SSL_VERIFYPEER => !$aSettings['skip_certificate_check'],
			CURLOPT_SSL_VERIFYHOST => $aSettings['skip_certificate_check'] ? 0 : 2,
		]);

		$sResponse = curl_exec($ch);
		$iError = curl_errno($ch);
		$sErrorMsg = curl_error($ch);
		$iHttpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if($iError) {

			$sErrorMsg = match($iError) {
				CURLE_OPERATION_TIMEOUTED => 'The request timed out.',
				CURLE_COULDNT_CONNECT => 'Could not connect. Connection possibly blocked or DNS issue.',
				CURLE_COULDNT_RESOLVE_HOST => 'Could not resolve host. Most likely a DNS issue.',
				default => $sErrorMsg
			};
			throw new Exception(sprintf('cURL error, code: %1$s, error message: %2$s', $iError, $sErrorMsg));

		}

		if($iHttpStatus !== 200) {
			throw new Exception(sprintf('Invalid HTTP response code: %1$s', $iHttpStatus));
		}

		$oData = json_decode((string)$sResponse);

		if(json_last_error() !== JSON_ERROR_NONE) {
			throw new Exception('Invalid JSON structure in the response of the external PDF renderer.');
		}

		if(!is_object($oData) || !property_exists($oData, 'error') || !property_exists($oData, 'pdf')) {
			throw new Exception('Unexpected response structure from external PDF renderer.');
		}

		if($oData->error != 0) {
			throw new Exception(sprintf('Failed to render PDF. Error code: %1$s, message: %2$s', $oData->error, $oData->message ?? ''));
		}

		// The PDF must be valid base64 and must actually be a PDF.
		$sPDF = is_string($oData->pdf) ? base64_decode($oData->pdf, true) : false;
		if(!is_string($sPDF) || !str_starts_with($sPDF, '%PDF-')) {
			throw new Exception('The external PDF renderer did not return a valid base64 encoded PDF.');
		}

		return $oData->pdf;

	}

}
