# Setting up an external PDF renderer

The external renderer is the default (`pdf_renderer` = `external`). iTop only sends HTML to a separate HTML to PDF service and receives the PDF.
Nothing (Node.js, Chrome, ...) has to be installed on the iTop web server, so this works on simple web hosts too. On a more advanced host, a separate container is usually easier to set up and to keep up to date.

```
'jb-report-generator' => array(

	'pdf_renderer' => 'external', // 'external' (default) or 'browsershot'
	'pdf_external_renderer' => array(
		'url' => 'https://pdf-renderer.example.org/render',
		'skip_certificate_check' => false, // Set to true to allow invalid or self-signed certificates.
		'connect_timeout' => 10, // Seconds.
		'timeout' => 300, // Seconds, for the complete request.
	),

),
```

## Protocol

Request: `POST`, JSON body.

```
{
	"data": "<html>...</html>",
	"options": {
		"format": "A4",
		"timeout": 60
	}
}
```

Response: HTTP 200 with a JSON body.

```
{
	"error": 0,
	"pdf": "..."
}
```

* `pdf` is the base64 encoded PDF. The extension rejects anything that is not valid base64 or does not start with `%PDF-`.
* A non-zero `error` (optionally with a `message`) is reported as a failure.
* Redirects are not followed, and only `http` and `https` URLs are accepted.

The `options` key was added later. Existing services which only read `data` keep working.

## Best practices

* Run the service on a private network (or the same Docker network as iTop) and do not expose it to the internet.
* The renderer receives only the HTML. It fetches CSS, JavaScript and images itself, so these must be reachable **from the renderer** (not from the iTop server, not from the browser of the user). If that is not possible, embed them in the template or use data URIs.
* Install the fonts in the container which renders the PDF. Do not rely on web fonts.
* Keep the browser sandboxed in the container, and limit CPU, memory and the number of simultaneous renders.
* Use the `timeout` option as the maximum time for the render, and set the HTTP timeout of the proxy slightly higher.
