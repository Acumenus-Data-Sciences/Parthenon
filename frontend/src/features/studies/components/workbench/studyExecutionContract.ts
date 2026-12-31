import type { StudyAnalysisEntry, StudyDesignAsset, StudyDesignLockReadiness, StudyDesignVersion, StudySite } from "../../types/study";
import { arrayValue, draftPayloadRecord, isRecord, objectAt, textAt, textValue } from "./studyDesignWorkbenchHelpers";

export const CONTRACT_FIELD = "normalized_spec_json.validation_plan.execution_contract";

// React Query can retain a previously green response during a refetch or
// after a network failure. Neither can authorize the lock button.
export function currentReadiness(query: {
  data?: StudyDesignLockReadiness;
  isStale?: boolean;
  isError?: boolean;
  isFetching?: boolean;
  isPaused?: boolean;
  isPlaceholderData?: boolean;
}) {
  return query.isStale || query.isError || query.isFetching || query.isPaused || query.isPlaceholderData
    ? null : query.data ?? null;
}

export interface Hypothesis {
  contrast: { key: string; study_analysis_id: number };
  outcome: { key: string; cohort_definition_id: number };
  analysis: string;
  comparison: string;
  label: string;
}

export interface ReviewDraft {
  versionId: number;
  updatedAt: string;
  primaryContrast: string;
  primaryOutcome: string;
  siteMode: "single_source" | "federated" | "";
  siteIds: number[];
  auc: string;
  smd: string;
  equipoise: string;
  controls: string;
  s5Reason: string;
  s6Reason: string;
  reviewed: boolean;
}

function estimation(type: unknown): boolean {
  return type === "estimation" || type === "App\\Models\\App\\EstimationAnalysis";
}

export function estimationAssets(assets: StudyDesignAsset[]): StudyDesignAsset[] {
  return assets.filter((asset) =>
    ["analysis_plan", "imported_study_analysis"].includes(asset.asset_type) &&
    (estimation(asset.materialized_type) || estimation(draftPayloadRecord(asset).analysis_type)),
  );
}

export function verifiedEstimation(asset: StudyDesignAsset): boolean {
  return asset.verification_status === "verified" && ["accepted", "materialized"].includes(asset.status)
    && id(asset.materialized_id);
}

export function hasEstimationPlan(version: StudyDesignVersion): boolean {
  return arrayValue(version.normalized_spec_json?.analysis_plan)
    .some((entry) => isRecord(entry) && estimation(entry.analysis_type));
}

function id(value: unknown): value is number {
  return typeof value === "number" && Number.isSafeInteger(value) && value > 0;
}

// Preserve names chosen by other clients. Never resolve a duplicated key or
// a missing mapping by position. New names depend on immutable record IDs.
function stableKey(entries: unknown, field: string, value: number, prefix: string): string {
  const rows = arrayValue(entries).filter(isRecord);
  const matches = rows.filter((row) => row[field] === value);
  const key = matches[0]?.key;
  const names = rows.map((row) => textAt(row, "key").toLowerCase());
  if (matches.length === 1 && typeof key === "string" && /^[A-Za-z][A-Za-z0-9_-]{0,127}$/.test(key)
    && names.filter((name) => name === key.toLowerCase()).length === 1) return key;
  // An existing custom key may occupy the generated name of a newly added
  // hypothesis. Reserve it even if the old record is no longer in the design.
  const base = prefix + "_" + value;
  let candidate = base;
  for (let suffix = 1; names.includes(candidate); suffix++) candidate = base + "_" + suffix;
  return candidate;
}

export function hypotheses(
  assets: StudyDesignAsset[],
  analyses: StudyAnalysisEntry[],
  saved: Record<string, unknown>,
): Hypothesis[] {
  const names = new Map<number, string>();
  for (const asset of assets) {
    if (!["imported_study_cohort", "cohort_draft"].includes(asset.asset_type) || !id(asset.materialized_id)) continue;
    const payload = draftPayloadRecord(asset);
    const label = textValue(payload.label) ?? textValue(payload.title) ?? textValue(payload.cohort_definition_name);
    if (label) names.set(asset.materialized_id, label);
  }
  const cohort = (value: number) => [names.get(value), "#" + value].filter(Boolean).join(" ");
  const pairs: Hypothesis[] = [];
  const seen = new Set<number>();
  for (const asset of estimationAssets(assets)) {
    if (!verifiedEstimation(asset)) return [];
    const payload = draftPayloadRecord(asset);
    const byLink = asset.materialized_type === "App\\Models\\App\\StudyAnalysis";
    if (!byLink && !estimation(asset.materialized_type)) return [];
    const linkId = byLink ? asset.materialized_id : payload.study_analysis_id;
    const analysisId = byLink ? payload.analysis_id : asset.materialized_id;
    const matches = analyses.filter((link) => estimation(link.analysis_type) &&
      (linkId == null || link.id === linkId) && link.analysis_id === analysisId);
    const link = matches[0];
    if (matches.length !== 1 || !link || !id(link.id) || seen.has(link.id) || (byLink && !id(linkId))) return [];
    seen.add(link.id);
    const design = link.analysis?.design_json ?? payload.design_json;
    if (!isRecord(design)) return [];
    const { targetCohortId: target, comparatorCohortId: comparator, outcomeCohortIds } = design;
    const outcomes = arrayValue(outcomeCohortIds);
    if (!id(target) || !id(comparator) || target === comparator || !outcomes.length ||
      new Set(outcomes).size !== outcomes.length || !outcomes.every(id)) return [];

    const key = stableKey(saved.contrasts, "study_analysis_id", link.id, "contrast");
    for (const outcome of outcomes) {
      pairs.push({
        contrast: { key, study_analysis_id: link.id },
        outcome: { key: stableKey(saved.outcomes, "cohort_definition_id", outcome, "outcome"), cohort_definition_id: outcome },
        analysis: (link.analysis?.name ?? textAt(payload, "title")) + " #" + link.id,
        comparison: cohort(target) + " → " + cohort(comparator),
        label: cohort(outcome),
      });
    }
  }
  return pairs;
}

