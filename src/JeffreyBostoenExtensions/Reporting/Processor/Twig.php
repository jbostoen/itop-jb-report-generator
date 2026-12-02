<?php

/**
 * @copyright   Copyright (c) 2019-2025 Jeffrey Bostoen
 * @license     https://www.gnu.org/licenses/gpl-3.0.en.html
 * @version     3.2.250504
 */

namespace JeffreyBostoenExtensions\Reporting\Processor;

use JeffreyBostoenExtensions\Reporting\Processor\Twig\Filter\Base as FilterBase;
use JeffreyBostoenExtensions\Reporting\Processor\Twig\Function\Base as FunctionBase;

use JeffreyBostoenExtensions\Reporting\Helper;

// Generic.
use Exception;
use ReflectionClass;
use stdClass;

// iTop internals.
use ApplicationException;
use DBObjectSet;
use Dict;
use MetaModel;
use UserRights;
use utils;

// Twig.
use Twig\{Environment, TwigFilter, TwigFunction};
use Twig\Loader\FilesystemLoader;

/**
 * Class Twig.  
 * Renders a report with basic object details using Twig.
 */
abstract class Twig extends Base {

	/**
	 * @var string[] Contents of the report templates which were read, by file name.
	 */
	protected static array $aReportFileContents = [];

	/**
	 * @inheritDoc
	 */
	public static function IsApplicable() : bool {
		
		// Always applicable when no action is specified.
		$sAction = utils::ReadParam('action', '', false, 'string');
		return ($sAction == '');
		
	}
	
	/**
	 * @inheritDoc
	 */
	public static function DoExec() : bool {
		
		try {
		
			$oReport = static::GetReportFromTwigTemplate();
			
			Helper::SetHeader('Content-Type', $oReport->sMimeType);
			Helper::AddOutput($oReport->sContent);
		
		}
		catch(Exception $e) {
			
			Helper::Trace('%1$s failed: %2$s', __METHOD__, $e->getMessage());
			return false;

		}

		// Reason to continue?
		// Save output somewhere?
		Helper::Trace('Rendered report.');
		return false;
		
	}
	
	/**
	 * Returns default filename of report.
	 * 
	 * Behavior:
	 * - A "template" parameter should specify the relative path to the module's directory ("reportdir" parameter).
	 * 
	 * Legacy behavior (deprecated):
	 * This expects the reports to be in the module's directory as '<moduleDir>/reports/templates/<className>/<viewType>/templateName.ext'; 
	 * where 
	 *  "className" is an iTop class and 
	 *  "viewType" is usually "details" or "list"
	 *  "templateName.ext" is free to choose
	 *
	 *
	 * @return string Filename
	 */
	public static function GetReportFileName() : string {

		// - Validate the request parameters first, before the file system is touched.

			$sTemplateName = utils::ReadParam('template', '', false, 'string');

			if($sTemplateName === '') {
				throw new ApplicationException(Dict::Format('UI:Error:1ParametersMissing', 'template'));
			}

			// Example: "tests/report.twig". The extension is mandatory.
			if(!preg_match('/^[A-Za-z0-9\-_\/]+\.[A-Za-z0-9]+$/', $sTemplateName)) {
				Helper::Trace('Invalid template name: %1$s', $sTemplateName);
				throw new ApplicationException('The template name is not allowed.');
			}

			$sExtension = strtolower(pathinfo($sTemplateName, PATHINFO_EXTENSION));
			if(!in_array($sExtension, static::GetAllowedTemplateExtensions(), true)) {
				Helper::Trace('Template extension not allowed: %1$s', $sExtension);
				throw new ApplicationException('The template extension is not allowed.');
			}

			// Name of a module directory, e.g. "jb-report-generator". Empty is accepted (the template then contains the module directory).
			$sReportDir = utils::ReadParam('reportdir', '', false, 'string');

			// Segments which consist of dots only (".", "..") are refused.
			if($sReportDir !== '' && (!preg_match('/^[A-Za-z0-9\-_.]+(\/[A-Za-z0-9\-_.]+)*$/', $sReportDir) || preg_match('/(^|\/)\.+(\/|$)/', $sReportDir))) {
				Helper::Trace('Invalid report directory: %1$s', $sReportDir);
				throw new ApplicationException('The report directory is not allowed.');
			}

		// - Resolve the file and make sure it is inside the environment directory.

			$sEnvDir = realpath(APPROOT.'env-'.utils::GetCurrentEnvironment());
			if($sEnvDir === false) {
				throw new ApplicationException('Template does not exist.');
			}

			$sReportModuleDir = utils::GetAbsoluteModulePath($sReportDir);

			// Modern: Actually use the template name.
			$aCandidates = [$sReportModuleDir.$sTemplateName];

			/** @var DBObjectSet|null $oSet_Objects */
			$oSet_Objects = Helper::GetObjectSet(false);

			if($oSet_Objects !== null) {

				// Legacy behavior (deprecated): Automatically build the report from the class name and provided 'view'.
				$aCandidates[] = sprintf('%1$s/reports/templates/%2$s/%3$s/%4$s',
					$sReportModuleDir,
					$oSet_Objects->GetClass(),
					Helper::GetView(),
					$sTemplateName
				);

			}

			foreach($aCandidates as $iIndex => $sCandidate) {

				$sRealPath = realpath($sCandidate);

				// A file outside of the environment directory (".." segments, symbolic links) is reported exactly like a file which does not exist.
				if($sRealPath === false || !is_file($sRealPath) || !str_starts_with($sRealPath, $sEnvDir.DIRECTORY_SEPARATOR)) {
					continue;
				}

				if($iIndex > 0) {
					Helper::Trace('Deprecated: Legacy mode for file name: %1$s', $sRealPath);
				}

				return str_replace(DIRECTORY_SEPARATOR, '/', substr($sRealPath, strlen($sEnvDir) + 1));

			}

		Helper::Trace('Template does not exist: %1$s', $sTemplateName);
		throw new ApplicationException('Template does not exist.');

	}

