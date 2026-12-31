import { describe, expect, it } from "vitest";
import type { Study, StudyAnalysisEntry, StudyDesignAsset, StudyDesignVersion, StudySite } from "../../types/study";
import { formToSpec, specToForm } from "../workbench/studyDesignWorkbenchHelpers";
import { hypotheses, initialReview, validateReview, withExecutionContract } from "../workbench/studyExecutionContract";

const spec = {
  study: { title: "Synthetic" },
  pico: { outcomes: [{ summary: "First", primary: true }, { summary: "Second", primary: false }] },
  validation_plan: { design_note: "Preserve" },
};
const version = { id: 1, normalized_spec_json: spec, updated_at: "2026-12-31" } as unknown as StudyDesignVersion;
const links: StudyAnalysisEntry[] = [8, 9].map((id) => ({
  id, study_id: 2, analysis_type: "estimation", analysis_id: id + 10,
  analysis: { id: id + 10, name: "Synthetic", design_json: {
    targetCohortId: id, comparatorCohortId: 10, outcomeCohortIds: id === 8 ? [51] : [51, 52],
  } },
}));
const asset = {
  status: "accepted", verification_status: "verified", asset_type: "imported_study_analysis",
  materialized_type: "App\\Models\\App\\StudyAnalysis", materialized_id: 8,
  draft_payload_json: { analysis_type: "App\\Models\\App\\EstimationAnalysis", analysis_id: 18 },
} as unknown as StudyDesignAsset;
const assets = [asset, {
  ...asset, asset_type: "analysis_plan", materialized_type: "App\\Models\\App\\EstimationAnalysis",
  materialized_id: 19, status: "materialized", draft_payload_json: { analysis_type: "estimation" },
}];
const pairs = hypotheses(assets, links, {});
const review = {
  ...initialReview(version, {}), primaryContrast: "contrast_9", primaryOutcome: "outcome_52",
  siteMode: "single_source" as const, reviewed: true,
};

