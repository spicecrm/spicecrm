# Docker Images

> **Platforms:** a plain `docker build` only builds for the architecture of your own machine - arm64 on Apple Silicon, which Cloud Run and amd64 GKE nodes reject, and amd64 on a Windows/Linux PC, which an Apple Silicon Mac can only run emulated (the all-in-one image not at all: its Elasticsearch cannot start under emulation). Each service below therefore has a "Build and push for both platforms" variant using `docker buildx build --platform linux/amd64,linux/arm64 ... --push`: one image name, and every host pulls the variant it needs. A multi-platform build has to be pushed, and the platform that is not your own is built under emulation, which takes considerably longer (for the all-in-one image roughly 40 minutes extra for arm64). If buildx reports that multi-platform builds are not supported, create a builder once with `docker buildx create --use --name multi`. The original `docker build` command still works for local use.

## SpiceCRM core (`Dockerfile.spicecrm`)

Apache + PHP application image. Expects MySQL/MariaDB and Elasticsearch as separate services.

**Build**

```bash
docker build -t spicecrm-more:latest -f docker/Dockerfile.spicecrm .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-more:latest \
    -f docker/Dockerfile.spicecrm . --push
```

**Run with Installer** (no database configuration)

Started without any `DB_*` variables, the entrypoint leaves `api/config.php`
untouched and SpiceCRM comes up with its installer on
<http://localhost:8080> — enter the database and Elasticsearch details there
and the installer writes `api/config.php` itself:

```bash
docker run -d --name spicecrm \
    -p 8080:80 \
    spicecrm-more:latest
```

Note that `api/config.php` lives inside the container, so it is lost when the
container is recreated and the installer runs again. For a persistent setup
either mount the file (`-v $PWD/config.php:/var/www/html/api/config.php`) or
pass the `DB_*`/`ES_*` variables as shown below.


**Run with config.php written**

`api/config.php` is generated from the environment only if the database is
described completely — `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` must
all be set. If any of them is missing, the container logs which ones and falls
back to the installer above rather than connecting to a half-guessed database.
`DB_PORT`, the `ES_*` variables, `SITE_URL`, `FRONTEND_URL` and `UNIQUE_KEY`
are optional and fall back to defaults.

`DB_TYPE` picks the driver `DBManagerFactory` dispatches on and sets the
`db_type`/`db_manager` pair plus the port, charset and collation defaults —
each of which can still be overridden individually via `DB_PORT`,
`DB_CHARSET`, `DB_MANAGER` and `DB_COLLATION`:

| `DB_TYPE` | `db_manager` | default `DB_PORT` | default charset / collation | driver in the image |
|---|---|---|---|---|
| `mysql` (default) | `MysqliManager` | `3306` | `utf8mb4` / `utf8mb4_unicode_ci` | yes (`mysqli`) |
| `pgsql` | `PostgreSQLManager` | `5432` | `UTF8` / — | yes (`pgsql`) |
| `oci8` | `OCI8Manager` | `1521` | `AL32UTF8` / — | yes (Instant Client + `oci8`) |
| `mssql` | `SqlsrvManager` | `1433` | — / — | no — needs MS ODBC driver + `sqlsrv` |

An unknown `DB_TYPE` aborts the container start instead of writing a config
that cannot connect. For `oci8`, `DB_NAME` carries the Oracle TNS connect
descriptor (`//host:port/service_name`) — the driver connects through that, so
`DB_HOST`/`DB_PORT` are only recorded in the config, not used to dial.

```bash
docker run -d --name spicecrm \
    -p 8080:80 \
    -e DB_HOST=host.docker.internal \
    -e DB_PORT=3308 \
    -e DB_USER=xxxx \
    -e DB_PASSWORD=xxxx \
    -e DB_NAME=spicecrm_factory \
    -e ES_HOST=host.docker.internal \
    -e ES_PORT=9204 \
    -e ES_PROTOCOL=https \
    -e ES_HTTPS=true \
    -e ES_USER=xxxx \
    -e ES_PASSWORD=xxxx \
    -e ES_PREFIX=spicecrm_factory_ \
    -e SITE_URL=http://localhost:8080/api \
    -e FRONTEND_URL=http://localhost:8080/ \
    -e UNIQUE_KEY=231de97dc39df3eec7015f260f623bf5 \
    spicecrm-more:latest
```

## SpiceCRM all-in-one (`Dockerfile.allinone`)

Bundles MariaDB + Elasticsearch 9 in the same container as SpiceCRM. Meant for local, demo and test systems: one container, one data disk, no scaling. For anything long-lived use `Dockerfile.spicecrm` with a separate database and search engine.

**Build**

```bash
docker build -t spicecrm-allinone:latest -f docker/Dockerfile.allinone .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-allinone:latest \
    -f docker/Dockerfile.allinone . --push
```

**Run**

Creates db `spicecrm` / user `spicecrm`/`spicecrm` and Elasticsearch user `elastic`/`elastic` on first start, written into `api/config.php`. MariaDB and Elasticsearch only listen inside the container.

```bash
docker run -d --name spicecrm-allinone \
    -p 8080:80 \
    -e SITE_URL=http://localhost:8080/api \
    -e FRONTEND_URL=http://localhost:8080/ \
    spicecrm-allinone:latest
docker logs -f spicecrm-allinone   # ready after "Cron started", then open http://localhost:8080
```

`SITE_URL` and `FRONTEND_URL` are the URLs the *browser* uses and must match the published port (`SITE_URL` ends in `/api`, `FRONTEND_URL` in `/`).

`UNIQUE_KEY` is optional — if not passed in, the entrypoint generates a random one (32 hex chars, e.g. `231de97dc39df3eec7015f260f623bf5`) on first start and stores it in `/var/lib/mysql/.spicecrm_unique_key`, so it's only ever generated once as long as that path is persisted (see the volume example below) and reused on every later start. Pass `-e UNIQUE_KEY=...` explicitly if you need a specific/stable value from the start (e.g. to match a value already used elsewhere).

To persist data across container recreation (not just restarts — recreation), add volumes for the database, the search index and the uploaded files:

```bash
docker run -d --name spicecrm-allinone \
    -p 8080:80 \
    -v spicecrm-mysql-data:/var/lib/mysql \
    -v spicecrm-es-data:/var/lib/elasticsearch \
    -v spicecrm-upload:/var/www/html/api/upload \
    -v spicecrm-media:/var/www/html/api/media \
    -e SITE_URL=http://localhost:8080/api \
    -e FRONTEND_URL=http://localhost:8080/ \
    spicecrm-allinone:latest
```

Prefer named volumes as above. A new named volume is filled with the database already initialised in the image; an empty host folder (`-v ./data:/var/lib/mysql`) or an empty Kubernetes disk makes the entrypoint initialise MariaDB itself, which works too (anonymous MariaDB users created by that are dropped on every start).

**Environment**

| Variable | Default | |
|---|---|---|
| `SITE_URL` / `FRONTEND_URL` | `http://localhost:8080/api` / `http://localhost:8080/` | URLs the browser uses |
| `UNIQUE_KEY` | generated, kept in the MariaDB volume | see above |
| `DB_NAME` / `DB_USER` / `DB_PASSWORD` | `spicecrm` / `spicecrm` / `spicecrm` | database and user created on start |
| `ES_USER` / `ES_PASSWORD` / `ES_PREFIX` | `elastic` / `elastic` / `spicecrm_` | Elasticsearch login and index prefix |
| `ES_REPLICAS` | `0` | replicas per index; a single node has nowhere to put replicas, with `1` every index stays yellow. Also applied to existing indices on every start |
| `DB_START_TIMEOUT` / `ES_START_TIMEOUT` | `120` / `180` seconds | the container exits with an error when MariaDB / Elasticsearch do not come up in time |

**Stop**

On `docker stop` the entrypoint stops Apache, Elasticsearch and MariaDB in that order so the database shuts down cleanly. Docker only waits 10 seconds by default before killing the container, so give it more time:

```bash
docker stop -t 60 spicecrm-allinone
```

**Notes**

* **Cron** runs `api/cron.php` every minute inside the container (scheduler jobs, full text indexing) and logs to `/var/log/spicecrm-cron.log`, not to `docker logs`: `docker exec spicecrm-allinone tail -f /var/log/spicecrm-cron.log`. A quick check that it works: the "SpiceCRM FTS" scheduler job's last run moves forward every 5 minutes.
* **Apple Silicon** needs the arm64 variant (multi-platform build above). The amd64 image does not start there: Elasticsearch needs seccomp, which neither Rosetta nor QEMU emulation provides.
* **Memory:** give Docker at least 4 GB, MariaDB, Elasticsearch and Apache/PHP share the container.
* **Kubernetes:** see [`k8s/allinone/`](k8s/allinone/README.md). Kubernetes ignores the `VOLUME` lines of the Dockerfile, so the data folders need a persistent disk, and the workload must stay at one replica.

## Image Convert Service (`Dockerfile.imageconvert`)

Standalone REST service to convert/resize images. Accepts any source format Pillow/pillow-heif/pillow-avif-plugin can decode (jpg, png, webp, gif, bmp, tiff, heic/heif, avif, ...) and converts it to one or more requested output formats/sizes/qualities in a single call.

**Build**

```bash
docker build -t spicecrm-imageconvert:latest -f docker/Dockerfile.imageconvert .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-imageconvert:latest \
    -f docker/Dockerfile.imageconvert . --push
```

**Run**

```bash
docker run -d --name spicecrm-imageconvert \
    -p 8082:8000 \
    spicecrm-imageconvert:latest
```

Optional environment variables (all have defaults, none are required):

| Variable                | Default | Description                                      |
|-------------------------|---------|--------------------------------------------------|
| `PORT`                  | `8080`  | Port the service listens on inside the container |
| `MAX_CONTENT_LENGTH_MB` | `25`    | Max accepted request body size, in MB            |
| `WEB_CONCURRENCY`       | `2`     | Number of gunicorn worker processes              |

**Health check**

```bash
curl http://localhost:8082/health
# -> {"status": "ok"}
```

**Usage**

`POST /convert` with a base64 source image and an array of desired outputs. Each output entry may set:

