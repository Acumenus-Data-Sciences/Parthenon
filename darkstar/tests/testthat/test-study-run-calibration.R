# Synthetic study-run evidence only. No live source or connection is required.
source("/app/api/estimation_worker.R")

testthat::test_that("the standalone default cannot silently replace a locked study minimum", {
  testthat::expect_equal(run_calibration_minimum(NULL), 5L)
  for (n in list(NULL, 0, -1, TRUE, 1.5, "25", c(2, 3), Inf, NA_real_)) {
    testthat::expect_error(
      run_calibration_minimum(list(min_informative_negative_controls = n)),
      "locked integer"
    )
  }
})

testthat::test_that("the frozen minimum counts only informative controls and retains unrounded p", {
  estimates <- list(list(outcome_id = 1L, log_hr = 0.12, se_log_hr = 0.1))
  controls <- lapply(1:25, function(i) {
    list(outcome_id = i + 10L, log_rr = sin(i) * .25, se_log_rr = .1 + i / 1000)
  })
  calibrate <- function(n) {
    minimum <- run_calibration_minimum(list(min_informative_negative_controls = n))
    compute_calibration(estimates, controls, minimum, full_precision = TRUE)
  }
  result <- calibrate(25)
  testthat::expect_identical(result$status, "completed")
  testthat::expect_identical(result$min_negative_controls, 25L)
  row <- result$calibrated_estimates[[1]]
  testthat::expect_true(row$calibrated && is.finite(row$calibrated_p))
  testthat::expect_true(row$cal_ci_lower < row$calibrated_hr && row$calibrated_hr < row$cal_ci_upper)
  testthat::expect_false(identical(row$calibrated_p, round(row$calibrated_p, 6)))
  controls[[25]]$se_log_rr <- 0
  short <- calibrate(25)
  testthat::expect_identical(short$informative_negative_controls, 24L)
  testthat::expect_identical(short$status, "insufficient_controls")
  testthat::expect_length(short$calibrated_estimates, 0)
  testthat::expect_identical(calibrate(24)$status, "completed")
})

testthat::test_that("S5 includes adjusted imbalances outside the 50 display rows at full precision", {
  balance <- data.frame(
    beforeMatchingStdDiff = 51:1 / 100,
    afterMatchingStdDiff = c(rep(.01, 50), -.10000005)
  )
  result <- run_outcome_diagnostics(7L, .7999999, .2999999, balance)
  wire <- plumber2::format_unboxed(digits = NA)(result)
  row <- jsonlite::fromJSON(wire)
  testthat::expect_gt(row$max_smd_after, .10)
  testthat::expect_lt(row$ps_auc, .80)
  testthat::expect_lt(row$equipoise, .30)
  testthat::expect_identical(row$outcome_id, 7L)
  for (missing in list(NULL, data.frame(other = 1), data.frame(stdDiffAfter = c(.01, NA)))) {
    testthat::expect_error(run_outcome_diagnostics(7L, .6, .7, missing), "Incomplete")
  }
})

testthat::test_that("the study handler preserves the execution, outcome diagnostics and control minimum", {
  # Synthetic populations and fits, real worker, calibration and HTTP formatter.
  handler <- suppressPackageStartupMessages(source("/app/api/estimation.R", local = TRUE)$value)
  worker <- run_estimation_pipeline
  env <- new.env(parent = environment(worker))
  mock <- function(...) NULL
  env$connect_with_retry <- env$safe_disconnect <- env$build_covariate_settings <- mock
  env$create_hades_connection <- mock
  env$coef <- function(model) sin(model) * .3
  env$confint <- function(model) env$coef(model) + c(-.196, .196)
  environment(worker) <- env
  env$source <- mock # Inject the worker below instead of reloading the connection helpers.
  env$run_estimation_pipeline <- worker
  environment(handler) <- env

  spec <- list(
    source = list(), model = list(type = "cox"), propensity_score = list(enabled = TRUE),
    cohorts = list(target_cohort_id = 1L, comparator_cohort_id = 2L, outcome_cohort_ids = c(3L, 4L)),
    negative_control_outcomes = 5:29,
    study_run = list(execution_ref = strrep("a", 64), min_informative_negative_controls = 25L)
  )
  router <- plumber2::api(host = "127.0.0.1", port = 18787L, default_async = "mirai")
  plumber2::api_post(router, "/analysis/estimation/run", handler,
                     serializers = list("application/json" = plumber2::format_unboxed()))
  request <- function(spec) {
    req <- fiery::fake_request(
      url = "http://127.0.0.1:18787/analysis/estimation/run", method = "post",
      headers = list("Content-Type" = "application/json", Accept = "application/json"),
      content = as.character(jsonlite::toJSON(spec, auto_unbox = TRUE))
    )
    res <- router$test_request(req)
    testthat::expect_equal(res$status, 200)
    wire <- if (is.raw(res$body)) rawToChar(res$body) else as.character(res$body)
    jsonlite::fromJSON(wire, simplifyVector = FALSE)
  }

  testthat::with_mocked_bindings({
    actual <- request(spec)
    testthat::expect_identical(actual$execution_ref, spec$study_run$execution_ref)
    testthat::expect_identical(actual$calibration$execution_ref, actual$execution_ref)
    testthat::expect_identical(actual$calibration$status, "completed")
    testthat::expect_length(actual$calibration$calibrated_estimates, 2)
    testthat::expect_length(actual$outcome_diagnostics, 2)
    testthat::expect_gt(actual$outcome_diagnostics[[2]]$max_smd_after, .10000001)
    testthat::expect_lt(actual$outcome_diagnostics[[1]]$ps_auc, .80)
    testthat::expect_null(actual$logs)
    testthat::expect_named(actual$estimates[[1]], "outcome_id")
    spec$study_run$min_informative_negative_controls <- 26L
    short <- request(spec)
    testthat::expect_identical(short$calibration$status, "insufficient_controls")
    testthat::expect_equal(short$calibration$informative_negative_controls, 25)
    testthat::expect_length(short$calibration$calibrated_estimates, 0)
  }, .package = "CohortMethod",
  getDbCohortMethodData = mock, createGetDbCohortMethodDataArgs = mock,
  createStudyPopulation = function(outcomeId, ...) {
    data.frame(treatment = rep(0:1, each = 10), outcomeCount = 1, oid = outcomeId)
  },
  createPs = function(population, ...) population,
  computePsAuc = function(data) .79999991,
  computeEquipoise = function(data) .300015,
  matchOnPs = function(population, ...) population,
  computeCovariateBalance = function(population, ...) {
    last <- if (population$oid[1] == 4) -.10000004 else .010001
    data.frame(afterMatchingStdDiff = c(rep(.05, 55), last))
  },
  fitOutcomeModel = function(population, ...) population$oid[1],
  computeMdrr = function(...) list(mdrr = 1.2))
})

