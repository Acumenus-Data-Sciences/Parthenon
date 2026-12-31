# ──────────────────────────────────────────────────────────────────
# Extracted estimation pipeline for callr background execution.
# Called by: r-runtime/api/jobs.R estimation worker function
# Returns: the same result structure as POST /analysis/estimation/run
#
# NOTE: Does NOT use safe_execute() — errors propagate to callr
# and are caught by get_job_status() in async_jobs.R.
# ──────────────────────────────────────────────────────────────────

library(CohortMethod)
library(FeatureExtraction)
library(DatabaseConnector)
source("/app/R/connection.R")
source("/app/R/covariates.R")
source("/app/R/progress.R")
source("/app/R/results.R")
# Async worker must source calibration.R itself — jobs.R worker_func does not,
# so without this compute_calibration() is undefined and the async path returns
# calibration = null even when negative controls are present.
source("/app/R/calibration.R")

# The display summary ranks 50 rows by *before* imbalance. It cannot supply
# the full adjusted maximum. Never substitute zero for a missing column.
run_outcome_diagnostics <- function(oid, auc, equipoise, balance) {
    df <- as.data.frame(balance)
    smd <- df$afterMatchingStdDiff %||% df$stdDiffAfter
    if (!is.numeric(smd) || !length(smd) || any(!is.finite(smd))) {
      stop("Incomplete adjusted balance for study outcome")
    }
    list(outcome_id = oid, ps_auc = unname(auc), equipoise = unname(equipoise),
         max_smd_after = max(abs(smd)))
}

