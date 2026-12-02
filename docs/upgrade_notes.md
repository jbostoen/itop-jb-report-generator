# Upgrading

While backward compatibility is important, it's unfortunately not always feasible to improve this extension and not break things.  
Here, you'll find useful info when coming from an older version.




### Upgrade to 2026-12-03

* The `template` and `reportdir` parameters are validated before any file is accessed, and the template must resolve (`realpath()`) to a file inside the `env-*` directory. A template which is outside it (`..`, or a symbolic link pointing elsewhere) is reported as "Template does not exist.". Modules which are symbolic links to a directory outside of `env-*` can therefore no longer be used as `reportdir`.
* The `template` parameter may only contain letters, digits, `-`, `_` and `/` before the extension (no backslash, colon or dots).
* Only templates with the extension `html`, `twig`, `csv`, `json`, `xml` or `txt` are accepted. Additional extensions can be allowed with the module setting `template_extensions` (an array, for example `array('md')`). Executable extensions (`php`, ...) are always refused.


### Upgrade to 2026-12-02

* The default PDF renderer is now `external` (setting `pdf_renderer`). Installations which rely on BrowserShot must set `'pdf_renderer' => 'browsershot'` explicitly. The documentation previously mentioned a `mode` setting: it was never read; the setting is `pdf_renderer`.
* `spatie/browsershot` is no longer installed by `composer install`. When using the `browsershot` renderer, run `composer require spatie/browsershot:^5.5`.
* BrowserShot 5.5 blocks local file access from the report HTML by default. A new `browsershot` / `allow_local_file_access` setting restores it (trusted templates only).
* The external renderer now verifies certificates, does not follow redirects, only accepts http(s) URLs, validates that the response is a PDF, and additionally sends an `options` object (`format`, `timeout`).


### Upgrade to 2026-07-07


* The Twig filter `make_object_url` now also accepts an object.
* The jQuery library is marked as deprecated. It is still included as of now. jQuery 4 will not be added in this base extension.
* When adding new Twig filters and functions, the class should no longer be abstract. The methods should no longer be static.



### Upgrade to 2025-04-28

While not deprecated yet; it's no longer recommended to use the previous `lib.x` variables to include CSS or JavaScript.

Two new Twig filers have been added, to generate `link` tags for stylesheets and `script` tags for JavaScript files (including an integrity attribute).

Instead, you can now use this generic approach:

```
"frontend-lib-name"|html_css
"frontend-lib-name"|html_script
```

Available pre-bundled libraries:

```
Bootstrap
FontAwesome
Jquery
```

As of now, the values above are case-sensitive and may differ from how they're usually stylized.

So for example:
```
"Bootstrap"|html_css
"Bootstrap"|html_script
```



### Upgrade to 2025-02-10

`namespace JeffreyBostoenExtensions\ReportGenerator;`
is now
`namespace JeffreyBostoenExtensions\Reporting;`

Processors and UI elements have their own namespace now:
`namespace JeffreyBostoenExtensions\Reporting\Processor;`
`namespace JeffreyBostoenExtensions\Reporting\UI;`


Some renaming was done to simplify things:


| Before                  | After                        | Namespace                                     |
| ----------------------- | ---------------------------- | --------------------------------------------- |
| AbstractReportUIElement | Base                         | JeffreyBostoenExtensions\Reporting\Processor  |
| iReportUIElement        | iBase                        | JeffreyBostoenExtensions\Reporting\Processor  |
| ReportProcessorParent   | Base                         | JeffreyBostoenExtensions\Reporting\UI         |
| ReportProcessorParent   | iBase                        | JeffreyBostoenExtensions\Reporting\UI         |
| ReportGeneratorHelper   | Helper                       | JeffreyBostoenExtensions\Reporting            |


This should make this extension easier to maintain.


### Upgrade to 2024-12-16

Change name space: `namespace jb_itop_extensions\report_generator;` is now `namespace JeffreyBostoenExtensions\ReportGenerator;`

### Upgrade to 2022-06-14

Some renaming was done to make things more clear:

| Before                  | After                        |
| ----------------------- | ---------------------------- |
| iReport                 | iReportUIElement             |
| DefaultReport           | AbstractReportUIElement      |
| iReportTool             | iReportProcessor             |
| RTParent                | ReportProcessor        |
| RTTwig                  | ReportProcessorTwig          |
| RTTwigToPDF             | ReportProcessorTwigToPDF     |

