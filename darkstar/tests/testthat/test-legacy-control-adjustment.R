# Synthetic populations only. No live source or connection is required.
# The synchronous endpoint keeps its own copy of the pipeline for requests
# outside a study run, so its controls need the same proof as the worker's.

testthat::test_that("the synchronous endpoint adjusts controls like the endpoint and refuses unsupported methods", {
  handler <- suppressPackageStartupMessages(source("/app/api/estimation.R", local = TRUE)$value)
  env <- new.env(parent = environment(handler))
  env$connect_with_retry <- env$safe_disconnect <- env$build_covariate_settings <-
    env$create_hades_connection <- function(...) NULL
  env$extract_ps_distribution <- env$extract_km_data <- env$extract_attrition <-
    env$extract_balance_summary <- function(...) list()
  env$coef <- function(model) .15
  env$confint <- function(model) c(-.05, .35)
  environment(handler) <- env
  seen <- new.env()
  spec <- list(
    source = list(), model = list(type = "cox"), negative_control_outcomes = 8:9,
    cohorts = list(target_cohort_id = 1L, comparator_cohort_id = 2L, outcome_cohort_ids = 3L)
  )
  call <- function(spec) {
    response <- new.env()
    list(body = handler(spec, response), status = response$status)
  }

  testthat::with_mocked_bindings({
    cases <- list(
      matching = list(caliper = .17, maxRatio = 2L),
      stratification = list(numberOfStrata = 7L)
    )
    for (method in names(cases)) {
      spec$propensity_score <- list(enabled = TRUE, method = method, matching = list(ratio = 2L, caliper = .17),
                                    stratification = list(numStrata = 7L))
      seen$fits <- list()
      actual <- call(spec)
      testthat::expect_null(actual$status)
      testthat::expect_identical(actual$body$status, "completed")
      testthat::expect_named(seen$fits, c("3", "8", "9"))
      for (id in c(3L, 8L, 9L)) {
        testthat::expect_equal(seen$fits[[as.character(id)]],
          list(scored = id, adjustment = method, args = cases[[method]], stratified = TRUE, data = TRUE))
      }
    }

    for (unsupported in c("iptw", "IPTW", "trimming")) {
      spec$propensity_score$method <- unsupported
      seen$fits <- list()
      refused <- call(spec)
      testthat::expect_identical(refused$status, 500L)
      testthat::expect_match(refused$body$message, "not implemented")
      testthat::expect_length(seen$fits, 0)
    }

    # Without a propensity score the endpoint is crude, and so are its controls.
    spec$propensity_score <- list(enabled = FALSE, method = "iptw")
    seen$fits <- list()
    crude <- call(spec)
    testthat::expect_identical(crude$body$status, "completed")
    for (id in c("3", "8", "9")) {
      testthat::expect_equal(seen$fits[[id]],
        list(scored = NULL, adjustment = NULL, args = NULL, stratified = FALSE, data = TRUE))
    }
  }, .package = "CohortMethod",
  getDbCohortMethodData = function(...) NULL, createGetDbCohortMethodDataArgs = function(...) NULL,
  createStudyPopulation = function(outcomeId, ...) {
    data.frame(treatment = rep(0:1, each = 10), outcomeCount = 1, oid = outcomeId)
  },
  createPs = function(population, ...) {
    attr(population, "scored") <- population$oid[1]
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
    # A stratified fit without cohortMethodData cannot condition on strata.
    seen$fits[[as.character(id)]] <- list(scored = attr(population, "scored"),
      adjustment = attr(population, "adjustment"), args = attr(population, "args"),
      stratified = fitOutcomeModelArgs$stratified, data = "cohortMethodData" %in% ...names())
    id
  },
  computeMdrr = function(...) list(mdrr = 1.2))
})
