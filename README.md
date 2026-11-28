# Chicago Rent

Chicago Rent is an interactive dashboard for exploring rents across Chicago census tracts and block groups over three five-year periods from 2010 through 2024. It combines American Community Survey estimates with Chicago Police Department records to examine how median contract rent relates to recorded violent crimes per 1,000 residents.

[Explore the live dashboard](https://chicagorent.martinbarron.org)

## Project structure

| Path | Contents |
| --- | --- |
| `R/` | Data downloads, geographic processing, model fitting, and website exports. `run_pipeline.R` runs the full workflow. |
| `data/` | Cached source data, geographic boundaries, processed datasets, and web exports. |
| `html/` | The deployable website, including pages, styles, scripts, and generated data in `html/data/web/`. |
| `output/` | Fitted models, results tables, and research reports. |
| `docs/` | Data dictionaries and methodology notes. |
| `tests/` | Checks for the dashboard and model page. |

## Deployment

1. **Build the site data** when deploying from a fresh checkout or refreshing the data. From the project root, install the R packages listed in `packages.txt`, set `CENSUS_API_KEY` in a local `.Renviron` file, and run `Rscript R/run_pipeline.R`. If your local web exports are already current, skip this step.
2. **Preview locally** with `php -S 127.0.0.1:8000 -t html`. Open [localhost:8000](http://localhost:8000/) and check that the map and model results load.
3. **Upload the contents of `html/`** to the PHP host’s document root so `index.html` sits at the root. Preserve the subdirectories, including `vendor/` and `data/web/`. The generated data files are excluded from Git and must be included in the upload.

### Private site statistics

Use PHP 8.1+ with PDO SQLite and HTTPS on the shared host. From a terminal,
run `php scripts/setup-analytics.php /absolute/path/to/public-web-root` once
(use `html` as the argument locally). Save the generated username and password
in your password manager. The setup script creates `chicago-rent-private/`
beside the web root. Keep this directory outside **all** publicly served
directories and writable by the site's PHP account. If necessary, set the
`CHICAGO_RENT_PRIVATE_DIR` environment variable to a private absolute
directory for both setup and web requests. Preserve this directory on redeploy.
If the host has no terminal, generate a separate configuration locally and
upload only its `config.json` to the host’s private directory.

Open `/admin/` directly and sign in at the browser prompt. The dashboard
counts browser identifiers and views from the four main pages and standalone
model report, starting when tracking is installed. Clearing storage or using
another browser creates a new visitor. No IP addresses, user agents, query
strings, or referrers are stored by the analytics application. Dates use
Chicago time. If correct credentials repeatedly trigger a new prompt on
FastCGI hosting, enable forwarding of the HTTP Authorization header to PHP.