testthat::test_that("synthetic Andromeda populations yield real balance, Cox fits and empirical calibration", {
  # A mock of computeCovariateBalance cannot detect the CohortMethod 6.0.2
  # and dbplyr 2.6.0 aggregation failure. Replace only database access here.
  withr::local_seed(12231)
  n <- 3000L
  p <- 64L
  x <- matrix(rbinom(n * p, 1, .24), nrow = n)
  treatment <- rbinom(n, 1, plogis(.4 * x[, 1] + .3 * x[, 2] - .2))
  nz <- which(x == 1, arr.ind = TRUE)
  ids <- seq_len(n)
  cohorts <- tibble::tibble(
    rowId = ids, treatment = treatment, personId = ids, personSeqId = ids,
    cohortStartDate = as.Date("2016-01-01"), daysFromObsStart = 500L,
    daysToCohortEnd = 365L, daysToObsEnd = 400L
  )
  outcomes <- do.call(rbind, lapply(3:29, function(i) {
    rows <- which(rbinom(n, 1, .10 + .01 * x[, 3]) == 1)
    tibble::tibble(rowId = rows, outcomeId = i, daysToEvent = sample.int(350, length(rows), replace = TRUE))
  }))
  data <- Andromeda::andromeda(
    cohorts = cohorts, outcomes = outcomes,
    covariates = tibble::tibble(rowId = nz[, 1], covariateId = nz[, 2] + 1000L, covariateValue = 1),
    covariateRef = tibble::tibble(
      covariateId = seq_len(p) + 1000L, covariateName = paste("Synthetic", seq_len(p)),
      analysisId = 1L, conceptId = seq_len(p) + 500L
    ),
    analysisRef = tibble::tibble(
      analysisId = 1L, analysisName = "Synthetic", domainId = "Condition",
      startDay = -365L, endDay = -1L, isBinary = "Y", missingMeansZero = "Y"
    )
  )
  attr(data, "metaData") <- list(targetId = 1L, comparatorId = 2L, outcomeIds = 3:29, populationSize = n)
  class(data) <- "CohortMethodData"
  attr(class(data), "package") <- "CohortMethod"
  withr::defer(close(data))

  spec <- list(
    source = list(cdm_schema = "synthetic", results_schema = "synthetic"),
    model = list(type = "cox"), propensity_score = list(enabled = TRUE, method = "matching"),
    cohorts = list(target_cohort_id = 1L, comparator_cohort_id = 2L, outcome_cohort_ids = 3:4),
    negative_control_outcomes = 5:29,
    study_run = list(execution_ref = strrep("b", 64), min_informative_negative_controls = 25L)
  )
  worker <- run_estimation_pipeline
  env <- new.env(parent = environment(worker))
  env$connect_with_retry <- env$safe_disconnect <- function(...) NULL
  environment(worker) <- env
  actual <- testthat::with_mocked_bindings(
    worker(spec, NULL, create_analysis_logger()),
    .package = "CohortMethod",
    getDbCohortMethodData = function(outcomeIds, ...) {
      testthat::expect_identical(outcomeIds, 3:29)
      data
    }
  )
  testthat::expect_length(actual$outcome_diagnostics, 2)
  for (outcome in actual$outcome_diagnostics) {
    testthat::expect_true(all(is.finite(c(outcome$ps_auc, outcome$equipoise, outcome$max_smd_after))))
    testthat::expect_gt(outcome$max_smd_after, 0)
  }
  testthat::expect_identical(actual$calibration$status, "completed")
  testthat::expect_equal(actual$calibration$informative_negative_controls, 25)
  testthat::expect_length(actual$calibration$calibrated_estimates, 2)
  for (estimate in actual$calibration$calibrated_estimates) {
    testthat::expect_true(estimate$calibrated && is.finite(estimate$calibrated_p))
  }
})
