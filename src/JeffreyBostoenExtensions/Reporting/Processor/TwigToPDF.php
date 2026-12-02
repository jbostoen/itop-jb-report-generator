<?php

/**
 * @copyright   Copyright (c) 2019-2025 Jeffrey Bostoen
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 * @version     3.2.250504
 */

namespace JeffreyBostoenExtensions\Reporting\Processor;

use JeffreyBostoenExtensions\Reporting\Helper;

// Generic
use Exception;
use Throwable;

// iTop internals
use ApplicationException;
use Attachment;
use DBObject;
use DBObjectSet;
use iTopStandardURLMaker;
use MetaModel;
use ormDocument;
use SecurityException;
use UserRights;
use utils;

// PDF renderers
use JeffreyBostoenExtensions\Reporting\PdfRenderer\Browsershot as BrowsershotRenderer;
use JeffreyBostoenExtensions\Reporting\PdfRenderer\External;
use JeffreyBostoenExtensions\Reporting\PdfRenderer\iBase;

/**
 * Class TwigToPDF. Generate PDF documents from Twig reports.
 */
abstract class TwigToPDF extends Twig {
	
	/**
	 * @inheritDoc
	 */
	public static function IsApplicable() : bool {
		
		$sAction = utils::ReadParam('action', '', false, 'string');
		return (in_array($sAction, ['download_pdf', 'show_pdf', 'attach_pdf']) == true);
		
	}



	/**
	 * Returns the file name for the PDF.
	 *
	 * @return string
	 */
	public static function GetPdfFileName() : string {

		$oReportData = Helper::GetData();

		if(property_exists($oReportData, 'item')) {

			$oItem = $oReportData->item;
			return sprintf('%1$s_%2$s_%3$s.pdf',
				date('Ymd_His'),
				$oItem->class,
				$oItem->key
			);

		}
		elseif(property_exists($oReportData, 'items') && count($oReportData->items) > 0) {

			$oItem = reset($oReportData->items);
			return sprintf('%1$s_%2$s_list.pdf',
				date('Ymd_His'),
				$oItem->class
			);

		}

		// Empty or missing object set: the class is not available from a fetched item,
		// but it can still be derived from the underlying DBObjectSet's filter.
		$oSet = Helper::GetObjectSet(false);
		if($oSet !== null) {
			return sprintf('%1$s_%2$s_list.pdf',
				date('Ymd_His'),
				$oSet->GetClass()
			);
		}

		// Perhaps the report did not contain any iTop object(s) data.
		return 'report_data.pdf';

	}
	
	
	/**
	 * @inheritDoc
	 */
	public static function DoExec() : bool {
		
		try {

			$oReportData = Helper::GetData();

			$oItem = null;

			if(property_exists($oReportData, 'item')) {

				$oItem = $oReportData->item;

			}
			elseif(property_exists($oReportData, 'items') && count($oReportData->items) > 0) {

				$oItem = reset($oReportData->items);

			}

			// Attaching changes data, so a valid single-use transaction token is required (protection against CSRF).
			// This is verified before the (expensive) PDF is rendered.
			if(utils::ReadParam('action', '', false, 'string') === 'attach_pdf' && !utils::IsTransactionValid(utils::ReadParam('transaction_id', '', false, 'transaction_id'), true)) {
				throw new SecurityException('Invalid or expired transaction. Please try again from the object.');
			}

			$sBase64 = static::GetPDFObject();
			$sPDF = base64_decode($sBase64);
			
			$sAction = utils::ReadParam('action', '', false, 'string');

			$sFileName = static::GetPdfFileName();
		
			switch($sAction) {
				case 'show_pdf':
				case 'download_pdf':
					
					Helper::SetHeader('Content-Type', 'application/pdf');
					Helper::SetHeader('Content-Disposition', ($sAction == 'show_pdf' ? 'inline' : 'attachment').';filename='.$sFileName);
					Helper::AddOutput($sPDF);
					break;
					
				case 'attach_pdf':

					if($oItem === null) {
						throw new ApplicationException('Cannot attach PDF: the report does not contain any iTop object.');
					}

					static::AttachToHostObject($sPDF, $sFileName, $oItem->class, $oItem->key);
					
					// Go back.
					$oUrlMaker = new iTopStandardURLMaker();
					$sUrl = $oUrlMaker->MakeObjectURL($oItem->class, $oItem->key);
					
					Helper::SetHeader('Location', $sUrl);
					break;
					
					
				default:
					// Unexpected
			}
			
				
		}
		catch(SecurityException $e) {

			// Authorization problems must not be swallowed; the caller shows an access denied page.
			Helper::Trace('%1$s denied: %2$s', __METHOD__, $e->getMessage());
			throw $e;

		}
		catch(Exception $e) {

			Helper::Trace('%1$s failed: %2$s', __METHOD__, $e->getMessage());
			return false;

		}

		Helper::Trace('Rendered PDF report.');
		return false;
		
	}

