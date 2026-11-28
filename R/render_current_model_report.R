# Self-contained companion to the interactive model page.
report_dir <- normalizePath("html/data/web", mustWork=TRUE)
report_params <- list(model_data=file.path(report_dir, "block_group_model_2024.json"))
rmarkdown::render("R/current_model_report.Rmd", output_file="block_group_model_report.html",
  output_dir=report_dir,
  params=report_params,
  envir=new.env(parent=globalenv()), quiet=TRUE)

# Add the first-party page-view script after rendering so Pandoc leaves its URL external.
report_path <- file.path(report_dir, "block_group_model_report.html")
report_html <- readLines(report_path, warn=FALSE)
stopifnot(sum(grepl("</head>", report_html, fixed=TRUE)) == 1L)
writeLines(sub("</head>", '<script defer src="../../visit.js" data-page="report"></script>\n</head>',
               report_html, fixed=TRUE), report_path, useBytes=TRUE)