run_estimation_pipeline <- function(spec, connectionDetails, logger) {
    study <- spec$study_run
    reserved <- !is.null(study)
    minimum <- run_calibration_minimum(study)
    diagnostics <- list()
    value <- function(x, digits) if (reserved) unname(x) else round(x, digits)
    ps_spec <- spec$propensity_score %||% spec$propensityScore %||% list()
    ps_enabled <- isTRUE(ps_spec$enabled)
    if (reserved) {
      # Only an omitted method selects the designer's default.
      method <- if ("method" %in% names(ps_spec)) ps_spec[["method"]] else "matching"
      ps_method <- if (is.character(method) && length(method) == 1L) tolower(method) else ""
      if (identical(ps_method, "iptw")) stop("IPTW is not implemented for study runs")
      if (!ps_enabled || !ps_method %in% c("matching", "stratification")) {
        stop("Study runs require propensity-score matching or stratification")
      }
    } else {
      ps_method <- tolower(ps_spec$method %||% "matching")
    }

    # ── Step 1: Establish database connection ──────────────────
    logger$info("Connecting to CDM database")
    connection <- connect_with_retry(connectionDetails)
    on.exit(safe_disconnect(connection), add = TRUE)

    cdmSchema     <- spec$source$cdm_schema
    vocabSchema   <- spec$source$vocab_schema   %||% cdmSchema
    resultsSchema <- spec$source$results_schema
    cohortTable   <- spec$source$cohort_table    %||% paste0(resultsSchema, ".cohort")

    targetId     <- as.integer(spec$cohorts$target_cohort_id)
    comparatorId <- as.integer(spec$cohorts$comparator_cohort_id)
    outcomeIds   <- as.integer(spec$cohorts$outcome_cohort_ids)
    outcomeNames <- spec$cohorts$outcome_names %||% list()

    # Negative-control outcomes must be extracted into cmData alongside the
    # primary outcomes. Otherwise createStudyPopulation(outcomeId = nc_id) below
    # returns an empty population and the Cox fit throws "non-numeric argument
    # to mathematical function". The primary-outcome loop still iterates the
    # original `outcomeIds`; only the data extraction sees the union.
    ncOutcomeIds      <- as.integer(spec$negative_control_outcomes %||% spec$negativeControlOutcomes %||% list())
    extractOutcomeIds <- unique(c(outcomeIds, ncOutcomeIds))

    logger$info(sprintf("CDM=%s, Vocab=%s, Results=%s", cdmSchema, vocabSchema, resultsSchema))

    # ── Step 2: Build covariate settings ──────────────────────
    logger$info("Building covariate settings")
    covariateSettings <- build_covariate_settings(spec$covariate_settings)

    # ── Step 3: Extract cohort method data (CohortMethod v6 API) ──
    logger$info("Extracting CohortMethod data from database")
    dataArgs <- CohortMethod::createGetDbCohortMethodDataArgs(
      covariateSettings = covariateSettings
    )
    cmData <- CohortMethod::getDbCohortMethodData(
      connectionDetails        = connectionDetails,
      cdmDatabaseSchema        = cdmSchema,
      targetId                 = targetId,
      comparatorId             = comparatorId,
      outcomeIds               = extractOutcomeIds,
      exposureDatabaseSchema   = resultsSchema,
      exposureTable            = "cohort",
      outcomeDatabaseSchema    = resultsSchema,
      outcomeTable             = "cohort",
      getDbCohortMethodDataArgs = dataArgs
    )
    logger$info("Data extraction complete")

    # ── Step 4: Loop over outcomes ────────────────────────────
    model_type   <- tolower(spec$model$type %||% "cox")
    tar_start    <- as.integer(spec$model$time_at_risk_start %||% spec$model$timeAtRiskStart %||% 1)
    tar_end      <- as.integer(spec$model$time_at_risk_end   %||% spec$model$timeAtRiskEnd   %||% 9999)
    end_anchor   <- spec$model$end_anchor %||% spec$model$endAnchor %||% "cohort end"

    # Prior-outcome exclusions can change the population. Refit each
    # endpoint and control with the same propensity-score design.
    is_stratified <- ps_enabled && ps_method %in% c("matching", "stratification")
    # Only the legacy worker has the historical trim-only fallback.
    adjustment <- if (!ps_enabled) "none" else if (is_stratified) ps_method else "trimming"
    ps_parameters <- switch(adjustment,
      matching = list(caliper = as.numeric(ps_spec$matching$caliper %||% 0.2),
                      maxRatio = as.integer(ps_spec$matching$ratio %||% 1)),
      stratification = list(numberOfStrata = as.integer(ps_spec$stratification$num_strata %||%
        ps_spec$stratification$numStrata %||% (if (reserved) ps_spec$stratification$strata) %||% 5)),
      trimming = list(trimFraction = as.numeric(ps_spec$trimming %||% 0.05)),
      list()
    )
    fit_ps <- function(population) {
      # Cyclops drops covariates highly correlated with treatment. Balance
      # diagnostics still have to establish comparability for the study.
      psArgs <- CohortMethod::createCreatePsArgs(
        maxCohortSizeForFitting = 250000, errorOnHighCorrelation = FALSE, stopOnError = FALSE
      )
      ps <- CohortMethod::createPs(cohortMethodData = cmData, population = population, createPsArgs = psArgs)
      # On failure CohortMethod can substitute treatment for the score.
      # That population cannot establish adjustment for a study run.
      if (reserved && !identical(attr(ps, "metaData")$psError, "OK")) {
        stop("Study run requires a successful propensity-score fit")
      }
      ps
    }
    adjust_ps <- function(ps) {
      switch(adjustment,
        matching = CohortMethod::matchOnPs(population = ps,
          matchOnPsArgs = do.call(CohortMethod::createMatchOnPsArgs, ps_parameters)),
        stratification = CohortMethod::stratifyByPs(population = ps,
          stratifyByPsArgs = do.call(CohortMethod::createStratifyByPsArgs, ps_parameters)),
        trimming = CohortMethod::trimByPs(population = ps,
          trimByPsArgs = do.call(CohortMethod::createTrimByPsArgs, ps_parameters)),
        stop("Missing propensity-score adjustment")
      )
    }
    fit_outcome <- function(population) {
      fitArgs <- CohortMethod::createFitOutcomeModelArgs(modelType = model_type, stratified = is_stratified)
      CohortMethod::fitOutcomeModel(population = population, cohortMethodData = cmData, fitOutcomeModelArgs = fitArgs)
    }

    estimates_list <- list()
    balance_all    <- NULL
    km_data        <- NULL
    attrition_data <- list()
    ps_dist_data   <- NULL
    ps_auc         <- NA_real_
    equipoise_val  <- NA_real_
    mdrr_map       <- list()

    for (oid in outcomeIds) {
      logger$info(sprintf("Processing outcome %d", oid))

      # ── Study population (CohortMethod v6 API) ─────────────
      popArgs <- CohortMethod::createCreateStudyPopulationArgs(
        removeSubjectsWithPriorOutcome = TRUE,
        riskWindowStart  = tar_start,
        startAnchor      = "cohort start",
        riskWindowEnd    = tar_end,
        endAnchor        = end_anchor,
        minDaysAtRisk    = 1
      )
      studyPop <- CohortMethod::createStudyPopulation(
        cohortMethodData = cmData,
        population       = NULL,
        outcomeId        = oid,
        createStudyPopulationArgs = popArgs
      )

      pop_df <- as.data.frame(studyPop)
      n_target     <- sum(pop_df$treatment == 1)
      n_comparator <- sum(pop_df$treatment == 0)

      if (n_target < 10 || n_comparator < 10) {
        logger$warn(sprintf("Outcome %d: insufficient subjects (target=%d, comparator=%d)", oid, n_target, n_comparator))
        estimates_list[[length(estimates_list) + 1]] <- list(
          outcome_id       = oid,
          outcome_name     = outcomeNames[[as.character(oid)]] %||% sprintf("Outcome %d", oid),
          hazard_ratio     = NA,
          ci_95_lower      = NA,
          ci_95_upper      = NA,
          p_value          = NA,
          target_outcomes  = as.integer(sum(pop_df$outcomeCount[pop_df$treatment == 1] > 0)),
          comparator_outcomes = as.integer(sum(pop_df$outcomeCount[pop_df$treatment == 0] > 0)),
          log_hr           = NA,
          se_log_hr        = NA,
          warning          = "Insufficient subjects"
        )
        next
      }

      # ── Propensity score ──────────────────────────────────
      adjusted_pop <- studyPop
      if (ps_enabled) {
        logger$info(sprintf("Fitting propensity score model (method=%s)", ps_method))
        ps <- fit_ps(studyPop)

        # Study populations may differ by outcome.
        if (reserved || is.na(ps_auc)) {
          ps_auc <- tryCatch(CohortMethod::computePsAuc(ps), error = function(e) NA_real_)
          equipoise_val <- tryCatch(CohortMethod::computeEquipoise(ps), error = function(e) NA_real_)
          if (!reserved) ps_dist_data <- extract_ps_distribution(ps)
        }

        adjusted_pop <- adjust_ps(ps)

        if (reserved || is.null(balance_all)) {
          logger$info("Computing covariate balance")
          balance_all <- tryCatch(
            CohortMethod::computeCovariateBalance(
              population       = adjusted_pop,
              cohortMethodData = cmData
            ),
            error = function(e) { logger$warn(paste("Balance failed:", e$message)); NULL }
          )
          if (reserved) {
            diagnostics[[length(diagnostics) + 1]] <- run_outcome_diagnostics(
              oid, ps_auc, equipoise_val, balance_all)
          }
        }
      }

      # ── KM data (first outcome only) ─────────────────────
      if (!reserved && is.null(km_data)) {
        km_data <- extract_km_data(adjusted_pop)
      }

      # ── Attrition ─────────────────────────────────────────
      if (!reserved && length(attrition_data) == 0) {
        attrition_data <- extract_attrition(adjusted_pop)
      }

      # ── Outcome model ─────────────────────────────────────
      logger$info(sprintf("Fitting %s outcome model for outcome %d", model_type, oid))
      outcomeModel <- fit_outcome(adjusted_pop)

      # Extract effect estimate
      log_rr   <- tryCatch(coef(outcomeModel), error = function(e) NA_real_)
      ci       <- tryCatch(confint(outcomeModel), error = function(e) c(NA_real_, NA_real_))
      hr       <- exp(log_rr)
      ci_lower <- exp(ci[1])
      ci_upper <- exp(ci[2])

      # p-value: derive SE from the confidence interval on the log scale
      se_log_rr <- tryCatch({
        log_ci_lower <- log(ci_lower)
        log_ci_upper <- log(ci_upper)
        if (!is.na(log_ci_lower) && !is.na(log_ci_upper) && is.finite(log_ci_lower) && is.finite(log_ci_upper)) {
          (log_ci_upper - log_ci_lower) / (2 * 1.96)
        } else NA_real_
      }, error = function(e) NA_real_)
      p_val <- tryCatch({
        if (!is.na(log_rr) && !is.na(se_log_rr) && se_log_rr > 0) {
          2 * pnorm(-abs(log_rr / se_log_rr))
        } else NA_real_
      }, error = function(e) NA_real_)

      # Event counts
      adj_df <- as.data.frame(adjusted_pop)
      target_events <- sum(adj_df$outcomeCount[adj_df$treatment == 1] > 0)
      comp_events   <- sum(adj_df$outcomeCount[adj_df$treatment == 0] > 0)

      outcome_name <- outcomeNames[[as.character(oid)]] %||% sprintf("Outcome %d", oid)
      estimates_list[[length(estimates_list) + 1]] <- list(
        outcome_id        = oid,
        outcome_name      = outcome_name,
        hazard_ratio      = round(hr, 4),
        ci_95_lower       = round(ci_lower, 4),
        ci_95_upper       = round(ci_upper, 4),
        p_value           = round(p_val, 6),
        target_outcomes   = as.integer(target_events),
        comparator_outcomes = as.integer(comp_events),
        log_hr            = value(log_rr, 4),
        se_log_hr         = value(se_log_rr %||% NA_real_, 4)
      )

      # MDRR
      mdrr_val <- tryCatch(
        CohortMethod::computeMdrr(adjusted_pop, modelType = model_type)$mdrr,
        error = function(e) NA_real_
      )
      mdrr_map[[as.character(oid)]] <- round(mdrr_val, 4)

      if (!reserved) {
        logger$info(sprintf("Outcome %d: HR=%.3f [%.3f, %.3f] p=%.4f", oid, hr, ci_lower, ci_upper, p_val))
      }
    }

    # ── Negative control calibration (if provided) ──────────
    nc_outcomes   <- spec$negative_control_outcomes %||% spec$negativeControlOutcomes %||% list()
    nc_data       <- NULL
    adjusted_controls <- integer()
    if (length(nc_outcomes) > 0) {
      logger$info(sprintf("Running %d negative control outcomes for calibration", length(nc_outcomes)))
      nc_estimates <- list()
      for (nc_id in as.integer(nc_outcomes)) {
        tryCatch({
          nc_popArgs <- CohortMethod::createCreateStudyPopulationArgs(
            removeSubjectsWithPriorOutcome = TRUE,
            riskWindowStart  = tar_start,
            startAnchor      = "cohort start",
            riskWindowEnd    = tar_end,
            endAnchor        = end_anchor,
            minDaysAtRisk    = 1
          )
          nc_pop <- CohortMethod::createStudyPopulation(
            cohortMethodData = cmData,
            outcomeId        = nc_id,
            createStudyPopulationArgs = nc_popArgs
          )
          if (reserved) {
            nc_pop <- adjust_ps(fit_ps(nc_pop))
            nc_model <- fit_outcome(nc_pop)
            adjusted_controls <- c(adjusted_controls, nc_id)
          } else {
            # Preserve standalone calibration for existing analyses.
            nc_fitArgs <- CohortMethod::createFitOutcomeModelArgs(modelType = model_type, stratified = FALSE)
            nc_model <- CohortMethod::fitOutcomeModel(population = nc_pop, fitOutcomeModelArgs = nc_fitArgs)
          }

          nc_lr <- tryCatch(coef(nc_model), error = function(e) NA_real_)
          # Derive the SE from the log-scale CI exactly as the primary-outcome
          # loop does. summary(model)$seLogRr is not populated by CohortMethod's
          # outcome model, which left every NC with a null SE and made empirical
          # calibration impossible. confint() returns log-scale bounds; a
          # diverged fit (complete separation) yields non-finite bounds -> NA SE,
          # so degenerate controls are naturally dropped as uninformative.
          nc_ci <- tryCatch(confint(nc_model), error = function(e) c(NA_real_, NA_real_))
          nc_se <- tryCatch({
            if (length(nc_ci) >= 2 && all(is.finite(nc_ci[1:2]))) {
              (nc_ci[2] - nc_ci[1]) / (2 * 1.96)
            } else NA_real_
          }, error = function(e) NA_real_)
          nc_estimates[[length(nc_estimates) + 1]] <- list(
            outcome_id = nc_id,
            log_rr     = value(nc_lr, 4),
            se_log_rr  = value(nc_se %||% NA_real_, 4)
          )
        }, error = function(e) {
          logger$warn(sprintf("NC outcome %d failed: %s", nc_id, e$message))
        })
      }
      nc_data <- list(estimates = nc_estimates)
    }

    # ── Empirical calibration (ADR-0020 Phase 2) ────────────
    # Mirror the sync estimation.R path: fold calibration into the result so the
    # gate ledger (S6) can read informative_negative_controls + calibrated
    # estimates. Best-effort — a calibration failure must not fail the run.
    calibration_data <- NULL
    if (reserved || length(nc_data$estimates) > 0) {
      calibration_data <- tryCatch(
        compute_calibration(estimates_list, nc_data$estimates, minimum, full_precision = reserved),
        error = function(e) {
          logger$warn(paste("Calibration failed:", e$message))
          NULL
        }
      )
    }

    if (reserved) {
      # Bind both artifacts to the dispatched item. A calibration error leaves
      # diagnostic evidence intact, but cannot authorize S6.
      if (!is.null(calibration_data)) {
        calibration_data$execution_ref <- study$execution_ref
        calibration_data$control_design <- list(
          model_type = model_type, ps_method = adjustment, ps_parameters = ps_parameters,
          stratified = is_stratified, adjusted_control_ids = as.list(sort(adjusted_controls))
        )
      }
      return(list(status = "completed", execution_ref = study$execution_ref,
                  outcome_diagnostics = diagnostics,
                  estimates = lapply(estimates_list, function(x) list(outcome_id = x$outcome_id)),
                  negative_controls = nc_data$estimates %||% list(),
                  calibration = calibration_data))
    }

    # ── Compile balance summary ─────────────────────────────
    balance_summary <- extract_balance_summary(balance_all, n = 50)

    # Compute aggregate SMD stats
    mean_smd_before <- NA_real_
    mean_smd_after  <- NA_real_
    max_smd_before  <- NA_real_
    max_smd_after   <- NA_real_
    if (length(balance_summary) > 0) {
      smds_before <- sapply(balance_summary, function(x) abs(x$smd_before))
      smds_after  <- sapply(balance_summary, function(x) abs(x$smd_after))
      mean_smd_before <- round(mean(smds_before, na.rm = TRUE), 4)
      mean_smd_after  <- round(mean(smds_after,  na.rm = TRUE), 4)
      max_smd_before  <- round(max(smds_before,  na.rm = TRUE), 4)
      max_smd_after   <- round(max(smds_after,   na.rm = TRUE), 4)
    }

    # ── Summary counts ──────────────────────────────────────
    summaryPopArgs <- CohortMethod::createCreateStudyPopulationArgs(
      removeSubjectsWithPriorOutcome = TRUE,
      riskWindowStart  = tar_start,
      startAnchor      = "cohort start",
      riskWindowEnd    = tar_end,
      endAnchor        = end_anchor,
      minDaysAtRisk    = 1
    )
    all_pop <- as.data.frame(CohortMethod::createStudyPopulation(
      cohortMethodData = cmData,
      outcomeId        = outcomeIds[1],
      createStudyPopulationArgs = summaryPopArgs
    ))

    # Build outcome_counts map keyed by display name for frontend summary cards
    outcome_counts <- list()
    for (est in estimates_list) {
      outcome_key <- est$outcome_name %||% as.character(est$outcome_id)
      prior_count <- outcome_counts[[outcome_key]] %||% 0L
      target_count <- est$target_outcomes %||% 0L
      comparator_count <- est$comparator_outcomes %||% 0L
      outcome_counts[[outcome_key]] <- as.integer(prior_count + target_count + comparator_count)
    }

    logger$info("Estimation pipeline complete", list(
      elapsed_seconds = logger$elapsed(),
      outcomes_processed = length(estimates_list)
    ))

    # ── Return result ───────────────────────────────────────
    list(
      status  = "completed",
      summary = list(
        target_count     = as.integer(sum(all_pop$treatment == 1)),
        comparator_count = as.integer(sum(all_pop$treatment == 0)),
        outcome_counts   = outcome_counts
      ),
      estimates = estimates_list,
      propensity_score = list(
        auc             = round(ps_auc, 4),
        equipoise       = round(equipoise_val, 4),
        mean_smd_before = mean_smd_before,
        mean_smd_after  = mean_smd_after,
        max_smd_before  = max_smd_before,
        max_smd_after   = max_smd_after,
        distribution    = ps_dist_data
      ),
      covariate_balance  = balance_summary,
      kaplan_meier       = km_data,
      attrition          = attrition_data,
      mdrr               = mdrr_map,
      negative_controls  = nc_data,
      calibration        = calibration_data,
      logs               = logger$entries(),
      elapsed_seconds    = logger$elapsed()
    )
}