describe("design-lock inputs", () => {
  it("does not infer either primary or scope from ordering, draft keys or a descriptive PICO marker", () => {
    const draft = initialReview(version, { primary_contrast_key: "contrast_8", primary_outcome_key: "outcome_51" });
    expect(draft).toMatchObject({ primaryContrast: "", primaryOutcome: "", reviewed: false, siteMode: "" });
    expect(validateReview(draft, pairs, []).complete).toBe(false);
  });

  it("enumerates actual pairs across both import shapes without duplicating a shared outcome", () => {
    const result = withExecutionContract(version, review, pairs);
    expect(pairs).toHaveLength(3);
    expect(result.pico).toEqual(spec.pico);
    expect(result.validation_plan).toEqual({
      design_note: "Preserve",
      execution_contract: {
        version: 1, primaries_reviewed: true, primary_contrast_key: "contrast_9", primary_outcome_key: "outcome_52",
        contrasts: [{ key: "contrast_8", study_analysis_id: 8 }, { key: "contrast_9", study_analysis_id: 9 }],
        outcomes: [{ key: "outcome_51", cohort_definition_id: 51 }, { key: "outcome_52", cohort_definition_id: 52 }],
        secondary_hypotheses: [
          { contrast_key: "contrast_8", outcome_key: "outcome_51" },
          { contrast_key: "contrast_9", outcome_key: "outcome_51" },
        ],
        site_mode: "single_source", required_site_ids: [], cross_site_rule: "all_required_sites",
        s5: { max_ps_auc: 0.8, max_smd_after: 0.1, min_equipoise: 0.3 },
        s6: { min_informative_negative_controls: 25 },
      },
    });
    expect(validateReview({ ...review, primaryContrast: "contrast_8" }, pairs, []).complete).toBe(false);
  });

  it("preserves existing names and ignores server bindings when saving a reviewed draft", () => {
    const saved = {
      contrasts: [{ key: "standard", study_analysis_id: 9 }], outcomes: [{ key: "stroke", cohort_definition_id: 52 }],
      primary_contrast_key: "standard", primary_outcome_key: "stroke", primaries_reviewed: true,
      site_mode: "single_source", bindings: { study_id: 5 },
    };
    const reordered = hypotheses([...assets].reverse(), links, saved);
    const draft = initialReview(version, saved);
    expect(validateReview(draft, reordered, []).complete).toBe(true);
    const contract = withExecutionContract(version, draft, reordered).validation_plan.execution_contract;
    expect(contract.outcomes).toContainEqual({ key: "stroke", cohort_definition_id: 52 });
    expect(contract.contrasts).toContainEqual({ key: "standard", study_analysis_id: 9 });
    expect(contract).not.toHaveProperty("bindings");
  });

  it("never silently drops a missing, unverified or ambiguous estimation", () => {
    expect(hypotheses(assets, links.slice(1), {})).toEqual([]);
    expect(hypotheses(assets, [...links, { ...links[1], id: 44 }], {})).toEqual([]);
    expect(hypotheses([{ ...asset, status: "rejected" }, assets[1]], links, {})).toEqual([]);
    expect(hypotheses([{ ...asset, verification_status: "blocked" }], links, {})).toEqual([]);
    expect(hypotheses([{ ...assets[1], materialized_type: "characterization" }], links, {})).toEqual([]);
  });

  it("reserves custom names when a new outcome or contrast would otherwise reuse one", () => {
    const saved = {
      contrasts: [{ key: "Contrast_9", study_analysis_id: 8 }],
      outcomes: [{ key: "outcome_52", cohort_definition_id: 51 }],
    };
    const result = hypotheses(assets, links, saved);
    expect(result[0].contrast.key).toBe("Contrast_9");
    expect(result[0].outcome.key).toBe("outcome_52");
    expect(result[2].contrast.key).toBe("contrast_9_1");
    expect(result[2].outcome.key).toBe("outcome_52_1");
  });

  it("retains secondary outcomes and an explicit non-first PICO marker when the intent summary changes", () => {
    const original = { ...spec, pico: { outcomes: [{ summary: "A", primary: false }, { summary: "B", primary: true }] } };
    const form = { ...specToForm(original), outcome: "Updated" };
    const result = formToSpec(original, form, { title: "Synthetic" } as Study);
    expect(result.pico?.outcomes).toEqual([{ summary: "Updated", primary: false }, { summary: "B", primary: true }]);
    expect(result.validation_plan).toEqual(spec.validation_plan);
  });

  it.each([
    ["auc", "0.9"], ["auc", "0"], ["smd", "0.25"], ["smd", "Infinity"], ["equipoise", "0.099"],
    ["equipoise", "1.1"], ["controls", "0"], ["controls", "1.5"], ["controls", ""],
  ])("rejects an invalid %s limit of %s even with a rationale", (key, value) => {
    expect(validateReview({ ...review, [key]: value, s5Reason: "Study limits", s6Reason: "Study limits" }, pairs, []).complete).toBe(false);
  });

  it("requires independent trimmed rationales and accepts the owner's exact equipoise floor", () => {
    const changed = { ...review, auc: "0.899", smd: "0.249", equipoise: "0.10", controls: "12" };
    expect(validateReview({ ...changed, s5Reason: "       x     " }, pairs, []).invalid).toMatchObject({ s5Reason: true, s6Reason: true });
    expect(validateReview({ ...changed, s5Reason: "Study rule", s6Reason: "Study rule" }, pairs, []).complete).toBe(true);
  });

  it("rejects absent, duplicate, unknown and withdrawn sites", () => {
    const sites = [{ id: 3, status: "approved" }, { id: 4, status: "withdrawn" }] as StudySite[];
    for (const siteIds of [[], [3, 3], [5], [3, 4]]) {
      expect(validateReview({ ...review, siteMode: "federated", siteIds }, pairs, sites).complete).toBe(false);
    }
    expect(validateReview({ ...review, siteMode: "federated", siteIds: [3] }, pairs, sites).complete).toBe(true);
  });
});