export function initialReview(version: StudyDesignVersion, saved: Record<string, unknown>): ReviewDraft {
  const s5 = objectAt(saved, "s5");
  const s6 = objectAt(saved, "s6");
  const reviewed = saved.primaries_reviewed === true;
  return {
    versionId: version.id, updatedAt: version.updated_at,
    primaryContrast: reviewed ? textAt(saved, "primary_contrast_key") : "",
    primaryOutcome: reviewed ? textAt(saved, "primary_outcome_key") : "",
    siteMode: saved.site_mode === "federated" || saved.site_mode === "single_source" ? saved.site_mode : "",
    siteIds: arrayValue(saved.required_site_ids).filter(id),
    auc: String(s5.max_ps_auc ?? 0.80), smd: String(s5.max_smd_after ?? 0.10),
    equipoise: String(s5.min_equipoise ?? 0.30), controls: String(s6.min_informative_negative_controls ?? 25),
    s5Reason: textAt(s5, "rationale"), s6Reason: textAt(s6, "rationale"), reviewed,
  };
}

export function isPrimary(pair: Hypothesis, review: ReviewDraft): boolean {
  return pair.contrast.key === review.primaryContrast && pair.outcome.key === review.primaryOutcome;
}

export function availableSite(site: StudySite): boolean {
  return !["withdrawn", "declined"].includes(site.status);
}

export function validateReview(draft: ReviewDraft, pairs: Hypothesis[], sites: StudySite[]) {
  const auc = Number(draft.auc);
  const smd = Number(draft.smd);
  const equipoise = Number(draft.equipoise);
  const controls = Number(draft.controls);
  const needsS5 = auc !== 0.8 || smd !== 0.1 || equipoise !== 0.3;
  const needsS6 = controls !== 25;
  const reason = (value: string, required: boolean) => (!required && !value.trim()) || [...value.trim()].length >= 10;
  const invalid = {
    auc: !(auc > 0 && auc < 0.9),
    smd: !(smd > 0 && smd < 0.25),
    equipoise: !(equipoise >= 0.1 && equipoise <= 1),
    controls: !Number.isSafeInteger(controls) || controls < 1,
    s5Reason: !reason(draft.s5Reason, needsS5),
    s6Reason: !reason(draft.s6Reason, needsS6),
    primary: pairs.filter((pair) => isPrimary(pair, draft)).length !== 1,
    sites: draft.siteMode === "" || (draft.siteMode === "federated" && (
      !draft.siteIds.length || new Set(draft.siteIds).size !== draft.siteIds.length ||
      draft.siteIds.some((siteId) => !sites.some((site) => site.id === siteId && availableSite(site)))
    )),
  };
  return { invalid, needsS5, needsS6, complete: !Object.values(invalid).some(Boolean) };
}

export function withExecutionContract(version: StudyDesignVersion, draft: ReviewDraft, pairs: Hypothesis[]) {
  const spec = version.normalized_spec_json ?? {};
  const contrasts = new Map(pairs.map(({ contrast }) => [contrast.study_analysis_id, contrast]));
  const outcomes = new Map(pairs.map(({ outcome }) => [outcome.cohort_definition_id, outcome]));
  const rationale = (value: string) => value.trim() ? { rationale: value.trim() } : {};
  return {
    ...spec,
    validation_plan: {
      ...objectAt(spec, "validation_plan"),
      execution_contract: {
        version: 1, primaries_reviewed: draft.reviewed,
        primary_contrast_key: draft.primaryContrast, primary_outcome_key: draft.primaryOutcome,
        contrasts: [...contrasts.values()], outcomes: [...outcomes.values()],
        secondary_hypotheses: pairs.filter((pair) => !isPrimary(pair, draft))
          .map(({ contrast, outcome }) => ({ contrast_key: contrast.key, outcome_key: outcome.key })),
        s5: {
          max_ps_auc: Number(draft.auc), max_smd_after: Number(draft.smd), min_equipoise: Number(draft.equipoise),
          ...rationale(draft.s5Reason),
        },
        s6: { min_informative_negative_controls: Number(draft.controls), ...rationale(draft.s6Reason) },
        site_mode: draft.siteMode, required_site_ids: draft.siteMode === "federated" ? draft.siteIds : [],
        cross_site_rule: "all_required_sites",
      },
    },
  };
}
