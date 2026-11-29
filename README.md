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

Use PHP 8.1+ with PDO SQLite and HTTPS on the host. On your Mac, from the project
root, run `zsh scripts/hash-admin-password.zsh`. Enter your chosen password twice
at the hidden prompts. Copy the entire hash printed on the last line.

**Existing installation:** Edit `chicago-rent-private/config.json` on the host.
Replace only the value of `password_hash` with the copied hash, keeping the JSON
quotation marks. Keep the existing `username` and `visitor_key`. By default this
private folder sits beside the public web root. Upload `html/admin/index.php`
and `html/admin/admin.css` into the live site's `admin/` directory.

**First installation:** Upload the contents of `html/` and keep the setup script
outside the public web root. Run the following in an SSH terminal, using your
host's PHP CLI executable and actual paths. Paste the hash when prompted.

```sh
/usr/bin/php8.4-cli /path/to/scripts/setup-analytics.php /absolute/path/to/public-web-root
```

For local setup use `php scripts/setup-analytics.php html`. Keep
`chicago-rent-private/` outside all publicly served directories, writable by
the site's PHP account, and preserve it on redeploy. To use another location,
set `CHICAGO_RENT_PRIVATE_DIR` for both setup and web requests.

Open `/admin/` directly and enter the configured username (initially `admin`)
and your **original password** in the sign-in form. Sessions expire after
30 minutes of inactivity. Statistics cover the four main pages. Unique visitors are estimated by browser, and dates use Chicago time.