- `format` (required)
- `width` / `height` — resized into that box (omit both to keep the source's original size)
- `fit` — how `width`+`height` are applied (only relevant when both are given), one of:
  - `contain` (default) — scale to fit entirely within the box, preserving aspect ratio (result may be smaller than the box on one axis)
  - `stretch` — resize to exactly `width`x`height`, ignoring aspect ratio
  - `cover` — scale to fully cover the box, preserving aspect ratio, then center-crop the overflow
- `quality` — for jpg/webp/heif/avif, default `85`

```bash
curl -X POST http://localhost:8082/convert \
    -H "Content-Type: application/json" \
    -d '{
      "image": "<base64 encoded source image, e.g. heic>",
      "outputs": [
        {"format": "jpg", "width": 800, "height": 600, "quality": 85, "fit": "cover"},
        {"format": "jpg", "width": 200, "height": 300, "fit": "stretch"},
        {"format": "jpg"}
      ]
    }'
```

The response contains the original size plus one result per requested output, each with its own base64 `data` and `mimeType`. A failing output (e.g. unknown format or fit mode) gets an `error` field instead of `data`, without failing the other outputs:

```json
{
  "source": {"width": 4032, "height": 3024},
  "results": [
    {"index": 0, "format": "jpg", "width": 800, "height": 600, "quality": 85,
     "fit": "cover", "mimeType": "image/jpeg", "data": "<base64>"},
    {"index": 1, "format": "jpg", "width": 200, "height": 300, "quality": null,
     "fit": "stretch", "mimeType": "image/jpeg", "data": "<base64>"},
    {"index": 2, "format": "jpg", "width": 4032, "height": 3024, "quality": null,
     "fit": "contain", "mimeType": "image/jpeg", "data": "<base64>"}
  ]
}
```

**SpiceCRM**

`SpiceCRM\includes\SpiceImageConvert\SpiceImageConvert` (`api/include/SpiceImageConvert/`) is the client. It reads the service url from the config value `system.imageconverturl` (stored in the `config` table, `category = 'system'`, `name = 'imageconverturl'`), e.g. `http://spicecrm-imageconvert:8000`.

## HTML-to-PDF Service (`Dockerfile.html-to-pdf`)

Standalone REST service that renders HTML via headless Chromium (puppeteer) - to a PDF file, or to a screenshot image.

| Endpoint                | Renders                                                                     |
|-------------------------|-----------------------------------------------------------------------------|
| `POST /` (or `/pdf`)    | HTML to a PDF file                                                          |
| `POST /screenshot`      | HTML to a PNG/JPEG/WEBP image, optionally clipped to a CSS selector         |
| `POST /chart`           | A spice chart to an SVG (or PNG) image, without a frontend                  |

The PDF endpoint matches the request/response contract `SpicePDFServiceHandler::getSpicePdf()` (`api/modules/OutputTemplates/handlers/pdf/SpicePDFServiceHandler.php`) sends, so its URL can be set directly as the `outputtemplates.spice_pdf_service_endpoint` config value. The screenshot endpoint is the remote equivalent of `ChromeLocalPdfHandler::getScreenshot()` (`api/modules/OutputTemplates/handlers/pdf/ChromeLocalPdfHandler.php`), which renders the same thing on a locally installed Chrome.

**Build**

```bash
docker build -t spicecrm-html-to-pdf:latest -f docker/Dockerfile.html-to-pdf .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-html-to-pdf:latest \
    -f docker/Dockerfile.html-to-pdf . --push
```

**Run**

```bash
docker run -d --name spicecrm-html-to-pdf \
    -p 8083:3000 \
    spicecrm-html-to-pdf:latest
```

Optional environment variables (all have defaults, none are required):

| Variable             | Default  | Description                                              |
|----------------------|----------|----------------------------------------------------------|
| `PORT`               | `3000`   | Port the service listens on inside the container         |
| `API_KEY`            | *(none)* | If set, requests must send a matching `X-Api-Key` header |
| `REQUEST_TIMEOUT_MS` | `30000`  | Max time to wait for the HTML to finish loading, in ms   |
| `MAX_BODY_SIZE_MB`   | `25`     | Max accepted request body size, in MB                    |

**Health check**

```bash
curl http://localhost:8083/health
# -> {"status": "ok"}
```

**Usage - PDF**

`POST /` (or `POST /pdf` - same handler) with the HTML to render and puppeteer's `page.pdf()` options:

```bash
curl -X POST http://localhost:8083/ \
    -H "Content-Type: application/json" \
    -d '{
      "html": "<!DOCTYPE html><html><body><h1>Hello PDF</h1></body></html>",
      "options": {
        "format": "A4",
        "landscape": false,
        "margin": {"top": "20mm", "right": "10mm", "bottom": "20mm", "left": "10mm"},
        "displayHeaderFooter": true,
        "headerTemplate": "<div style=\"font-size:10px; width:100%; text-align:center;\">HEADER</div>",
        "footerTemplate": "<div style=\"font-size:10px; width:100%; text-align:center;\">Page <span class=\"pageNumber\"></span></div>"
      }
    }' \
    -o output.pdf
```

The response is the raw PDF file (`Content-Type: application/pdf`) on success, or a non-200 status with a short JSON `{"error": "..."}` body on failure — matching what `SpicePDFServiceHandler` expects (it only checks the HTTP status code and treats a 200 response body as the PDF file).

**Usage - screenshot**

`POST /screenshot` with the HTML to render and, optionally, a CSS selector to clip the image to that element:

```bash
curl -X POST http://localhost:8083/screenshot \
    -H "Content-Type: application/json" \
    -d '{
      "html": "<!DOCTYPE html><html><body><h1>Hello Screenshot</h1></body></html>",
      "selector": "body > *",
      "format": "png"
    }' \
    -o screenshot.png
```

| Field      | Default                                       | Description                                                                                       |
|------------|-----------------------------------------------|---------------------------------------------------------------------------------------------------|
| `html`     | *(required)*                                  | The HTML document to render                                                                       |
| `selector` | *(none)*                                      | CSS selector; the image is clipped to that element's box. Without it, the viewport is captured    |
| `format`   | `png`                                         | `png`, `jpeg` or `webp`                                                                           |
| `encoding` | *(none, raw bytes)*                           | Set to `base64` to get a JSON envelope instead of the raw image bytes                             |
| `viewport` | `{"width":1280,"height":800,"deviceScaleFactor":1}` | Merged over the default; sets the page size the HTML is laid out in                        |
| `options`  | `{}`                                          | Passed through to puppeteer's `screenshot()`, e.g. `{"quality": 85}` (jpeg/webp) or `{"fullPage": true}` |

The response is the raw image (`Content-Type: image/png`, `image/jpeg` or `image/webp`) on success. With `"encoding": "base64"` it is a JSON envelope instead - which is what a PHP caller needs to build a `data:` URL, the way `PageBuilderController` does with `ChromeLocalPdfHandler::getScreenshot()`:

```json
{"format": "png", "mimeType": "image/png", "data": "<base64>"}
```

On failure the status is non-200 with a short JSON `{"error": "..."}` body - `400` for a missing `html`/unsupported `format`, `404` when `selector` matches no element, `500` when rendering itself fails.

**Usage - chart**

`POST /chart` renders a spice chart - the charts of the reports and system components - without a frontend, e.g. to put it into a PDF. It runs the same library the frontend draws its charts with (`src/include/spicecharts`), pre-built into `api/include/SpiceCharts/renderer/spicecharts.js` by `npm run build:spicecharts` (part of `npm run build`); the image copies that bundle, so rebuild it before building the image after a change of the library.

```bash
curl -X POST http://localhost:8083/chart \
    -H "Content-Type: application/json" \
    -d '{
      "chart": {
        "renderer": "multidimensional",
        "chartType": "Column",
        "width": 640, "height": 360,
        "title": "Total Amount by Sales Stage",
        "categories": ["Bedarfsanalyse", "Preisangebot", "Qualifikation"],
        "series": [
          {"label": "Total Amount", "values": [62000, 152000, 125000], "currencyId": "-99"},
          {"label": "Count", "values": [2, 3, 1], "plotType": "Spline", "axis": "secondary", "precision": 0}
        ],
        "showValues": true,
        "numberFormat": {"decimalSeparator": ",", "groupSeparator": ".", "defaultPrecision": 2,
                         "postfixes": {"K": "Tsd", "M": "Mio", "B": "Mrd"}, "currencySymbols": {"-99": "€"}}
      },
      "format": "svg"
    }' \
    -o chart.svg
```

| Field    | Default      | Description                                                                                                  |
|----------|--------------|--------------------------------------------------------------------------------------------------------------|
| `chart`  | *(required)* | The chart description, `SpiceChartSpecI` in `src/include/spicecharts/interfaces/spicecharts.interfaces.ts`   |
| `format` | `svg`        | `svg` returns the markup, `png` the chart rasterized by Chromium at twice its size                           |

`chart.renderer` picks the chart: `onedimensional` (one series - column, bar, line, pie, doughnut and their 180° variants), `multidimensional` (several series, combinations with a second axis, stacking, polar, nested doughnut rings) or `funnel` (vertical or horizontal, one or several series).

The response is `image/svg+xml` or `image/png` on success, `400` for a missing `chart` and `500` when it cannot be rendered.

The backend renders charts through `SpiceCharts::render()` (`api/include/SpiceCharts/SpiceCharts.php`), e.g. a report chart with `KSpiceChart::renderReportChart($reportId, $panel, $width, $height, 'svg')`. It decides by config whether to call this service or to run the same bundle with a locally installed node (`SpiceChartsLocalHandler`, `node api/include/SpiceCharts/renderer/spicechartscli.js < chart.json > chart.svg`):

| Config                          | Default                                                  | Description                                            |
|---------------------------------|----------------------------------------------------------|--------------------------------------------------------|
| `spicecharts.handler`           | `service` when an endpoint is known, otherwise `local`   | `local` renders with node, `service` calls this service; a PNG always needs the service |
| `spicecharts.service_endpoint`  | the `/chart` path next to `outputtemplates.spice_pdf_service_endpoint` | URL of this endpoint                     |
| `spicecharts.service_api_key`   | *(none)*                                                 | Sent as `X-Api-Key` when the service sets `API_KEY`    |
| `spicecharts.node_binary`       | `node`                                                   | The node binary of the local renderer                  |

## PDF-lib Service (`Dockerfile.pdflib`)

Standalone REST service that exposes each of the repo's `pdf-lib` based PDF processor scripts as its own endpoint. The scripts are copied into the image unmodified, at their exact original repo-relative paths, so their own internal `require()` paths to `pdf-lib.min.js`/`pdf-lib.js`/`sRGB.icc` keep resolving without any changes:

| Endpoint                    | Source script                                                                          |
|------------------------------|------------------------------------------------------------------------------------------|
| `POST /embed-xml-to-pdf`     | `api/extensions/modules/SalesDocs/TemplatePostProcessors/embedXmlToPdf.js`                |
| `POST /add-watermark-to-pdf` | `api/extensions/modules/OutputTemplates/TemplatePostProcessors/addWatermarkToPdf.js`      |
| `POST /extract-embedded-xml` | `api/extensions/modules/IncomingInvoices/PDFProcessors/extractEmbeddedXml.js`             |
| `POST /pdf-to-images`        | *no script of the repo* — renders the pages with **poppler** (`pdftoppm` draws them, `pdfinfo` reports the page sizes), because `pdf-lib` manipulates a PDF but cannot rasterize one. Installed into the image with `apk add poppler-utils`, together with the substitute fonts described below |

**Fonts are part of the rasterizer.** A PDF is allowed to name a font without embedding it: the 14
standard PDF fonts (Helvetica, Times, Courier, Symbol, ZapfDingbats) are expected to be present
wherever the file is rendered, and airline tickets and hotel invoices routinely rely on that. An
Alpine image ships no font at all, so poppler has nothing to substitute — it reports
`Couldn't find a font for 'Helvetica'` on stderr, still exits 0, and returns a page with every glyph
missing. Logos, rules and table fills come out; the text silently does not, which looks like a
scaling problem rather than a font problem. The image therefore installs `font-urw-base35` (the URW
substitutes for those 14), `font-liberation` (metric compatible with Arial / Times New Roman /
Courier New) and `font-noto` (a broad Unicode fallback). Check a running container with
`docker exec <name> fc-list | wc -l` — a zero there is the bug.

> Adding a new `pdf-lib` consumer script to the repo does not automatically expose it — register it in `docker/pdflib/server.js` (require the script, add a route) and add its `COPY` line to `docker/Dockerfile.pdflib`.

**Build**

```bash
docker build -t spicecrm-pdflib:latest -f docker/Dockerfile.pdflib .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-pdflib:latest \
    -f docker/Dockerfile.pdflib . --push
```

**Run**

```bash
docker run -d --name spicecrm-pdflib \
    -p 8084:3600 \
    spicecrm-pdflib:latest
```

Optional environment variables (all have defaults, none are required):

| Variable           | Default  | Description                                              |
|--------------------|----------|------------------------------------------------------------|
| `PORT`              | `3600`   | Port the service listens on inside the container         |
| `API_KEY`           | *(none)* | If set, requests must send a matching `X-Api-Key` header |
| `MAX_BODY_SIZE_MB`  | `25`     | Max accepted request body size, in MB                    |
| `PDF_TO_IMAGES_DPI` | `150`    | Resolution `/pdf-to-images` renders at when the request names no size |
| `PDF_TO_IMAGES_MAX_PAGES` | `5` | How many pages `/pdf-to-images` renders when the request names no number |

**Health check**

```bash
curl http://localhost:8084/health
# -> {"status": "ok"}
```

**Usage**

All endpoints accept a JSON body with the PDF (and any other binary input) base64-encoded. `POST /embed-xml-to-pdf` and `POST /add-watermark-to-pdf` return the resulting PDF as raw bytes (`Content-Type: application/pdf`) on success; `POST /extract-embedded-xml` returns JSON since there's a "nothing embedded" case that isn't naturally a binary response. All three return a non-200 status with a short JSON `{"error": "..."}` body on failure.

`POST /embed-xml-to-pdf` — embeds an XML file into a PDF as a ZUGFeRD/Factur-X compliant PDF/A-3 associated file:

```bash
curl -X POST http://localhost:8084/embed-xml-to-pdf \
    -H "Content-Type: application/json" \
    -d '{
      "pdf": "<base64 encoded source PDF>",
      "xml": "<base64 encoded e-invoice XML>",
      "filename": "xrechnung.xml",
      "profile": "EN_16931"
    }' \
    -o invoice-with-xml.pdf
```

Optional body fields (all have defaults - see `embedXmlToPdf()` in the source script for details): `filename` (default `xrechnung.xml`), `mimeType` (default `application/xml`), `description`, `profile` (one of `MINIMUM`, `BASIC_WL`, `BASIC`, `EN_16931`, `EXTENDED`, `XRECHNUNG` - default `EN_16931`), `zugferdVersion` (default `2.3`), `zugferdXmp` (default `true`).

`POST /add-watermark-to-pdf` — stamps a diagonal text watermark on every page:

```bash
curl -X POST http://localhost:8084/add-watermark-to-pdf \
    -H "Content-Type: application/json" \
    -d '{
      "pdf": "<base64 encoded source PDF>",
      "text": "DRAFT"
    }' \
    -o watermarked.pdf
```

Optional body fields: `fontSize` (default `150`), `opacity` (default `0.15`), `rotation` in degrees (default `45`), `color` as an `[r, g, b]` array with values `0`-`1` (default `[0.5, 0.5, 0.5]`).

`POST /extract-embedded-xml` — looks for an embedded e-invoice XML (ZUGFeRD/Factur-X/XRechnung) inside a PDF:

```bash
curl -X POST http://localhost:8084/extract-embedded-xml \
    -H "Content-Type: application/json" \
    -d '{"pdf": "<base64 encoded source PDF>"}'
```

Response when an embedded e-invoice XML is found:

```json
{"found": true, "filename": "xrechnung.xml", "xml": "<?xml version=\"1.0\"?>..."}
```

Response when the PDF has no embedded e-invoice XML (this is a normal 200, not an error):

```json
{"found": false}
```

`POST /pdf-to-images` — renders every page of a PDF into an image:

```bash
curl -X POST http://localhost:8084/pdf-to-images \
    -H "Content-Type: application/json" \
    -d '{
      "pdf": "<base64 encoded source PDF>",
      "maxWidth": 1200,
      "maxHeight": 1600,
      "maxPages": 5,
      "format": "png"
    }'
```

| Field       | Default              | Description                                                                             |
|-------------|----------------------|-------------------------------------------------------------------------------------------|
| `pdf`       | *(required)*         | The PDF to render, base64 encoded                                                       |
| `maxWidth`  | *(none)*             | Max width of a page image in pixels                                                     |
| `maxHeight` | *(none)*             | Max height of a page image in pixels                                                    |
| `maxPages`  | `5`                  | How many pages to render, counted from the first. `PDF_TO_IMAGES_MAX_PAGES` sets the default |
| `format`    | `png`                | `png` or `jpeg`                                                                         |

Every page is scaled on its own and keeps its aspect ratio, so a document of mixed page sizes comes back with correctly proportioned images: with **both** maxima the image is scaled to fit *inside* that box, with **one** of them that side is honoured and the other follows the page, and with **neither** the page renders at `PDF_TO_IMAGES_DPI` (150 by default, an A4 page becomes ~1240x1755).

The response holds one entry per rendered page, in page order, each with the image base64 encoded, and `pageCount` — how many pages the document has in total, which is what tells a caller that it got the first few of a longer document:

```json
{
  "pageCount": 8,
  "pages": [
    {"page": 1, "width": 211, "height": 300, "mimeType": "image/png", "data": "<base64>"},
    {"page": 2, "width": 300, "height": 211, "mimeType": "image/png", "data": "<base64>"}
  ]
}
```

A body without a readable PDF, an unsupported `format` or a non-positive `maxWidth`, `maxHeight` or `maxPages` is answered with `400` and a short JSON `{"error": "..."}`.

**Examples**

The endpoint takes and returns base64, so the examples below build the request with `jq` and read the response with it as well. All of them assume the PDF is at `document.pdf`.

*Thumbnails for a preview* — every page fits into a 300x300 box:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" \
    '{pdf: $pdf, maxWidth: 300, maxHeight: 300}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @- \
    | jq '.pages[] | {page, width, height}'
```

```json
{"page": 1, "width": 211, "height": 300}
{"page": 2, "width": 300, "height": 211}
{"page": 3, "width": 99, "height": 300}
```

(a portrait page, a landscape page and a narrow one, each scaled on its own into the box)

*A fixed width* — each page comes back 800px wide, as tall as its own aspect ratio makes it:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" '{pdf: $pdf, maxWidth: 800}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @-
```

*Full resolution* — no maximum at all, the pages render at `PDF_TO_IMAGES_DPI`:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" '{pdf: $pdf}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @-
```

*Only the first pages of a long document* — the default is 5, `pageCount` reports what the document really has:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" \
    '{pdf: $pdf, maxWidth: 300, maxHeight: 300, maxPages: 3}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @- \
    | jq -c '{pageCount, rendered: (.pages | length), pages: [.pages[].page]}'
```

```json
{"pageCount": 8, "rendered": 3, "pages": [1, 2, 3]}
```

*JPEG instead of PNG* — a photo-like scan compresses far smaller as JPEG:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" \
    '{pdf: $pdf, maxWidth: 1000, format: "jpeg"}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @-
```

*Writing the pages out as files* — `page-1.png`, `page-2.png`, ...:

```bash
jq -n --arg pdf "$(base64 < document.pdf)" '{pdf: $pdf, maxWidth: 1200}' \
    | curl -s -X POST http://localhost:8084/pdf-to-images \
        -H "Content-Type: application/json" -d @- \
    | jq -r '.pages[] | "\(.page) \(.data)"' \
    | while read -r page data; do echo "$data" | base64 -d > "page-$page.png"; done
```

*From PHP*, the way the backend would call it (see the cURL section of `CLAUDE.md`):

```php
$response = SpiceCurlWrapper::postRequest($endpoint . '/pdf-to-images')
    ->setRouteAlias('pdflib_pdf_to_images')
    ->setPostFields(json_encode([
        'pdf' => base64_encode($pdfContent),
        'maxWidth' => 1200,
        'maxHeight' => 1600,
        'maxPages' => 5,
    ]))
    ->send();

foreach (json_decode($response->getResponse())->pages as $page) {
    $image = base64_decode($page->data);   # $page->page, $page->width, $page->height, $page->mimeType
}
```

## Mail Parse Service (`Dockerfile.mailparse`)

Standalone REST service that parses an email file - RFC822/MIME (`.eml`) or Outlook's compound file format (`.msg`) - and returns its content as JSON: the addresses (from/to/cc/bcc/reply-to), the subject, the plain text and the html body, and all attachments with name, mime type and content as base64.

**Build**

```bash
docker build -t spicecrm-mailparse:latest -f docker/Dockerfile.mailparse .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-mailparse:latest \
    -f docker/Dockerfile.mailparse . --push
```

**Run**

```bash
docker run -d --name spicecrm-mailparse \
    -p 8085:8000 \
    spicecrm-mailparse:latest
```

Optional environment variables (all have defaults, none are required):

| Variable                | Default | Description                                      |
|-------------------------|---------|--------------------------------------------------|
| `PORT`                  | `8000`  | Port the service listens on inside the container |
| `MAX_CONTENT_LENGTH_MB` | `25`    | Max accepted request body size, in MB            |
| `WEB_CONCURRENCY`       | `2`     | Number of gunicorn worker processes              |

**Health check**

```bash
curl http://localhost:8085/health
# -> {"status": "ok"}
```

**Usage**

`POST /parse` with the email file. Three ways to send it - a multipart upload, a JSON body with the file base64-encoded, or the raw file as the request body:

```bash
# multipart upload
curl -X POST http://localhost:8085/parse -F "file=@mail.msg"

# json with base64 content (filename is optional, only used as a format hint)
curl -X POST http://localhost:8085/parse \
    -H "Content-Type: application/json" \
    -d '{"file": "<base64 encoded eml or msg file>", "filename": "mail.eml"}'

# raw file as body
curl -X POST http://localhost:8085/parse \
    -H "Content-Type: message/rfc822" \
    -H "X-Filename: mail.eml" \
    --data-binary @mail.eml
```

Add `?attachments=false` to get the attachment metadata without the (potentially large) base64 contents.

The format is detected from the file's content (the OLE compound file signature marks a `.msg`), the file name is only used as a fallback hint. The response shape is the same for both formats:

```json
{
  "format": "eml",
  "messageClass": null,
  "subject": "Angebot",
  "date": "2026-08-21T09:12:44+02:00",
  "dateRaw": "Fri, 21 Aug 2026 09:12:44 +0200",
  "messageId": "<abc123@example.org>",
  "from":    [{"name": "Jane Doe", "email": "jane@example.org"}],
  "to":      [{"name": "John", "email": "john@example.com"}],
  "cc":      [],
  "bcc":     [],
  "replyTo": [],
  "bodyText": "Hallo Welt",
  "bodyHtml": "<html><body><p>Hallo <b>Welt</b></p></body></html>",
  "attachments": [
    {"name": "Angebot.pdf", "mimeType": "application/pdf", "size": 88123,
     "contentId": null, "inline": false, "content": "<base64>"}
  ],
  "headers": {"Return-Path": "<jane@example.org>", "...": "..."},
  "filename": "mail.eml",
  "size": 91204
}
```

Notes on the individual fields:

- `messageClass` is only filled for `.msg` files and carries the Outlook item type (`IPM.Note` for a mail, `IPM.Contact` for a contact, ...). A `.msg` that is not a mail parses fine, it just has no body and no recipients.
- `date` is the ISO-8601 timestamp, `dateRaw` the value as it was stored in the file; both are `null` if the file carries no (parseable) date.
- `headers` holds the remaining headers, i.e. everything except the ones already returned individually. For `.msg` files this is the transport header block, which is not always present.
- Inline images are returned as attachments too, with their `contentId` set (referenced as `cid:<contentId>` from the html body) and `inline: true`.
- An attached email (`message/rfc822`, or an embedded `.msg`) is returned as one single attachment containing the whole nested message.
- An attachment that cannot be extracted gets an `error` field instead of `content`, so one broken attachment never fails the whole request.

Errors are returned as `{"error": "..."}` with a `400` (nothing/undecodable sent), `413` (larger than `MAX_CONTENT_LENGTH_MB`) or `422` (the file could not be parsed) status.

**Using it from SpiceCRM**

`SpiceCRM\includes\SpiceMailParse\SpiceMailParse` (`api/include/SpiceMailParse/`) parses `.eml`/`.msg` files either in the PHP process (mailparse extension + hfig/mapi) or through this service. It switches to the service as soon as the config value `spiceservices.mailparse` holds its url - either in `api/config.php`:

```php
$sugar_config['spiceservices']['mailparse'] = 'http://spicecrm-mailparse:8000';
```

or as a row in the `config` table with `category = 'spiceservices'`, `name = 'mailparse'`. The url may point at the service itself or already at its `/parse` endpoint, both work. With the service configured, the `ext-mailparse` PHP extension is no longer needed for reading email files.


## Office Template Service (`Dockerfile.officetemplate`)

Standalone REST service that fills placeholders such as `{{bean.name}}` or `{{bean.assigned_user.name}}` in a Microsoft Office file and renders the result as a PDF with headless LibreOffice. Two calls: `/variables` lists every placeholder in a file, `/render` takes the same file plus the values and returns the PDF.

Supported files - the format is detected from the content, the file name is only a hint:

| Type       | Office Open XML                                    | Legacy (converted to OOXML first) |
|------------|----------------------------------------------------|-----------------------------------|
| Word       | `.docx` `.docm` `.dotx` `.dotm`                    | `.doc` `.dot` `.rtf`              |
| Excel      | `.xlsx` `.xlsm` `.xltx` `.xltm`                    | `.xls` `.xlt`                     |
| PowerPoint | `.pptx` `.pptm` `.potx` `.potm` `.ppsx` `.ppsm`    | `.ppt` `.pot` `.pps`              |

**Build**

```bash
docker build -t spicecrm-officetemplate:latest -f docker/Dockerfile.officetemplate .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-officetemplate:latest \
    -f docker/Dockerfile.officetemplate . --push
```

**Run**

```bash
docker run -d --name spicecrm-officetemplate \
    -p 8086:8000 \
    spicecrm-officetemplate:latest
```

Optional environment variables (all have defaults, none are required):

| Variable                | Default                       | Description                                                                 |
|-------------------------|-------------------------------|-----------------------------------------------------------------------------|
| `PORT`                  | `8000`                        | Port the service listens on inside the container                            |
| `MAX_CONTENT_LENGTH_MB` | `50`                          | Max accepted request body size, in MB                                       |
| `WEB_CONCURRENCY`       | `2`                           | Number of gunicorn workers = number of parallel conversions                 |
| `CONVERT_TIMEOUT`       | `120`                         | Max seconds for one LibreOffice conversion                                  |
| `PLACEHOLDER_PATTERN`   | anything in `{{…}}`           | Regex for a placeholder; its first capture group is the variable name       |

**Health check**

```bash
curl http://localhost:8086/health
# -> {"status": "ok"}
```

**Usage**

Both endpoints take the file as a multipart `file` field, as base64 in a JSON body (`{"file": "<base64>", "filename": "offer.docx", ...}`), or - `/variables` only - as the raw request body with the name in an `X-Filename` header.

`POST /variables` returns every placeholder found:

```bash
curl -X POST http://localhost:8086/variables -F "file=@offer.docx"
```

```json
{
  "filename": "offer.docx",
  "format": "docx",
  "type": "word",
  "variables": [
    {"variable": "bean.name", "placeholders": ["{{bean.name}}"], "count": 2,
     "parts": ["word/document.xml", "word/header1.xml"]},
    {"variable": "bean.assigned_user.name", "placeholders": ["{{ bean.assigned_user.name }}"], "count": 1,
     "parts": ["word/document.xml"]}
  ]
}
```

Any text between `{{` and the next `}}` is a placeholder - `{{whatever}}`, `{{Kundenname mit Leerzeichen}}`, `{{bean.date | date:"d.m.Y"}}`, even `{{a{b}c}}`; only an empty `{{ }}` is not. With `{{{x}}}` the inner `{{x}}` is the placeholder. `variable` is the normalized name (whitespace just inside the braces trimmed, inner whitespace collapsed to one space), `placeholders` the spellings found in the file, `parts` the package parts they sit in (body, headers/footers, slides, sheets, ...).

`POST /render` takes the same file plus `values` and returns the PDF, or the filled file itself:

```bash
curl -X POST http://localhost:8086/render \
    -F "file=@offer.docx" \
    -F 'values=[{"variable": "bean.name", "value": "ACME GmbH"}, {"variable": "bean.assigned_user.name", "value": "Jane Doe"}]' \
    -o offer.pdf
```

```bash
# the filled file in the format it was sent in - an old .doc comes back as .doc
curl -X POST "http://localhost:8086/render?output=office" \
    -F "file=@offer.doc" \
    -F 'values={"bean.name": "ACME GmbH"}' \
    -o offer-filled.doc
```

`values` is either the `variables` array of `/variables` with a `value` added to each entry, any array of `{"variable": "...", "value": ...}` (`name` or `placeholder` work instead of `variable`, a placeholder may be given with its braces), or a plain object `{"bean.name": "ACME GmbH"}`. In a JSON body `values` is a JSON value, in a multipart request a JSON string.

Options, as query parameter or as a field next to `values`:

- `output=pdf` (default) returns the PDF.
- `output=office` returns the filled file itself, in the format it was sent in: a `.docx` stays `.docx`, an `.xlsm` stays `.xlsm` with its macros, and a legacy `.doc` `.dot` `.rtf` `.xls` `.xlt` `.ppt` `.pot` `.pps` file is written back in that format by LibreOffice. Formulas of Excel files are recalculated. Handy to check a template, or to store or send a filled document instead of a PDF.
- `output=ooxml` returns the filled file as Office Open XML: legacy input comes back as `.docx`/`.xlsx`/`.pptx`, all others as sent.

The response has the content type of the returned format (e.g. `application/msword` for `.doc`) and an `X-Output-Format` header with its extension (`pdf`, `docx`, `doc`, ...); the file name in `Content-Disposition` carries the same extension.
- `unmapped=keep` (default) leaves placeholders without a value in the document, `unmapped=empty` removes them.

**Repeated table rows** (Word and PowerPoint): a placeholder whose variable contains `[]` is a list placeholder, e.g. `{{bean.changeHistory[].revision}}`, and gets an array as value. The table row holding it is repeated once per array entry, entry n filling copy n; the other placeholders of the row get their normal values in every copy. An empty array removes the row, a list placeholder without value leaves the row as it is (`unmapped=empty` removes it). A line feed in an entry becomes a line break in its cell.

```bash
curl -X POST "http://localhost:8086/render" \
    -F "file=@policy.docx" \
    -F 'values={"bean.changeHistory[].revision": ["1", "2"], "bean.changeHistory[].change_log": ["Erstausgabe", "Ziele angepasst"]}' \
    -o policy.pdf
```

A value can also be an object `{"text": "...", "hyperlink": "https://..."}`: the text is inserted as a hyperlink to that address - in Word and PowerPoint as a real link (exported to the PDF as link annotation), in Excel, in headers of sheets and inside field codes as plain text. SpiceCRM uses this for signature lines.

The response carries an `X-Unmapped-Variables` header with the placeholders that got no value, as JSON array.

Notes:

- A placeholder may be split over several formatting runs - Word and PowerPoint do that when part of it was typed or formatted separately. It is still found and replaced as a whole and takes the formatting of its first character.
- A line feed in a value becomes a line break in Word and PowerPoint and stays a line feed in Excel (shown as such in cells with wrap text).
- Excel: a placeholder that fills a whole cell on its own and gets a JSON **number** as value becomes a numeric cell, so the cell's number format applies and formulas referencing it calculate. The workbook is recalculated before the PDF is made. The PDF holds the print areas of the visible sheets; a sheet without print area is printed with its whole used range.
- Placeholders in page headers and footers (all three formats), tables, text boxes and charts are filled too. Placeholders inside Word fields (field codes) and hyperlink targets are not.
- Rendering uses LibreOffice with metric compatible fonts (Carlito for Calibri, Caladea for Cambria, Liberation for Arial/Times New Roman/Courier New), so line and page breaks match Office. Other fonts used by templates (corporate fonts) must be added to the image, e.g. in a derived Dockerfile: `COPY fonts/ /usr/local/share/fonts/` followed by `RUN fc-cache -f`.

Errors are returned as `{"error": "..."}` with a `400` (nothing or invalid input sent), `413` (larger than `MAX_CONTENT_LENGTH_MB`), `415` (not a Word/Excel/PowerPoint file), `422` (damaged or password protected) or `500` (the PDF conversion failed or timed out) status.

**Using it from SpiceCRM**

`SpiceCRM\includes\SpiceOfficeTemplate\SpiceOfficeTemplate` (`api/include/SpiceOfficeTemplate/`) is the client. It reads the service url from the config value `DocumentParser.serviceUrl`, set in the administration under *Document Management > Document Parser* (stored in the `config` table, `category = 'DocumentParser'`, `name = 'serviceUrl'`), e.g. `http://spicecrm-officetemplate:8000`.

Documents use it with the editor type *Datei-Upload* (`upload`): the uploaded file is stored as original in `file` and converted to `file_pdf` with its placeholders left as they are (`POST common/officetemplate/module/{module}/{id}/byfield/{fieldprefix}`). A new document revision takes a copy of the original and converts it with its placeholders left as they are, with the draft watermark. On release the copy is rendered again with each `{{...}}` compiled against the revision (`{{bean.revision}}`, `{{bean.document.document_number}}`, `{{bean.released_by_user_link.full_name}}`, pipes like `{{bean.released_date | dateFormat:'d.m.Y'}}` included), without the watermark. A placeholder runs through the template compiler, which follows only link fields: `{{bean.assigned_user_link.full_name}}`, not `{{bean.assigned_user.full_name}}`; a user's name is `full_name`, `name` stays empty. Line breaks of a text field stay line breaks (`SpiceOfficeTemplate::compileVariable` removes the `<br />` the compiler adds for HTML).

**Change history.** A list placeholder names a list of records before `[]` - a link field, e.g. `{{bean.document.documentrevisions[].revision}}`, or a public method of the bean without required parameters that is declared to return an array of beans - and the path compiled for each record after it (`SpiceOfficeTemplateList`). `DocumentRevision::changeHistory()` returns the released and archived revisions of the document and the revision being released, the oldest first, so a history table row of a controlled document is:

| Version | Datum | Änderung | Geändert von |
|---|---|---|---|
| `{{bean.changeHistory[].revision}}` | `{{bean.changeHistory[].released_date \| dateFormat:'d.m.Y'}}` | `{{bean.changeHistory[].change_log}}` | `{{bean.changeHistory[].released_by_user_link.full_name}}` |

Every release renders the whole history again, so it always lists every released version up to this one; the PDFs of older revisions stay as they were.

While the office editor is open (*Office-Editor* documents), the bar above it has two buttons, shown where the `DocumentFileEditor` componentconfig sets `placeholder_module` (DocumentRevisions for Documents):

- *Platzhalter einfügen* opens the template variable helper of the output templates (`OutputTemplatesVariableHelper`, with the input `beanModule`) on the fields, links and functions of that module and pastes the result as `{{...}}` at the cursor of the editor (Collabora postMessage `Action_Paste`).
- *Unterschriftsfeld* asks for the name of a signature field (default `Sig1`, optionally with signer, e.g. `Sig1:bean.contacts_rel`) and pastes `{{signature:...}}`.

A button inside Collabora's own toolbar (`Insert_Button`) did not show up in the ribbon of Collabora 26.04, so the buttons are SpiceCRM's.

**Signature fields and documents as templates for records.** A document becomes a template with *Ist ein Template* (`is_template`) and a *Zielmodul* (`target_module`), the module whose records it is filled for; the variable helper then offers the fields of that module, and a released revision of a template keeps its placeholders. `{{signature:Sig1}}` marks where Sig1 is signed, `{{signature:Sig1:bean.contacts_rel}}` also names the record that is to sign it, reached through link fields from the record the document is filled for. `POST common/officetemplate/module/{module}/{id}/fromdocument/{documentid}` fills the released revision of a template document whose target module is the module of the record (400 `MSG_DOCUMENT_NO_TEMPLATE_FOR_MODULE` otherwise): a Word file of the DocX editor through TX Control, an uploaded or office edited file through the office template service, where every signature placeholder becomes a hyperlink line that `PdfSignatureFieldWriter` turns into an AcroForm signature field naming its signer. The PDF is stored as attachment of the record. The action `DocumentPdfFromTemplateButton` (*PDF aus Vorlage erstellen*, actionconfig `participantslink`) picks the template in the standard record search, filtered to template documents of the module, runs this route and opens the e-sign send form with the PDF, which proposes the signer of each field. It replaces the former Agreements action (`AgreementPdfFromTemplateButton`, route `module/Agreements/{id}/pdffromtemplate/{documentId}`), which filled DocX templates from the parent of the agreement.

The editor opens in the colour scheme of SpiceCRM: the form post carries `ui_defaults=UITheme=dark|light;SavedUIState=false`. Without `SavedUIState=false` Collabora keeps the theme the browser remembers from an earlier session.


## PDF Diff Service (`Dockerfile.pdfdiff`)

Standalone REST service that compares the text of two PDF files word by word - the approach of the Compare tool of [Stirling-PDF](https://github.com/Stirling-Tools/Stirling-PDF), which only runs in the browser there and has no API - and returns a PDF: words only in the original highlighted red, words only in the changed file green, a bar in the margin next to every changed line. Two layouts: `full` puts every page of the original next to the same page of the changed file, `changes` shows only the changed sections - the lines around each change with some context, the original left, the changed file right, neighbouring changes sharing one excerpt. Every change is a bookmark; on request (`index=true`) the result starts with an index page listing every change with its pages and text, each entry linked to the page showing it. The pages stay vector (the excerpts are clipped, not masked, so no hidden text is left around them) and the result is compressed - it is about as large as the two input files.

The whole document is compared as one word sequence, so text that only moved to another page (a paragraph inserted further up) is no difference. Only the text counts: a changed image, colour or layout is not shown. Rotated text - in practice the *DRAFT* watermark across a page - is left out unless `rotated=true` is sent. Scanned PDFs without a text layer have no words to compare.

**Build**

```bash
docker build -t spicecrm-pdfdiff:latest -f docker/Dockerfile.pdfdiff .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 \
    -t <registry>/spicecrm-pdfdiff:latest \
    -f docker/Dockerfile.pdfdiff . --push
```

**Run**

```bash
docker run -d --name spicecrm-pdfdiff \
    -p 8087:8000 \
    spicecrm-pdfdiff:latest
```

Optional environment variables (all have defaults, none are required):

| Variable                | Default | Description                                                         |
|-------------------------|---------|---------------------------------------------------------------------|
| `PORT`                  | `8000`  | Port the service listens on inside the container                    |
| `MAX_CONTENT_LENGTH_MB` | `100`   | Max accepted request body size (both files together), in MB         |
| `WEB_CONCURRENCY`       | `2`     | Number of gunicorn workers = number of parallel comparisons         |
| `DIFF_TIMEOUT`          | `180`   | Max seconds for one comparison                                      |

**Health check**

```bash
curl http://localhost:8087/health
# -> {"status": "ok"}
```

**Usage**

`POST /diff` takes the two files as multipart fields `original` and `changed`, or as base64 in a JSON body (`{"original": "<base64>", "changed": "<base64>"}`), and returns the comparison as PDF:

```bash
curl -X POST "http://localhost:8087/diff?mode=changes" \
    -F "original=@revision1.pdf" -F "changed=@revision2.pdf" \
    -F "originalLabel=Version 1" -F "changedLabel=Version 2" \
    -o diff.pdf -D -
```

Options, as query parameter, form field or JSON field:

- `mode=full` (default) every page side by side, `mode=changes` only the changed sections.
- `output=pdf` (default) returns the PDF, `output=json` returns `{"file": "<base64>", "pagesTotal", "pagesDiffer", "wordsRemoved", "wordsAdded", "changes": [...]}`, each change as `{"type": "removed|added|replaced", "originalPage", "changedPage", "originalText", "changedText", "outputPage"}` (pages 1 based, a side without words `null`, texts shortened to 160 characters, `outputPage` the page of the result showing it).
- `originalLabel` / `changedLabel` - the captions above the two columns (default *Original* / *Changed*, at most 120 characters).
- `texts` - the other texts of the PDF as JSON object, all optional: `page` (*Page*), `removed`, `added`, `replaced` (*Changed*) for captions and bookmarks, `index` (*Changes*) and `none` (*No differences*) for the index page.
- `index=true` starts the result with the index page.
- `mark=true` (default) draws the bars in the margin, `mark=false` leaves them out.
- `skip=true` (mode `full`) leaves out the page pairs without differences. With the same text in both files there is nothing to show and the answer is `204` without body (with `output=json` an empty `file`); with `index=true` the result is the index page saying so.
- `rotated=true` compares rotated text too.

The response carries the headers `X-Pages-Total` (page pairs, the page count of the longer file), `X-Pages-Differ` (page pairs with differences, `0` for the same text), `X-Words-Removed` and `X-Words-Added`.

Errors are returned as `{"error": "..."}` with a `400` (nothing or invalid input sent), `413` (larger than `MAX_CONTENT_LENGTH_MB`), `415` (not a PDF), `422` (a PDF cannot be read) or `500` (the comparison failed) status.

**Using it from SpiceCRM**

`SpiceCRM\includes\SpicePdfDiff\SpicePdfDiff` (`api/include/SpicePdfDiff/`) is the client. It reads the service url from the config value `PdfDiff.serviceUrl`, set in the administration under *Document Management > PDF Diff* (stored in the `config` table, `category = 'PdfDiff'`, `name = 'serviceUrl'`), e.g. `http://spicecrm-pdfdiff:8000`. While it is set, the capability `spicepdfdiff` is active.

`GET common/pdfdiff/module/{module}/{id}/byfield/{fieldprefix}/compare/{compareid}` compares the text of the PDF in a file field of a record with the one of another record of the same module and returns `{file, file_name, file_mime_type, pages_total, pages_differ, words_removed, words_added, changes}`, the result base64 encoded with the index of its changes; the query parameters `mode`, `originalLabel`, `changedLabel` and `texts` are passed on. Document revisions offer it as *Versionen vergleichen* in their detail actions: a list of the other revisions of the document with a PDF - its columns come from the fieldset in the action config (`fieldset`) - lets the user pick one, then the comparison dialog shows the comparison - whole document or only the changes, switchable - next to the list of changes, which a button hides and shows again; a click on a change jumps to its page. The texts of the PDF come in the user's language.


**Change note of a new revision.** *Neu* in the revisions panel of a document (`DocumentNewRevisionButton`) creates the first revision at once, without asking for a change note. For a later revision, when the pdf diff service and generative AI (`generative_ai`) are active, a released revision has a PDF and the document has a PDF, a modal runs two steps before the revision dialog opens: (1) *Änderungen analysieren* - `GET module/Documents/{id}/revisionchanges` compares the released revision (an office original converted with its placeholders kept, else its PDF) with the current PDF of the document word by word; (2) *Änderungen zusammenfassen* - `POST module/Documents/{id}/revisionchanges/summary` hands the changes to the AI prompt `DocumentRevisionChangeSummary`, which writes the note in the user's language. The note is filled into *protokollierte Änderungen*. If a step fails the user continues without proposal; without the prerequisites the dialog opens empty.


## Office Editor (`Dockerfile.collabora`, `Dockerfile.collaboragate`)

Browser editing of Word, Excel and PowerPoint files embedded in SpiceCRM, with Collabora Online. Documents with the editor type *Office-Editor* (`office`) get an *ändern* button for their file, and an empty one offers *Neues Word-Dokument / Neue Excel-Arbeitsmappe / Neue PowerPoint-Präsentation*. Several users opening the same document edit it together in one live session.

Collabora never stores a file. It talks to SpiceCRM over **WOPI**:

- it reads the original from SpiceCRM (`GET common/officeeditor/wopi/files/{id}/contents`, served from the `upload` stream - S3 in most installations),
- every save comes back the same way (`POST .../contents`), is stored under its md5 like any upload and gets a new PDF from the office template service.

Both sides have to reach each other: the SpiceCRM api fetches `/hosting/discovery` from Collabora, Collabora calls the WOPI routes of the SpiceCRM api, and the browser loads the editor from Collabora in an iframe.

**Security** - three layers:

1. **Access token.** When a user opens the editor, SpiceCRM issues a token for that user, record and field, valid 10 hours (`POST common/officeeditor/module/{module}/{id}/byfield/{field}/session`). It is signed with HMAC-SHA256 using the *Access secret*.
2. **Token gate** (`Dockerfile.collaboragate`). An nginx in front of Collabora that lets nothing through without such a token. Only the gate is exposed, Collabora itself is not reachable from outside:

   | Path                          | Purpose                     | Requires                                       |
   |-------------------------------|-----------------------------|------------------------------------------------|
   | `/browser/<hash>/cool.html`   | the editor page             | access token                                   |
   | `/cool/...`                   | document websocket, files   | access token (in the WOPI source of the path)  |
   | `/cool/clipboard`             | copy and paste              | Collabora's per view tag                       |
   | `/browser/...`                | static editor code          | -                                              |
   | `/hosting/discovery`          | editor urls, proof keys     | header `X-SpiceCRM-Gate: <secret>`             |
   | `/cool/convert-to`, admin, metrics, everything else | -    | always 403                                     |

3. **WOPI proof.** Collabora signs every call to SpiceCRM's WOPI routes with the RSA key `Dockerfile.collabora` generates during the build. SpiceCRM checks the signature against the public key in the discovery and refuses calls without it (401). A token copied out of a browser therefore cannot be used to read or overwrite a file directly. A redeployed Collabora with a new key is picked up automatically.

Additionally, `aliasgroup1` (and further groups) let Collabora load files only from the listed SpiceCRM hosts, each instance accepts only the access tokens it issued itself, and the admin console is switched off.

**Build**

```bash
docker build -t spicecrm-collabora:latest -f docker/Dockerfile.collabora .
docker build -t spicecrm-collabora-gate:latest -f docker/Dockerfile.collaboragate .
```

**Build and push for both platforms** (Cloud Run, GKE, Apple Silicon):

```bash
docker buildx build --platform linux/amd64,linux/arm64 -t <registry>/spicecrm-collabora:26.04.6.1.1 -f docker/Dockerfile.collabora . --push
docker buildx build --platform linux/amd64,linux/arm64 -t <registry>/spicecrm-collabora-gate:1.0.0 -f docker/Dockerfile.collaboragate . --push
```

Every build of `Dockerfile.collabora` creates a new proof key, which is part of the image - keep the image in a private registry.

`Dockerfile.collabora` pins the version (`collabora/code:26.04.6.1.1`) and sets defaults. The base image reads its configuration from environment variables at start:

| Variable       | Default                                            | Description |
|----------------|----------------------------------------------------|-------------|
| `aliasgroup1`  | -                                                  | **Required.** The SpiceCRM host Collabora accepts WOPI sources from: scheme + host (+ port), e.g. `https://crm.example.com`. The host part may be a regular expression matched against the whole host name, e.g. `https://.*\.example\.com` for every instance of a domain. Another domain goes into `aliasgroup2`, and so on. |
| `server_name`  | the request host                                   | Host (+ port) the browser reaches the gate under, e.g. `collabora.example.com`. The editor urls in the discovery are built from it. |
| `extra_params` | `--o:ssl.enable=false --o:ssl.termination=true --o:admin_console.enable=false` | coolwsd options. Setting it replaces the default, so always repeat these. Add `--o:net.content_security_policy=frame-ancestors <SpiceCRM frontend origin>;` - otherwise the browser refuses to show the editor inside SpiceCRM. |
| `dictionaries` | `de_DE de_AT de_CH en_US en_GB`                    | Spell check languages. |

`Dockerfile.collaboragate`:

| Variable             | Default          | Description |
|----------------------|------------------|-------------|
| `GATE_SECRET`        | -                | **Required.** The shared secret - the same value as *Access secret* in SpiceCRM. Without it every guarded request is refused. Generate it with `openssl rand -hex 32`. |
| `COLLABORA_UPSTREAM` | `127.0.0.1:9980` | host:port of Collabora (the Cloud Run sidecar address) |
| `PORT`               | `8080`           | port the gate listens on |

**Run** (local development against `https://spicecrmfactory:8890`, framed by the dev server on `localhost:3333`) - Collabora on an internal network, only the gate published:

```bash
docker network create spicecrm-office

docker run -d --name spicecrm-collabora --network spicecrm-office \
    --add-host spicecrmfactory:host-gateway \
    -e "aliasgroup1=https://spicecrmfactory:8890" \
    -e "server_name=localhost:9980" \
    -e "extra_params=--o:ssl.enable=false --o:ssl.termination=false --o:ssl.ssl_verification=false --o:admin_console.enable=false --o:net.content_security_policy=frame-ancestors http://localhost:3333;" \
    spicecrm-collabora:latest

docker run -d --name spicecrm-collabora-gate --network spicecrm-office -p 9980:8080 \
    -e "GATE_SECRET=<the access secret>" \
    -e "COLLABORA_UPSTREAM=spicecrm-collabora:9980" \
    spicecrm-collabora-gate:latest
```

- `--add-host` lets the container resolve the dev host name to the Mac.
- `ssl.ssl_verification=false` only because the dev certificate is self-signed - never in production.
- `ssl.termination=false` because nothing terminates TLS in front of it locally.

**Health check**

```bash
curl -s http://localhost:9980/healthz                                                        # the gate -> ok
curl -s -o /dev/null -w "%{http_code}\n" -H "X-SpiceCRM-Gate: <the access secret>" \
    http://localhost:9980/hosting/discovery                                                  # Collabora through the gate -> 200
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:9980/hosting/discovery             # without the secret -> 403
```

**Configure SpiceCRM** - in the administration under *Document Management > Collabora Editor* (stored in the `config` table, `category = 'CollaboraEditor'`):

| Name           | Example                       | Description |
|----------------|-------------------------------|-------------|
| `serviceUrl`   | `https://collabora.example.com`  | the gate, as the browser and the SpiceCRM api reach it |
| `wopiHostUrl`  | `https://crm.example.com/api` | the SpiceCRM api, as Collabora reaches it |
| `accessSecret` | `openssl rand -hex 32`        | the secret shared with the gate (`GATE_SECRET`) |

Collabora sends its access token a second time as `Authorization: Bearer` header, which SpiceCRM would take for an API key and reject. `api/.htaccess` therefore sets `force-authorization-none: true` for `/common/officeeditor/wopi/` (needs `mod_headers`, part of `Dockerfile.spicecrm`). Behind nginx or another proxy, set that request header for the same path there.

### Provisioning on Google Cloud (Cloud Run)

One Cloud Run service with two containers: the gate receives all traffic, and Collabora runs as sidecar, reachable only from the gate on `127.0.0.1:9980`. The service is described in [`collaboragate/cloudrun-service.yaml`](collaboragate/cloudrun-service.yaml).

Cloud Run fits as long as **one instance** is enough. Collaboration needs every user of a document on the same Collabora instance, and Cloud Run's session affinity sticks per browser, not per document. With two instances, two users of the same document would edit separate copies, and the last save would win. One instance with 2 vCPU / 4 GiB for Collabora should carry a few dozen open documents. Beyond that, see GKE below.

1. **Push both images** to Artifact Registry (`europe-west3` as example region):

```bash
gcloud artifacts repositories create spicecrm --repository-format=docker --location=europe-west3   # once

gcloud auth configure-docker europe-west3-docker.pkg.dev

docker buildx build --platform linux/amd64,linux/arm64 \
    -t europe-west3-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora:26.04.6.1.1 \
    -f docker/Dockerfile.collabora . --push

docker buildx build --platform linux/amd64,linux/arm64 \
    -t europe-west3-docker.pkg.dev/PROJECT_ID/spicecrm/spicecrm-collabora-gate:1.0.0 \
    -f docker/Dockerfile.collaboragate . --push
```

2. **Store the secret** in Secret Manager and let the service's runtime service account read it (the Compute Engine default service account unless the service names another):

```bash
openssl rand -hex 32 | tr -d '\n' | gcloud secrets create collabora-gate-secret --data-file=- --project=PROJECT_ID

gcloud secrets add-iam-policy-binding collabora-gate-secret --project=PROJECT_ID \
    --member="serviceAccount:PROJECT_NUMBER-compute@developer.gserviceaccount.com" \
    --role="roles/secretmanager.secretAccessor"
```

3. **Deploy.** Fill in `PROJECT_ID`, `REGION`, the SpiceCRM host and the editor host in `cloudrun-service.yaml`, then:

```bash
gcloud run services replace docker/collaboragate/cloudrun-service.yaml --project=PROJECT_ID --region=europe-west3

gcloud run services add-iam-policy-binding spicecrm-collabora --project=PROJECT_ID --region=europe-west3 \
    --member=allUsers --role=roles/run.invoker
```

- The public invoker binding is required: the browser loads the editor directly and has no Google identity. The gate is what keeps strangers out.
- `cpu-throttling: false` and `minScale: 1` keep the editor sessions and their autosave running between requests, and avoid a cold start of ~15 s when the first user opens a document.
- `timeoutSeconds: 3600` is the longest a WebSocket may stay open on Cloud Run. After 60 minutes the editor reconnects on its own (with the same token, through the gate).
- `maxScale: 1` - see above. Restarting the revision closes all open sessions, and Collabora saves them on shutdown.
- Without a custom domain, use the `run.app` host as `server_name` (host only, no `https://`) and the `run.app` url as *Collabora Editor > serviceUrl*.

4. **Custom domain** (optional): map `collabora.example.com` to the service with a global external Application Load Balancer and a serverless NEG (recommended), or with `gcloud beta run domain-mappings create --service=spicecrm-collabora --domain=collabora.example.com --region=europe-west3`.

5. **Configure SpiceCRM** with the public urls and the secret:

```bash
gcloud secrets versions access latest --secret=collabora-gate-secret --project=PROJECT_ID   # -> Access secret
```

Then check the round trip: open a document with the editor type *Office-Editor*, click *ändern*, change something, save, close - the PDF in the record view shows the change.

**Sandbox on Cloud Run:** Collabora normally keeps every open document in its own sandbox, built with Linux capabilities that Cloud Run does not grant. It then runs without that per-document sandbox and logs `enterMountingNS ... EPERM`. Editing, saving and conversion work regardless (tested with all capabilities dropped). Documents of one SpiceCRM installation share the instance anyway. Do not serve several customers from one Collabora service on Cloud Run - give each installation its own service, or use GKE with `SYS_ADMIN`.

### Provisioning on GKE

Manifests and a step-by-step guide are in [`k8s/collabora/`](k8s/collabora/README.md): one pod with the gate and Collabora, a Service with `BackendConfig` (websocket timeout, health check), and a GCE Ingress with a managed certificate. GKE grants the default container capabilities, which is all Collabora needs for its per-document sandbox. Running more than one Collabora pod needs routing by document (`WOPISrc`); the guide lists the options.

**Licence:** `collabora/code` is the development edition (CODE) - meant for testing and small setups. It shows a notice beyond a small number of open documents and connections. Production use needs a Collabora Online subscription. Only the second `FROM` line changes: the subscription image comes from Collabora's registry and reads the same environment variables. ONLYOFFICE Docs speaks the same WOPI protocol and would be the alternative.


# Exporting Images (for transfer / deployment without a registry)

Once an image has been built locally, it can be saved to a tar archive and loaded on another machine that doesn't have access to the same registry — no push/pull required.

**Save**

```bash
# preserves layers, tags and history
docker save -o spicecrm-imageconvert.tar spicecrm-imageconvert:latest

# optionally compress it
docker save spicecrm-imageconvert:latest | gzip > spicecrm-imageconvert.tar.gz
```

Multiple images can be bundled into a single archive:

```bash
docker save -o spicecrm-images.tar \
    spicecrm-more:latest \
    spicecrm-allinone:latest \
    spicecrm-imageconvert:latest \
    spicecrm-html-to-pdf:latest \
    spicecrm-mailparse:latest \
    spicecrm-pdflib:latest
```

**Load** (on the target machine)

```bash
docker load -i spicecrm-imageconvert.tar

# or, if gzipped:
gunzip -c spicecrm-imageconvert.tar.gz | docker load
```

`docker load` restores the image under its original name/tag, so it can be `docker run` immediately, exactly as documented above for each image.

> `docker save`/`docker load` operate on images, with full layer history — this is what you want for redistributing a built image. `docker export`/`docker import` instead flatten a *running container's* filesystem into a single layer with no history/tags, which is rarely what's needed here.

# Utility Containers (not built from this repo)

The services the images above expect — database, search, cache, object storage — pulled from their upstream registries. There is no Dockerfile for these here; the commands are meant for local development, not for production deployments.

All examples map the service to a host port, so they can be reached as `localhost:<port>` from the host and as `host.docker.internal:<port>` from inside another container. Alternatively, put SpiceCRM and the utilities on one user-defined network and address them by container name:

```bash
docker network create spicecrm-net
# then add --network spicecrm-net to every docker run below, and use e.g.
# mysql:3306, elasticsearch:9200, valkey:6379, minio:9000 as host names
```

## Databases

SpiceCRM picks its driver via `DB_TYPE` (see the table in the SpiceCRM core section above): `mysql` for MySQL and MariaDB, `pgsql` for PostgreSQL and `oci8` for Oracle — all three drivers are built into `Dockerfile.spicecrm`. Each database below is a container of its own; `Dockerfile.allinone` bundles MariaDB and stays MySQL-only.

### MySQL

Official [`mysql`](https://hub.docker.com/_/mysql) image. `mysql:8.4` is the current LTS release, `mysql:9` the innovation track.

**Run**

```bash
docker run -d --name mysql \
    -p 3308:3306 \
    -e MYSQL_ROOT_PASSWORD=root \
    -e MYSQL_DATABASE=spicecrm_factory \
    -e MYSQL_USER=spicecrm \
    -e MYSQL_PASSWORD=spicecrm \
    -v mysql-data:/var/lib/mysql \
    mysql:8.4 \
    --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
```

The database from `MYSQL_DATABASE` is created on first start and `MYSQL_USER` gets all privileges on it — that is exactly what the installer needs, no manual `GRANT` required. The `--character-set-server`/`--collation-server` flags are server defaults, not one-off settings, so tables created later by the installer inherit them.

| Variable              | Description                                                            |
|-----------------------|------------------------------------------------------------------------|
| `MYSQL_ROOT_PASSWORD` | Required (unless `MYSQL_ALLOW_EMPTY_PASSWORD=1`), password for `root`  |
| `MYSQL_DATABASE`      | Database created on first start                                        |
| `MYSQL_USER`          | User created on first start                                            |
| `MYSQL_PASSWORD`      | Password for `MYSQL_USER`                                              |

For MySQL 9 (innovation release) the very same command works, only the tag and the volume change:

```bash
docker run -d --name mysql9 \
    -p 3309:3306 \
    -e MYSQL_ROOT_PASSWORD=root \
    -e MYSQL_DATABASE=spicecrm_factory \
    -e MYSQL_USER=spicecrm \
    -e MYSQL_PASSWORD=spicecrm \
    -v mysql9-data:/var/lib/mysql \
    mysql:9 \
    --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
```

MySQL 9 dropped the `mysql_native_password` plugin entirely, so every account authenticates via `caching_sha2_password`. PHP's `mysqlnd` (and with it the `mysqli` driver SpiceCRM uses) supports that, so no `--default-authentication-plugin` workaround is needed — but older external clients that only speak the native plugin will no longer connect. Innovation releases also have a short support window, so prefer `mysql:8.4` unless a 9.x feature is actually needed.

**Health check**

```bash
docker exec mysql mysqladmin ping -uroot -proot
# -> mysqld is alive
```

The server needs a few seconds on first start (it initializes the data directory), so expect `mysqladmin ping` to fail until then.

**Usage**

```bash
docker exec -it mysql mysql -uspicecrm -pspicecrm spicecrm_factory
# from the host, with a local client:
mysql -h 127.0.0.1 -P 3308 -uspicecrm -pspicecrm spicecrm_factory
```

Matching environment for the SpiceCRM container documented above:

```bash
-e DB_HOST=host.docker.internal \
-e DB_PORT=3308 \
-e DB_USER=spicecrm \
-e DB_PASSWORD=spicecrm \
-e DB_NAME=spicecrm_factory
```

If strict mode rejects legacy inserts, start the server with a relaxed `sql_mode`, e.g. append `--sql-mode="ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION"` to the `docker run` command.

**Stop / remove**

```bash
docker rm -f mysql          # keeps the volume
docker volume rm mysql-data # discards the database
```

### MariaDB

Official [`mariadb`](https://hub.docker.com/_/mariadb) image, wire compatible with the `mysqli` driver SpiceCRM uses — that is what the all-in-one image bundles. The same variables as for MySQL apply (`MARIADB_*` names also work), and so do the health check, usage and `DB_*` environment from the MySQL section.

**Run**

```bash
docker run -d --name mariadb \
    -p 3308:3306 \
    -e MYSQL_ROOT_PASSWORD=root \
    -e MYSQL_DATABASE=spicecrm_factory \
    -e MYSQL_USER=spicecrm \
    -e MYSQL_PASSWORD=spicecrm \
    -v mariadb-data:/var/lib/mysql \
    mariadb:11
```

**Stop / remove**

```bash
docker rm -f mariadb
docker volume rm mariadb-data
```

### PostgreSQL

Official [`postgres`](https://hub.docker.com/_/postgres) image.

**Run**

```bash
docker run -d --name postgres \
    -p 5433:5432 \
    -e POSTGRES_PASSWORD=postgres \
    -e POSTGRES_USER=spicecrm \
    -e POSTGRES_DB=spicecrm_factory \
    -v postgres-data:/var/lib/postgresql \
    postgres:18
```

| Variable            | Description                                                                        |
|---------------------|------------------------------------------------------------------------------------|
| `POSTGRES_PASSWORD` | Required, password of `POSTGRES_USER`                                              |
| `POSTGRES_USER`     | Superuser created on first start, default `postgres`                               |
| `POSTGRES_DB`       | Database created on first start, defaults to the user name                         |
| `PGDATA`            | Data directory, default `/var/lib/postgresql/18/docker` on 18+                      |

Note the volume path: since version 18 the image places the cluster in a version specific subdirectory (`/var/lib/postgresql/18/docker`) and expects a **single mount at `/var/lib/postgresql`** so that `pg_upgrade --link` can work across mount boundaries. Mounting `/var/lib/postgresql/data` instead — the path that was correct up to 17 — makes the container refuse to start with a "there appears to be PostgreSQL data in /var/lib/postgresql/data (unused mount/volume)" error.

SpiceCRM ships a PostgreSQL driver (`PostgreSQLManager`, `api/extensions/include/SpiceDictionary/database/PostgreSQLManager.php`), selected with `'db_type' => 'pgsql'` in the `dbconfig` section of `api/config.php`. `Dockerfile.spicecrm` installs the required PHP `pgsql` extension and its entrypoint writes the matching `db_type`/`db_manager` pair when started with `-e DB_TYPE=pgsql`, so pointing the core image at a Postgres server needs no image change.

**Health check**

```bash
docker exec postgres pg_isready -U spicecrm -d spicecrm_factory
# -> /var/run/postgresql:5432 - accepting connections
```

**Usage**

```bash
docker exec -it postgres psql -U spicecrm -d spicecrm_factory
# from the host, with a local client:
psql -h 127.0.0.1 -p 5433 -U spicecrm -d spicecrm_factory
```

Matching environment for the SpiceCRM container documented above:

```bash
-e DB_TYPE=pgsql \
-e DB_HOST=host.docker.internal \
-e DB_PORT=5433 \
-e DB_USER=spicecrm \
-e DB_PASSWORD=postgres \
-e DB_NAME=spicecrm_factory
```

**Stop / remove**

```bash
docker rm -f postgres          # keeps the volume
docker volume rm postgres-data # discards the database
```

### Oracle Database Free

Oracle's [`container-registry.oracle.com/database/free`](https://container-registry.oracle.com/ords/ocr/ba/database/free) image — Oracle AI Database 26ai Free (release 23.26.3), the no-cost edition capped at 2 CPUs, 2 GB SGA/PGA and 12 GB user data. The registry serves it anonymously, so no `docker login` is needed.

The `-lite` tag is the slimmed down variant of that image and the one used here: about 0.9 GB to pull instead of 3.7 GB for `latest`, with the database already created inside the image, so the first start takes roughly a minute instead of several. Both tags are published for `linux/amd64` and `linux/arm64`.

**Run**

```bash
docker run -d --name oracle-free \
    --platform linux/amd64 \
    -p 1521:1521 \
    -e ORACLE_PWD=YourPassword123 \
    -v oracle-free-data:/opt/oracle/oradata \
    --shm-size=1g \
    container-registry.oracle.com/database/free:latest-lite
```

The listener is on `localhost:1521`, the container database is `FREE` and it holds one pluggable database, `FREEPDB1` — that PDB is what an application connects to, not the CDB. `ORACLE_PWD` sets the password of `SYS`, `SYSTEM` and `PDBADMIN` at once; if it is omitted a random one is generated and printed to the container log, and it can be changed later with `docker exec oracle-free ./setPassword.sh <new>`. The volume at `/opt/oracle/oradata` is where the database lives, so it survives `docker rm`.

| Flag / variable          | Description                                                                       |
|--------------------------|-----------------------------------------------------------------------------------|
| `ORACLE_PWD`             | Password for `SYS`, `SYSTEM` and `PDBADMIN`; random and logged if unset            |
| `--platform linux/amd64` | Pins the x86 build, e.g. to match an amd64 production host                         |
| `--shm-size=1g`          | Shared memory for the SGA                                                          |
| `-v …:/opt/oracle/oradata` | Data files, control files and redo logs                                          |

`--platform linux/amd64` is only needed to force the x86 image: on Apple Silicon it then runs emulated and is noticeably slower, so drop the flag to get the native arm64 image instead.

`--shm-size=1g` raises Docker's default 64 MB `/dev/shm`. The image runs with automatic *shared* memory management (`memory_target = 0`, `sga_max_size = 1536M`), which allocates System V shared memory rather than `/dev/shm`, so it does start without the flag — but Oracle asks for at least 1 GB, and the flag becomes mandatory as soon as AMM (`memory_target`) is turned on, which otherwise fails at startup with `ORA-00845`.

Two differences to the full image are worth knowing, because both change how the container is set up:

- The database is pre-created and only unpacked on first start, so its character set is fixed at `AL32UTF8` — the value `OCI8Manager` expects — and `ORACLE_CHARACTERSET` has nothing left to influence.
- `APP_USER` / `APP_USER_PASSWORD` are not evaluated by the lite startup script, so no application schema is created for you — see below. Custom `.sql`/`.sh` files mounted into `/opt/oracle/scripts/startup` are still executed, on every start.

Only the listener port `1521` is exposed; Enterprise Manager Database Express (port `5500`) is not part of the lite image.

**Create the SpiceCRM schema**

`FREEPDB1` ships without a `USERS` tablespace and with Oracle Managed Files off, so the tablespace is created with an explicit datafile path:

```bash
docker exec -i oracle-free sqlplus -s / as sysdba <<'SQL'
alter session set container = FREEPDB1;
create tablespace spicecrm datafile '/opt/oracle/oradata/FREE/FREEPDB1/spicecrm01.dbf' size 512M autoextend on next 128M;
create user spicecrm identified by Spicecrm123 default tablespace spicecrm quota unlimited on spicecrm;
grant connect, resource to spicecrm;
exit
SQL
```

The password has to satisfy Oracle's default verifier (at least 8 characters, mixing upper case, lower case and a digit). Mount the same statements as a `.sql` file into `/opt/oracle/scripts/startup` to have them applied automatically.

**Health check**

```bash
docker inspect --format '{{.State.Health.Status}}' oracle-free
# -> healthy

docker exec oracle-free /opt/oracle/checkDBStatus.sh
# prints nothing, exits 0 once the database is open
```

The first start unpacks the database — about a minute natively, considerably longer under `--platform` emulation. Follow it with `docker logs -f oracle-free` and wait for `DATABASE IS READY TO USE!`.

**Usage**

```bash
docker exec -it oracle-free sqlplus spicecrm/Spicecrm123@//localhost:1521/FREEPDB1
# as SYSDBA in the container database:
docker exec -it oracle-free sqlplus / as sysdba
# from the host, with a local client:
sqlplus spicecrm/Spicecrm123@//127.0.0.1:1521/FREEPDB1
```

Matching environment for the SpiceCRM container documented above — `DB_NAME` is the TNS connect descriptor the driver dials, not a schema name, while `DB_HOST`/`DB_PORT` are only recorded in `api/config.php`:

```bash
-e DB_TYPE=oci8 \
-e DB_HOST=host.docker.internal \
-e DB_PORT=1521 \
-e DB_USER=spicecrm \
-e DB_PASSWORD=Spicecrm123 \
-e DB_NAME=//host.docker.internal:1521/FREEPDB1
```

`Dockerfile.spicecrm` installs the Oracle Instant Client (Basiclite) plus the PECL `oci8` extension, so `DB_TYPE=oci8` works out of the box. Basiclite covers Unicode and English error messages; a database in a non-Unicode character set needs the full `basic` client instead — swap the zip name in the Dockerfile's Instant Client block.

**Stop / remove**

```bash
docker rm -f oracle-free          # keeps the volume
docker volume rm oracle-free-data # discards the database
```

## Search Engine

SpiceCRM's full text search talks to the engine through `ElasticHandler` (`api/include/SpiceFTSManager/ElasticHandler.php`), which targets Elasticsearch major version `9` — so pin a 9.x tag for Elasticsearch, or use OpenSearch as the compatible alternative below. Either engine takes considerably longer to start than the other services here (JVM plus security bootstrap), so give it up to a minute before the first request succeeds.

**Use it in SpiceCRM**

`ElasticHandler` reads its connection from the `fts` category of the `config` table (`category`, `name`, `value`), which is merged over whatever `api/config.php` sets, so a few rows are enough:

```sql
INSERT INTO config (category, name, value) VALUES
    ('fts', 'server',     'host.docker.internal'),
    ('fts', 'port',       '9204'),
    ('fts', 'protocol',   'http'),
    ('fts', 'https',      'false'),
    ('fts', 'ssl_verify', 'false'),
    ('fts', 'username',   'elastic'),
    ('fts', 'password',   'elastic'),
    ('fts', 'prefix',     'spicecrm_factory_');
```

| `fts` setting                         | Meaning                                                                            |
|---------------------------------------|------------------------------------------------------------------------------------|
| `server`                              | Host name only — the URL is built as `{protocol}://{server}:{port}`                 |
| `port`                                | Mandatory, no default; nothing is indexed while server or port is empty             |
| `protocol`                            | `http` or `https`                                                                   |
| `https`                               | `true` forces `https` regardless of `protocol`                                       |
| `ssl_verify`                          | `true` turns on peer and host certificate verification                              |
| `username` / `password`               | Sent as basic auth, matching `ELASTIC_PASSWORD` (or the OpenSearch admin user)       |
| `prefix`                              | Index name prefix; in a multi tenant setup the tenant id is appended automatically   |
| `number_of_shards` / `number_of_replicas` | Index defaults — set replicas to `0` on a single node so indices report green   |
| `max_ngram`                           | Maps to the index setting `max_ngram_diff`                                          |

Values are stored as strings; `SpiceConfig::convertValue()` turns `true`/`false` into booleans and `1`/`0` into integers. The merged config is cached (cache key `dbconfig`), so clear the cache after changing rows.

Matching environment for the SpiceCRM container documented above (for OpenSearch use `ES_PORT=9205` plus the `ES_PROTOCOL`/`ES_HTTPS`/`ES_USER`/`ES_PASSWORD` values of the variant chosen):

```bash
-e ES_HOST=host.docker.internal \
-e ES_PORT=9204 \
-e ES_PROTOCOL=http \
-e ES_HTTPS=false \
-e ES_USER=elastic \
-e ES_PASSWORD=elastic \
-e ES_PREFIX=spicecrm_factory_
```

### Elasticsearch

Official [`elasticsearch`](https://www.docker.elastic.co) image — the engine `ElasticHandler` is written against.

**Run** (single node, authentication on, TLS off — same setup as the all-in-one image)

```bash
docker run -d --name elasticsearch \
    -p 9204:9200 \
    -e discovery.type=single-node \
    -e xpack.security.enabled=true \
    -e xpack.security.http.ssl.enabled=false \
    -e xpack.security.transport.ssl.enabled=false \
    -e ELASTIC_PASSWORD=elastic \
    -e "ES_JAVA_OPTS=-Xms512m -Xmx512m" \
    -v elasticsearch-data:/usr/share/elasticsearch/data \
    docker.elastic.co/elasticsearch/elasticsearch:9.5.1
```

Elastic's registry has no floating minor tag (`:9.5` does not resolve), so the patch version has to be pinned — `9.5.1` is the current 9.5 release. Turning TLS off keeps the endpoint plain `http`, which is what `ES_PROTOCOL=http` / `ES_HTTPS=false` expect. For a throwaway instance without any credentials, use `-e xpack.security.enabled=false` instead of the three security variables and drop `ELASTIC_PASSWORD`.

| Variable                            | Description                                                     |
|-------------------------------------|-----------------------------------------------------------------|
| `discovery.type=single-node`        | Skips cluster bootstrap checks, required for a one-node instance |
| `ELASTIC_PASSWORD`                  | Password of the built-in `elastic` user                          |
| `xpack.security.enabled`            | `false` disables authentication entirely                         |
| `xpack.security.http.ssl.enabled`   | `false` serves the REST API over plain http                      |
| `ES_JAVA_OPTS`                      | JVM heap, keep min and max identical                             |

**Health check**

```bash
curl -u elastic:elastic http://localhost:9204/_cluster/health?pretty
# -> "status" : "green" (a single node with no replicas reports "yellow" once indices exist, which is fine)
```

**Stop / remove**

```bash
docker rm -f elasticsearch          # keeps the volume
docker volume rm elasticsearch-data # discards the indices
```

### OpenSearch

[`opensearchproject/opensearch`](https://hub.docker.com/r/opensearchproject/opensearch) speaks a largely Elasticsearch compatible REST API (the project forked from Elasticsearch 7.10), so it can stand in for local development. `ElasticHandler` is written against Elasticsearch 9 though, so mappings and query features are not guaranteed to behave identically; prefer Elasticsearch when in doubt.

**Run** (single node, security plugin off — local development only)

```bash
docker run -d --name opensearch \
    -p 9205:9200 \
    -e discovery.type=single-node \
    -e DISABLE_SECURITY_PLUGIN=true \
    -e "OPENSEARCH_JAVA_OPTS=-Xms512m -Xmx512m" \
    -v opensearch-data:/usr/share/opensearch/data \
    opensearchproject/opensearch:3
```

With the security plugin enabled instead, an initial admin password is mandatory (and the endpoint is https with a self-signed certificate):

```bash
docker run -d --name opensearch \
    -p 9205:9200 \
    -e discovery.type=single-node \
    -e OPENSEARCH_INITIAL_ADMIN_PASSWORD='Str0ng-Passw0rd!' \
    -e "OPENSEARCH_JAVA_OPTS=-Xms512m -Xmx512m" \
    -v opensearch-data:/usr/share/opensearch/data \
    opensearchproject/opensearch:3
```

**Health check**

```bash
# security plugin disabled
curl http://localhost:9205/_cluster/health?pretty

# security plugin enabled (self-signed certificate, hence -k)
curl -k -u 'admin:Str0ng-Passw0rd!' https://localhost:9205/_cluster/health?pretty
```

**Stop / remove**

```bash
docker rm -f opensearch          # keeps the volume
docker volume rm opensearch-data # discards the indices
```

## In-Memory Store

The cache backend SpiceCRM can use instead of file caching. Valkey and Redis are interchangeable here — same protocol, same clients, the commands below differ only in the binary names (`valkey-server`/`valkey-cli` versus `redis-server`/`redis-cli`).

**Use it in SpiceCRM**

`SpiceCache` picks its backend from the `cache` category of the `config` table and instantiates `SpiceCRM\includes\SpiceCache\{cache.class}` (`api/include/SpiceCache/SpiceCache.php`), so pointing it at one of the containers below means three rows:

```sql
INSERT INTO config (category, name, value) VALUES
    ('cache', 'class',      'SpiceCacheRedis'),
    ('cache', 'redis_host', 'host.docker.internal'),
    ('cache', 'redis_port', '6379');
```

Without a `cache.class` row, `SpiceCacheFile` is used; `redis_host`/`redis_port` default to `localhost:6379`. Two things to be aware of before switching:

- `SpiceCacheRedis` uses PHP's `Redis` class from the **phpredis** extension, which `Dockerfile.spicecrm` does not install — add `redis` to its `pecl install`/`docker-php-ext-enable` line to use this backend from the image.
- The backend only calls `connect()`, never `AUTH` (`api/include/SpiceCache/SpiceCacheRedis.php`), so the server must run **without** `--requirepass` — commands against a password protected instance fail and caching silently stops working.

Common options passed to `valkey-server` (and identically to `redis-server`):

| Option                           | Description                                                          |
|----------------------------------|----------------------------------------------------------------------|
| `--appendonly yes`               | Append-only-file persistence, survives container recreation via `-v` |
| `--requirepass <secret>`         | Require `AUTH` before any command                                    |
| `--maxmemory 256mb`              | Memory cap                                                           |
| `--maxmemory-policy allkeys-lru` | Evict least recently used keys when the cap is hit                   |

### Valkey

Official [`valkey/valkey`](https://hub.docker.com/r/valkey/valkey) image — the BSD licensed Redis fork, drop-in compatible with the Redis protocol and clients.

**Run**

```bash
docker run -d --name valkey \
    -p 6379:6379 \
    -v valkey-data:/data \
    valkey/valkey:9-alpine \
    valkey-server --appendonly yes
```

`--appendonly yes` writes an append-only file into the `valkey-data` volume, so the data survives container recreation; drop it (and the `-v`) for a throwaway in-memory instance.

With a password (recommended as soon as the port is reachable from outside the machine, but not usable as a SpiceCRM cache — see above):

```bash
docker run -d --name valkey \
    -p 6379:6379 \
    -v valkey-data:/data \
    valkey/valkey:9-alpine \
    valkey-server --appendonly yes --requirepass mysecret
```

**Health check**

```bash
docker exec valkey valkey-cli ping
# -> PONG

# with a password
docker exec valkey valkey-cli -a mysecret ping
```

**Usage**

```bash
docker exec -it valkey valkey-cli
# 127.0.0.1:6379> set foo bar
# 127.0.0.1:6379> get foo
```

**Stop / remove**

```bash
docker rm -f valkey          # keeps the volume
docker volume rm valkey-data # discards the persisted data
```

### Redis

The official [`redis`](https://hub.docker.com/_/redis) image works just as well; only the binary names change.

**Run**

```bash
docker run -d --name redis \
    -p 6379:6379 \
    -v redis-data:/data \
    redis:8-alpine \
    redis-server --appendonly yes
```

**Health check**

```bash
docker exec redis redis-cli ping
# -> PONG
```

**Usage**

```bash
docker exec -it redis redis-cli
```

**Stop / remove**

```bash
docker rm -f redis          # keeps the volume
docker volume rm redis-data # discards the persisted data
```

## MinIO (local S3 storage)

Official [`minio/minio`](https://quay.io/repository/minio/minio) image, an S3 compatible object storage. Useful to develop and test the `S3StorageStream` data stream (`api/include/DataStreams/wrappers/S3StorageStream.php`) without an AWS account.

**Run**

```bash
# 9100/9101 on the host, not 9000/9001: port 9000 is Xdebug's default debug port
# (Xdebug 2, and still what MAMP's php.ini template ships), and a MinIO container
# holding it makes Xdebug connect to MinIO instead of the IDE - which fails silently
docker run -d --name minio \
    -p 9100:9000 \
    -p 9101:9001 \
    -e MINIO_ROOT_USER=minioadmin \
    -e MINIO_ROOT_PASSWORD=minioadmin \
    -v minio-data:/data \
    quay.io/minio/minio:latest \
    server /data --console-address ":9001"
```

Inside the container MinIO serves the S3 API on `9000` and the web console on `9001`; the mapping above publishes them on the host as **9100** and **9101** (log in at http://localhost:9101 with the root user/password above). The image is also mirrored on Docker Hub as `minio/minio:latest`.

The shift away from 9000/9001 is deliberate: **9000 is Xdebug's default debug port** — Xdebug 2's default, still preset in MAMP's php.ini template and in plenty of other setups — and it is also php-fpm's default. A container occupying it costs a working debugger: Xdebug happily connects to MinIO instead of the IDE, gets no DBGp handshake back and gives up without a word, so breakpoints simply never hit and nothing anywhere says why. 9001 moves along with it to keep the pair adjacent. If you do publish MinIO on 9000, make sure nothing else on the machine wants that port.

| Variable              | Description                                                      |
|-----------------------|------------------------------------------------------------------|
| `MINIO_ROOT_USER`     | Access key id, at least 3 characters                             |
| `MINIO_ROOT_PASSWORD` | Secret access key, at least 8 characters                         |
| `MINIO_REGION`        | Optional region name reported by the server, default `us-east-1` |

**Health check**

```bash
curl -o /dev/null -w '%{http_code}\n' http://localhost:9100/minio/health/live
# -> 200 (give it a few seconds after start)
```

**Create a bucket — web console**

Open the console at **http://localhost:9101**, log in with `MINIO_ROOT_USER`/`MINIO_ROOT_PASSWORD`, and create the bucket under *Buckets → Create Bucket* (the same view also lists and browses the objects, which is handy to check what SpiceCRM actually wrote).

MinIO prints both console addresses to its log on startup:

```bash
docker logs minio | grep WebUI
# WebUI: http://172.17.0.8:9001  http://127.0.0.1:9001
```

Both are the container's own view - MinIO knows nothing about the published ports and prints its internal `9001` either way. From the host the console is at **http://localhost:9101**, the host side of the `-p 9101:9001` mapping. The `172.17.0.8` address is the container's own IP on the docker bridge network (`docker inspect minio --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}'`) — it changes whenever the container is recreated, and on Docker Desktop (macOS/Windows) the bridge subnet is not routable from the host, so reach it that way only from another container.

**Create a bucket — `mc`**

The image ships MinIO's own client `mc`, so no extra container is needed. It runs inside the container and therefore addresses MinIO on its internal port `9000`, not on the published `9100`:

```bash
docker exec minio mc alias set local http://localhost:9000 minioadmin minioadmin
docker exec minio mc mb local/spicecrm
docker exec minio mc ls local
```

**Use it in SpiceCRM**

Data streams live in `sysdatastreams` (`id` varchar(36), `name`, `class_namespace`, `config`). The `name` is what decides where files actually go: attachments and uploads all resolve their path through `StreamFactory::getPathPrefix('upload')`, media files through `media`, so the row has to be named `upload` (respectively `media`) to replace the local `UploadStream` default — a row under any other name is only used by code asking for that name.

```sql
INSERT INTO sysdatastreams (id, name, class_namespace, config) VALUES (
    UUID(),
    'upload',
    'SpiceCRM\\includes\\DataStreams\\wrappers\\S3StorageStream',
    '{
        "path": "",
        "class_config": {
            "endpoint": "http://host.docker.internal:9100",
            "accesskey": "minioadmin",
            "secretkey": "minioadmin",
            "bucket": "spicecrm",
            "pathstyle": true,
            "verifyssl": false
        }
    }'
);
```

The outer `config` object is what `StreamFactory` reads: `path` is prepended to every file name (so the resulting prefix is `upload://{path}`, e.g. `"path": "upload/"` to keep the objects in a subfolder of the bucket), and `class_config` is handed to the wrapper. Note the doubled backslashes — `class_namespace` holds a PHP namespace, and the JSON in `config` is a string literal, so both need escaping according to how you insert them.

`pathstyle` has to stay `true` for MinIO (buckets are addressed as `http://host:9100/{bucket}/{key}`, not as a subdomain). Which endpoint to use depends on where SpiceCRM runs, and only the two that go through the host use the published port: `http://host.docker.internal:9100` when SpiceCRM itself runs in a container, `http://localhost:9100` when it runs natively on the host, but `http://minio:9000` when both containers share a user-defined network - that one talks to the container directly and therefore uses MinIO's internal port. `region` may be left out — the wrapper falls back to `us-east-1`, which MinIO accepts.

**Stop / remove**

```bash
docker rm -f minio          # keeps the volume
docker volume rm minio-data # discards the stored objects
```