	/**
	 * Returns the extensions (lowercase, without dot) a template is allowed to have.
	 *
	 * The default list can be extended with the module setting "template_extensions" (array).
	 * Extensions of executable files are never accepted.
	 *
	 * @return string[]
	 */
	public static function GetAllowedTemplateExtensions() : array {

		$aExtensions = ['html', 'twig', 'csv', 'json', 'xml', 'txt'];

		$aExtra = MetaModel::GetModuleSetting(Helper::MODULE_CODE, 'template_extensions', []);
		if(is_array($aExtra)) {

			foreach($aExtra as $sExtra) {

				$sExtra = strtolower(ltrim((string)$sExtra, '.'));

				if(preg_match('/^[a-z0-9]{1,10}$/', $sExtra) && !in_array($sExtra, ['php', 'phtml', 'phar', 'inc', 'php3', 'php4', 'php5', 'php7', 'php8'], true)) {
					$aExtensions[] = $sExtra;
				}

			}

		}

		return array_values(array_unique($aExtensions));

	}

	/**
	 * Returns the contents of the report template.
	 *
	 * Uses the same resolution as GetReportFileName(). The file is read once per request.
	 *
	 * @return string
	 *
	 * @throws ApplicationException
	 */
	public static function GetReportFileContents() : string {

		$sReportFile = static::GetReportFileName();

		if(!array_key_exists($sReportFile, static::$aReportFileContents)) {

			$sContents = file_get_contents(APPROOT.'env-'.utils::GetCurrentEnvironment().'/'.$sReportFile);

			if($sContents === false) {
				throw new ApplicationException('Template could not be read.');
			}

			static::$aReportFileContents[$sReportFile] = $sContents;

		}

		return static::$aReportFileContents[$sReportFile];

	}
	
	/**
	 * Returns content (HTML, XML, ...) of report.
	 * 
	 * By design, that's all it does; as the content may be displayed immediately or used for other purposes (e.g. to convert to PDF later).
	 *
	 * @return Report
	 */
	public static function GetReportFromTwigTemplate() : Report {
		
		$sBaseDir = APPROOT.'env-'.utils::GetCurrentEnvironment();
		$sReportFile = static::GetReportFileName();
		
		// - Generate report.
			
			// - Twig Loader.
			// Expose entire 'extensions' (env-xxx) directory so it's possible to include Twig templates
			// introduced by other iTop extensions (e.g. extra reports).
			
				$oLoader = new FilesystemLoader($sBaseDir);
			
			// - Twig environment options.
				
				$oTwigEnv = new Environment($oLoader, [
					'autoescape' => false,
					'cache' => false // No cache is default; but enforce!
				]);
								
			// - Add Twig filters & functions.
				
				Helper::Trace('Build list of Twig filters & functions.');

				foreach([TwigFilter::class => FilterBase::class, TwigFunction::class => FunctionBase::class] as $sTwigClass => $sBaseClass) {

					foreach(get_declared_classes() as $sClassName) {

						// - Ignore classes that are not a subclass of the base class.
							if(!is_subclass_of($sClassName, $sBaseClass)) {
								continue;
							}

						// - Ignore abstract.
							$oReflection = new ReflectionClass($sClassName);
							if($oReflection->isAbstract()) {
								continue;
							}

						/** @var FilterBase|FunctionBase $oInstance */
						$oInstance = new $sClassName();
					
						$bApplicable = $oInstance->IsApplicable();

						Helper::Trace('Twig %1$s: %2$s , applicable = %3$s',
							$sTwigClass,
							$sClassName,
							$bApplicable ? 'yes' : 'no
						');

						if($bApplicable) {

							$sTwigMethod = $oInstance instanceof FilterBase ? 'addFilter' : 'addFunction';
							$oTwigEnv->$sTwigMethod(new $sTwigClass($oInstance->GetName(), $oInstance->GetFunction()));
							
						}
					}

				}

			$oReportData = Helper::GetData();
			$sHTML = $oTwigEnv->render($sReportFile, (array)($oReportData));
			
			// When using different environments (usually stored in $_SESSION but it can be called with switch_env), 
			// a more complete URL is needed for some renderers (e.g. ReportProcessorTwigToPDF)
			// Example of inline image: https://localhost:8182/iTop/web/pages/ajax.document.php?operation=download_inlineimage&id=12&s=8fb03e"
			$sNeedle = '/web/pages/ajax.document.php?operation=download_inlineimage';
			$sHTML = str_replace($sNeedle, $sNeedle.'&switch_env='.utils::GetCurrentEnvironment(), $sHTML);
		
		// - Mime type.
		
			// Set Content-Type header for these extensions if the MIME type is known for the file extension.
			$sReportFileExtension = strtolower(pathinfo($sReportFile, PATHINFO_EXTENSION));
			$sMimeType = match($sReportFileExtension) {
				'csv' => 'text/csv',
				'html' => 'text/html',
				'json' => 'application/json',
				'twig' => 'text/html',
				'txt' => 'text/plain',
				'xml' => 'text/xml',
				default => '',
			};
			
		// - Build object.
		
			$oReport = new Report($sHTML, $sMimeType);

		// - Return.

		return $oReport;

		
	}
	
}
