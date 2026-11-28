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
2. **Preview locally** with `python3 -m http.server 8000 --directory html`. Open [localhost:8000](http://localhost:8000/) and check that the map and model results load.
3. **Upload the contents of `html/`** to the static host’s document root so `index.html` sits at the root. Preserve the subdirectories, including `vendor/` and `data/web/`. The generated data files are excluded from Git and must be included in the upload.