	/**
	 * Attaches the resulting PDF to the given host object.
	 *
	 * @param string $sPDF
	 * @param string $sFileName
	 * @param string $sObjClass
	 * @param int $iObjId
	 * 
	 * @return Attachment
	 * 
	 * @details
	 * This is split into a standalone function, so it's easy to extend or override.
	 */
	public static function AttachToHostObject(string $sPDF, string $sFileName, string $sObjClass, int $iObjId) : Attachment {

		// Refuse silently bypassing the normal authorization checks that apply when creating an Attachment.
		if(UserRights::IsActionAllowed('Attachment', UR_ACTION_CREATE) != UR_ALLOWED_YES) {
			throw new SecurityException('Not allowed to create an Attachment.');
		}

		// The user must also be allowed to modify the object the attachment is added to.
		$oHostObject = MetaModel::GetObject($sObjClass, $iObjId, false);
		if($oHostObject === null || UserRights::IsActionAllowed($sObjClass, UR_ACTION_MODIFY, DBObjectSet::FromObject($oHostObject)) != UR_ALLOWED_YES) {
			throw new SecurityException('Not allowed to modify the object.');
		}

		// Create attachment.
		/** @var Attachment $oAttachment */
		$oAttachment = MetaModel::NewObject('Attachment', [
			'user_id' => UserRights::GetUserId(),
			'item_class' => $sObjClass,
			'item_id' => $iObjId,
			'creation_date' => date('Y-m-d H:i:s'),
			'contents' => new ormDocument($sPDF, 'application/pdf', $sFileName)
		]);
		$oAttachment->DBInsert();

		return $oAttachment;

	}
	
	/**
	 * Get PDF object based on report data.
	 *
	 * @return string Base64 encoded PDF.
	 */
	public static function GetPDFObject() : string {
		
		try {
			
			// The default mode is 'external'.
			$sMode = MetaModel::GetModuleSetting(Helper::MODULE_CODE, 'pdf_renderer', 'external');
			Helper::Trace('Mode = %1$s', $sMode);

			/** @var class-string<iBase> $sRenderer */
			$sRenderer = match($sMode) {
				'external' => External::class,
				'browsershot' => BrowsershotRenderer::class,
				default => throw new Exception('Unknown mode: '.$sMode)
			};

			// Get HTML for this report.
			$sHTML = static::GetReportFromTwigTemplate()->sContent;

			// Mind the argument order: name, default value, allow CLI, sanitization filter.
			// The sanitization filter for an integer returns a string (empty if there are no digits), so it is cast explicitly.
			$iTimeout = (int)utils::ReadParam('timeout', 60, false, 'integer');
			if($iTimeout < 1) {
				$iTimeout = 60;
			}
			$sPageFormat = utils::ReadParam('page_format', 'A4', false, 'parameter');

			return $sRenderer::Render($sHTML, $sPageFormat, $iTimeout);

		}
		catch(Throwable $e) {

			Helper::Trace('TwigToPDF GetPDFObject() failed: %1$s', $e->getMessage());
			throw new Exception('Unable to generate PDF.');

		}
		
	}
	
}
