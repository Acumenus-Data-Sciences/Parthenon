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
    design <- actual$calibration$control_design
    testthat::expect_identical(design$adjusted_control_ids, as.list(5:29))
    testthat::expect_identical(design$ps_method, "matching")
    testthat::expect_true(design$stratified)
    testthat::expect_length(actual$calibration$calibrated_estimates, 2)
    testthat::expect_length(actual$outcome_diagnostics, 2)
    testthat::expect_gt(actual$outcome_diagnostics[[2]]$max_smd_after, .10000001)
    testthat::expect_lt(actual$outcome_diagnostics[[1]]$ps_auc, .80)
    testthat::expect_null(actual$logs)
    testthat::expect_named(actual$estimates[[1]], "outcome_id")
    spec$study_run$min_informative_negative_controls <- 26L
    short <- request(spec)
    testthat::expect_identical(short$calibration$status, "insufficient_controls")
    testthat::expect_identical(short$calibration$control_design, design)
    testthat::expect_equal(short$calibration$informative_negative_controls, 25)
    testthat::expect_length(short$calibration$calibrated_estimates, 0)
  }, .package = "CohortMethod",
  getDbCohortMethodData = mock, createGetDbCohortMethodDataArgs = mock,
  createStudyPopulation = function(outcomeId, ...) {
    data.frame(treatment = rep(0:1, each = 10), outcomeCount = 1, oid = outcomeId)
  },
  createPs = function(population, ...) {
    attr(population, "metaData") <- list(psError = "OK")
    population
  },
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

testthat::test_that("controls use the outcome adjustment and conditioning in study runs and standalone analyses", {
  worker <- run_estimation_pipeline
  env <- new.env(parent = environment(worker))
  env$connect_with_retry <- env$safe_disconnect <- env$build_covariate_settings <- function(...) NULL
  env$extract_ps_distribution <- env$extract_km_data <- env$extract_attrition <-
    env$extract_balance_summary <- function(...) list()
  env$coef <- function(model) .15
  env$confint <- function(model) c(-.05, .35)
  environment(worker) <- env
  seen <- new.env()
  spec <- list(
    source = list(), model = list(type = "cox"), negative_control_outcomes = 8:9,
    cohorts = list(target_cohort_id = 1L, comparator_cohort_id = 2L, outcome_cohort_ids = 3L),
    study_run = list(execution_ref = strrep("e", 64), min_informative_negative_controls = 25L)
  )
  # Record what actually reaches fitOutcomeModel, independently of the metadata.
  testthat::with_mocked_bindings({
    for (method in c("matching", "stratification")) {
      spec$propensity_score <- list(enabled = TRUE, method = method, matching = list(ratio = 2L, caliper = .17),
                                    stratification = list(strata = 7L), trimming = .075)
      seen$fits <- list()
      actual <- worker(spec, NULL, create_analysis_logger())
      args <- switch(method, matching = list(caliper = .17, maxRatio = 2L),
                     stratification = list(numberOfStrata = 7L))
      testthat::expect_named(seen$fits, c("3", "8", "9"))
      for (id in c(3L, 8L, 9L)) {
        testthat::expect_equal(seen$fits[[as.character(id)]],
          list(scored = id, adjustment = method, args = args, stratified = TRUE))
      }
      testthat::expect_equal(actual$calibration$control_design, list(
        model_type = "cox", ps_method = method, ps_parameters = args,
        stratified = TRUE, adjusted_control_ids = list(8L, 9L)))
    }

    seen$fits <- list()
    spec$propensity_score$method <- "trimming"
    testthat::expect_error(worker(spec, NULL, create_analysis_logger()), "matching or stratification")
    spec$propensity_score$method <- "iptw"
    testthat::expect_error(worker(spec, NULL, create_analysis_logger()), "IPTW is not implemented")
    for (invalid in list(NULL, list("matching"), c("matching", "stratification"))) {
      spec$propensity_score["method"] <- list(invalid)
      testthat::expect_error(worker(spec, NULL, create_analysis_logger()), "matching or stratification")
    }
    testthat::expect_length(seen$fits, 0)

    # CohortMethod can return treatment assignment as the score when
    # fitting fails. Never allow a fallback score to reach a study fit.
    spec$propensity_score$method <- "matching"
    seen$failed_ps <- 3L
    testthat::expect_error(worker(spec, NULL, create_analysis_logger()), "propensity-score fit")
    seen$failed_ps <- 8L
    partial <- worker(spec, NULL, create_analysis_logger())
    testthat::expect_named(seen$fits, c("3", "9"))
    testthat::expect_identical(partial$calibration$control_design$adjusted_control_ids, list(9L))
    testthat::expect_length(partial$calibration$calibrated_estimates, 0)
    seen$failed_ps <- NULL

    # Standalone analyses: the same rule without the study-run evidence.
    spec$study_run <- NULL
    seen$fits <- list()
    for (unsupported in c("iptw", "IPTW", "trimming")) {
      spec$propensity_score$method <- unsupported
      testthat::expect_error(worker(spec, NULL, create_analysis_logger()), "not implemented")
    }
    testthat::expect_length(seen$fits, 0)
    for (method in c("matching", "stratification")) {
      spec$propensity_score$method <- method
      seen$fits <- list()
      legacy <- worker(spec, NULL, create_analysis_logger())
      args <- switch(method, matching = list(caliper = .17, maxRatio = 2L),
                     stratification = list(numberOfStrata = 5L))
      for (id in c(3L, 8L, 9L)) {
        testthat::expect_equal(seen$fits[[as.character(id)]],
          list(scored = id, adjustment = method, args = args, stratified = TRUE))
      }
      testthat::expect_null(legacy$calibration$control_design)
    }
    # Without a propensity score the endpoint is crude, and so are its controls.
    spec$propensity_score <- list(enabled = FALSE, method = "iptw")
    seen$fits <- list()
    worker(spec, NULL, create_analysis_logger())
    for (id in c("3", "8", "9")) {
      testthat::expect_equal(seen$fits[[id]], list(scored = NULL, adjustment = NULL, args = NULL, stratified = FALSE))
    }
  }, .package = "CohortMethod",
  getDbCohortMethodData = function(...) NULL, createGetDbCohortMethodDataArgs = function(...) NULL,
  createStudyPopulation = function(outcomeId, ...) {
    data.frame(treatment = rep(0:1, each = 10), outcomeCount = 1, oid = outcomeId)
  },
  createPs = function(population, ...) {
    attr(population, "scored") <- population$oid[1]
    failed <- identical(population$oid[1], seen$failed_ps)
    attr(population, "metaData") <- list(psError = if (failed) "FAILED" else "OK")
    if (failed) population$propensityScore <- population$treatment
    population
  },
  computePsAuc = function(data) .7, computeEquipoise = function(data) .5,
  matchOnPs = function(population, matchOnPsArgs) {
    attr(population, "adjustment") <- "matching"
    attr(population, "args") <- list(caliper = matchOnPsArgs$caliper, maxRatio = matchOnPsArgs$maxRatio)
    population
  },
  stratifyByPs = function(population, stratifyByPsArgs) {
    attr(population, "adjustment") <- "stratification"
    attr(population, "args") <- list(numberOfStrata = stratifyByPsArgs$numberOfStrata)
    population
  },
  computeCovariateBalance = function(...) data.frame(afterMatchingStdDiff = .02),
  fitOutcomeModel = function(population, fitOutcomeModelArgs, ...) {
    id <- population$oid[1]
    seen$fits[[as.character(id)]] <- list(scored = attr(population, "scored"),
      adjustment = attr(population, "adjustment"), args = attr(population, "args"),
      stratified = fitOutcomeModelArgs$stratified)
    id
  },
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
  # Keep the original seeded panel and add five controls. The minimum is
  # 25 informative fits. A non-converging fit cannot count toward it.
  outcomes <- do.call(rbind, lapply(3:34, function(i) {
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
  attr(data, "metaData") <- list(targetId = 1L, comparatorId = 2L, outcomeIds = 3:34, populationSize = n)
  class(data) <- "CohortMethodData"
  attr(class(data), "package") <- "CohortMethod"
  withr::defer(close(data))

  spec <- list(
    source = list(cdm_schema = "synthetic", results_schema = "synthetic"),
    model = list(type = "cox"), propensity_score = list(enabled = TRUE, method = "matching"),
    cohorts = list(target_cohort_id = 1L, comparator_cohort_id = 2L, outcome_cohort_ids = 3:4),
    negative_control_outcomes = 5:34,
    study_run = list(execution_ref = strrep("b", 64), min_informative_negative_controls = 25L)
  )
  worker <- run_estimation_pipeline
  env <- new.env(parent = environment(worker))
  env$connect_with_retry <- env$safe_disconnect <- function(...) NULL
  environment(worker) <- env
  nonconvergent <- 0L
  actual <- testthat::with_mocked_bindings(
    withCallingHandlers(worker(spec, NULL, create_analysis_logger()), warning = function(w) {
      if (identical(conditionMessage(w), "BLR convergence criterion failed; coefficient may be infinite")) {
        nonconvergent <<- nonconvergent + 1L
        invokeRestart("muffleWarning")
      }
    }),
    .package = "CohortMethod",
    getDbCohortMethodData = function(outcomeIds, ...) {
      testthat::expect_identical(outcomeIds, 3:34)
      data
    }
  )
  testthat::expect_length(actual$outcome_diagnostics, 2)
  for (outcome in actual$outcome_diagnostics) {
    testthat::expect_true(all(is.finite(c(outcome$ps_auc, outcome$equipoise, outcome$max_smd_after))))
    testthat::expect_gt(outcome$max_smd_after, 0)
  }
  testthat::expect_identical(actual$calibration$status, "completed")
  testthat::expect_identical(actual$calibration$control_design$adjusted_control_ids, as.list(5:34))
  testthat::expect_true(actual$calibration$control_design$stratified)
  informative <- vapply(actual$negative_controls, function(x) {
    is.finite(x$log_rr) && is.finite(x$se_log_rr) && x$se_log_rr > 0
  }, logical(1))
  testthat::expect_length(informative, 30)
  testthat::expect_equal(sum(!informative), nonconvergent)
  testthat::expect_equal(actual$calibration$min_negative_controls, 25)
  testthat::expect_equal(actual$calibration$informative_negative_controls, sum(informative))
  short <- compute_calibration(list(), actual$negative_controls[1:25], 25L, full_precision = TRUE)
  testthat::expect_equal(short$informative_negative_controls, 24)
  testthat::expect_identical(short$status, "insufficient_controls")
  testthat::expect_length(short$calibrated_estimates, 0)
  testthat::expect_length(actual$calibration$calibrated_estimates, 2)
  for (estimate in actual$calibration$calibrated_estimates) {
    testthat::expect_true(estimate$calibrated && is.finite(estimate$calibrated_p))
  }
})
