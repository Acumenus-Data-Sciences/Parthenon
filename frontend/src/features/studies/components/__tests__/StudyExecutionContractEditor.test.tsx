import { useState, type ComponentProps } from "react";
import { fireEvent, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { renderWithProviders } from "@/test/test-utils";
import type { StudyDesignAsset, StudyDesignLockReadiness, StudyDesignVersion } from "../../types/study";
import { StudyDesignLockPanel } from "../StudyDesignLockPanel";
import { StudyExecutionContractEditor } from "../StudyExecutionContractEditor";
import { LockLaunchpad } from "../v2/stages/LockLaunchpad";
import { buildPreflightItems } from "../v2/stages/lockHelpers";
import { CONTRACT_FIELD, currentReadiness, type ReviewDraft } from "../workbench/studyExecutionContract";

vi.mock("../../hooks/useStudies", () => ({
  useStudyAnalyses: () => ({ data: [{
    id: 12, analysis_id: 7, analysis_type: "estimation",
    analysis: { name: "Comparison", design_json: {
      targetCohortId: 1, comparatorCohortId: 2, outcomeCohortIds: [3, 4],
    } },
  }] }),
  useStudySites: () => ({ data: [
    { id: 81, status: "approved", source: { source_name: "North registry" } },
    { id: 82, status: "withdrawn", source: { source_name: "South registry" } },
  ] }),
}));

type Workbench = ComponentProps<typeof LockLaunchpad>["workbench"];
const asset = {
  asset_type: "imported_study_analysis", status: "accepted", verification_status: "verified",
  materialized_id: 12, materialized_type: "App\\Models\\App\\StudyAnalysis",
  draft_payload_json: { analysis_id: 7, analysis_type: "estimation" },
} as unknown as StudyDesignAsset;
const version = {
  id: 34, session_id: 15, version_number: 1, status: "accepted", updated_at: "2026-12-30T09:00:00Z",
  normalized_spec_json: { validation_plan: { other: "Retain me" } },
} as unknown as StudyDesignVersion;
const reviewed = {
  ...version, normalized_spec_json: { validation_plan: { execution_contract: {
    version: 1, primaries_reviewed: true, primary_contrast_key: "contrast_12",
    primary_outcome_key: "outcome_4", site_mode: "single_source",
  } } },
} as unknown as StudyDesignVersion;
const ready = {
  can_lock: true, locked: false, feasibility_ready: true,
  cohorts: { ready: true, blocked_count: 0, materialized_verified_count: 4, cohort_asset_count: 4 },
  summary: { accepted_recommendations: 0, materialized_concept_sets: 0, materialized_analysis_plans: 1, feasibility_status: "ready" },
} as unknown as StudyDesignLockReadiness;

function workbench(overrides: Record<string, unknown> = {}): Workbench {
  return {
    slug: "synthetic", assets: [asset], selectedVersion: version, selectedSession: { id: 15 },
    versionsQuery: { refetch: vi.fn() },
    lockReadinessQuery: { data: ready, refetch: vi.fn() },
    lockDesignVersion: { reset: vi.fn() }, updateVersion: { mutateAsync: vi.fn() },
    handleLockVersionRequest: vi.fn(), handleConfirmLock: vi.fn(), lockConfirmOpen: false,
    lockGateMessage: null, setLockConfirmOpen: vi.fn(), lockEditsPending: false,
    executionDraft: null, setExecutionDraft: vi.fn(), ...overrides,
  } as unknown as Workbench;
}

function Editor({ wb }: { wb: Workbench }) {
  const [draft, setDraft] = useState<ReviewDraft | null>(null);
  return <StudyExecutionContractEditor workbench={{ ...wb, executionDraft: draft, setExecutionDraft: setDraft }} />;
}

const button = (name: string | RegExp) => screen.getByRole("button", { name });
const confirm = () => screen.getByRole("checkbox", { name: /I reviewed/ });

function choosePair() {
  fireEvent.click(screen.getByRole("radio", { name: /Outcome · #4/ }));
  fireEvent.click(screen.getByRole("radio", { name: "Multiple sites" }));
  expect(confirm()).toBeDisabled();
  expect(screen.queryByText(/South registry/)).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole("checkbox", { name: /North registry/ }));
  fireEvent.click(confirm());
}

describe("Estimation review", () => {
  it("requires an explicit pair and scope, invalidates review on edit, then refreshes the version and readiness", async () => {
    const wb = workbench();
    renderWithProviders(<Editor wb={wb} />);
    for (const radio of screen.getAllByRole("radio")) expect(radio).not.toBeChecked();
    choosePair();
    expect(screen.getByText("Secondary")).toBeVisible();
    expect(button("Save review")).toBeEnabled();
    fireEvent.change(screen.getByRole("spinbutton", { name: /AUC/ }), { target: { value: "0.85" } });
    expect(confirm()).not.toBeChecked();
    expect(confirm()).toBeDisabled();
    fireEvent.change(screen.getByRole("textbox", { name: /Reason for S5/ }), { target: { value: "Synthetic threshold" } });
    expect(button("Save review")).toBeDisabled();
    fireEvent.click(confirm());
    fireEvent.click(button("Save review"));
    await waitFor(() => expect(wb.lockDesignVersion.reset).toHaveBeenCalledOnce());
    expect(wb.updateVersion.mutateAsync).toHaveBeenCalledWith({
      slug: "synthetic", sessionId: 15, versionId: 34,
      payload: { normalized_spec_json: { validation_plan: {
        other: "Retain me", execution_contract: expect.objectContaining({
          primary_outcome_key: "outcome_4", required_site_ids: [81], primary_contrast_key: "contrast_12",
          secondary_hypotheses: [{ contrast_key: "contrast_12", outcome_key: "outcome_3" }],
          s5: { max_ps_auc: 0.85, max_smd_after: 0.1, min_equipoise: 0.3, rationale: "Synthetic threshold" },
        }),
      } } },
    });
    expect(wb.versionsQuery.refetch).toHaveBeenCalledWith({ throwOnError: true });
    expect(wb.lockReadinessQuery.refetch).toHaveBeenCalledWith({ throwOnError: true });
  });

  it("keeps failed edits and refuses to overwrite a newly fetched version until the stale draft is discarded", async () => {
    const wb = workbench({ updateVersion: { mutateAsync: vi.fn().mockRejectedValue(new Error("offline")) } });
    const { rerender } = renderWithProviders(<Editor wb={wb} />);
    choosePair();
    fireEvent.click(button("Save review"));
    expect(await screen.findByText(/Could not confirm/)).toBeVisible();
    expect(confirm()).toBeChecked();
    rerender(<Editor wb={{ ...wb, selectedVersion: { ...version, updated_at: "2026-12-31T01:00:00Z" } }} />);
    expect(screen.getByText(/The design changed/)).toBeVisible();
    expect(button("Save review")).toBeDisabled();
    fireEvent.click(button("Discard changes"));
    expect(screen.queryByText(/The design changed/)).not.toBeInTheDocument();
    expect(confirm()).not.toBeChecked();
  });

  it("displays field messages from readiness and a 422 for this version without mixing in unrelated errors", () => {
    const errors = { [CONTRACT_FIELD + ".s5"]: ["S5 needs review"], status: ["Unrelated"] };
    const wb = workbench({
      lockReadinessQuery: { data: { execution_contract_errors: { [CONTRACT_FIELD]: ["Choose a primary"] } } },
      lockDesignVersion: { variables: { versionId: 34 }, error: { response: { data: { errors } } } },
    });
    renderWithProviders(<Editor wb={wb} />);
    expect(screen.getByRole("alert")).toHaveTextContent("Choose a primary");
    expect(screen.getByRole("alert")).toHaveTextContent("S5 needs review");
    expect(screen.queryByText("Unrelated")).not.toBeInTheDocument();
  });

  it("requires explicit removal and renewed review if a required site withdraws", () => {
    const plan = { version: 1, primaries_reviewed: true, primary_contrast_key: "contrast_12",
      primary_outcome_key: "outcome_4", site_mode: "federated", required_site_ids: [81, 82] };
    const spec = { validation_plan: { execution_contract: plan } };
    renderWithProviders(<Editor wb={workbench({ selectedVersion: { ...version, normalized_spec_json: spec } })} />);
    expect(screen.queryByRole("checkbox", { name: /South registry/ })).not.toBeInTheDocument();
    expect(confirm()).toBeDisabled();
    fireEvent.click(button("Remove unavailable site #82"));
    expect(confirm()).not.toBeChecked();
    expect(button("Save review")).toBeDisabled();
    fireEvent.click(confirm());
    expect(button("Save review")).toBeEnabled();
    expect(screen.getByRole("checkbox", { name: /North registry/ })).toBeChecked();
  });

  it("leaves a characterization alone and shows only the digest for a locked contract", () => {
    const { rerender, container } = renderWithProviders(<Editor wb={workbench({ assets: [] })} />);
    expect(container).toBeEmptyDOMElement();
    const locked = { ...version, status: "locked" };
    rerender(<Editor wb={workbench({ selectedVersion: locked })} />);
    expect(container).toBeEmptyDOMElement();
    const digest = "ab".repeat(32);
    rerender(<Editor wb={workbench({ selectedVersion: { ...locked, provenance_json: { execution_contract_sha256: digest } } })} />);
    expect(screen.getByText(digest)).toBeVisible();
    expect(screen.queryByRole("radio")).not.toBeInTheDocument();
  });

  it("cannot overwrite a newer contract format", () => {
    const spec = { validation_plan: { execution_contract: { version: 2 } } };
    renderWithProviders(<Editor wb={workbench({ selectedVersion: { ...version, normalized_spec_json: spec } })} />);
    expect(screen.getByRole("alert")).toHaveTextContent(/unsupported/);
    expect(screen.queryByRole("radio")).not.toBeInTheDocument();
  });
});

function Launchpad({ wb }: { wb: Workbench }) {
  return <LockLaunchpad workbench={wb} studyTitle="Synthetic" onNavigateStation={vi.fn()} />;
}

describe("Lock authorization", () => {
  it("requires warning acknowledgement for a reviewed estimation even on a fresh positive verdict", () => {
    const wb = workbench({ selectedVersion: reviewed });
    renderWithProviders(<Launchpad wb={wb} />);
    const lock = button(/Lock the design and produce/);
    expect(lock).toBeDisabled();
    fireEvent.click(button(/Acknowledge (warnings|open questions)/));
    expect(lock).toBeEnabled();
    fireEvent.click(lock);
    expect(wb.handleLockVersionRequest).toHaveBeenCalledOnce();
    fireEvent.change(screen.getByRole("spinbutton", { name: /AUC/ }), { target: { value: "0.81" } });
    expect(wb.setExecutionDraft).toHaveBeenCalledWith(expect.objectContaining({ reviewed: false }));
  });

  it("keeps both local checks blocking without a reviewed contract or when the server refuses", () => {
    const local = (v: StudyDesignVersion, result: StudyDesignLockReadiness | null) =>
      buildPreflightItems(v, [asset], result)
        .filter(({ id }) => id === "phenotypes" || id === "concept_sets").map(({ status }) => status);
    expect(local(reviewed, ready)).toEqual(["warning", "warning"]);
    expect(local(version, ready)).toEqual(["not-started", "not-started"]);
    expect(local(reviewed, { ...ready, can_lock: false })).toEqual(["not-started", "not-started"]);
    expect(local(reviewed, null)).toEqual(["not-started", "not-started"]);
  });

  it("counts verified imported characterization analyses even on designs without a contract", () => {
    const imported = { ...asset, draft_payload_json: { analysis_type: "characterization" } };
    const analysisStatus = (item: StudyDesignAsset) =>
      buildPreflightItems(version, [item], ready).find(({ id }) => id === "analyses")?.status;
    expect(analysisStatus(imported)).toBe("satisfied");
    expect(analysisStatus({ ...imported, verification_status: "blocked" })).toBe("not-started");
  });

  it("honors a negative server verdict even if every local item can be cleared", () => {
    const data = { ...ready, can_lock: false, summary: {
      ...ready.summary, accepted_recommendations: 1, materialized_concept_sets: 1,
    } };
    const assets = [asset, { ...asset, asset_type: "concept_set_draft" }];
    const wb = workbench({ assets, selectedVersion: reviewed, lockReadinessQuery: { data } });
    const items = buildPreflightItems(reviewed, wb.assets, wb.lockReadinessQuery.data!);
    expect(items.every(({ status }) => status !== "not-started")).toBe(true);
    renderWithProviders(<Launchpad wb={wb} />);
    const acknowledge = button(/Acknowledge (warnings|open questions)/);
    if (!acknowledge.hasAttribute("disabled")) fireEvent.click(acknowledge);
    expect(button(/Lock the design and produce/)).toBeDisabled();
  });

  it.each([
    ["absent", {}], ["refused", { data: { ...ready, can_lock: false } }],
    ["stale", { data: ready, isStale: true }], ["refreshing", { data: ready, isFetching: true }],
    ["offline", { data: ready, isPaused: true }],
    ["errored", { data: ready, isError: true }], ["placeholder", { data: ready, isPlaceholderData: true }],
  ] as const)("disables both lock controls on a %s verdict, including an already open confirmation", (_, query) => {
    const wb = workbench({ selectedVersion: reviewed, lockReadinessQuery: query, lockConfirmOpen: true });
    renderWithProviders(<>
      <Launchpad wb={wb} />
      <StudyDesignLockPanel readiness={currentReadiness(wb.lockReadinessQuery)}
        isLoading={false} isLocking={false} versionStatus="accepted" onLock={wb.handleLockVersionRequest} />
    </>);
    expect(button("Lock Package")).toBeDisabled();
    expect(button(/Lock the design and produce/)).toBeDisabled();
    expect(button("Lock package")).toBeDisabled();
  });

  it("blocks lock during edits even with an acknowledged positive verdict and resets acknowledgement", () => {
    const wb = workbench({ selectedVersion: reviewed });
    const { rerender } = renderWithProviders(<Launchpad wb={wb} />);
    fireEvent.click(button(/Acknowledge (warnings|open questions)/));
    expect(button(/Lock the design and produce/)).toBeEnabled();
    rerender(<Launchpad wb={{ ...wb, lockEditsPending: true }} />);
    expect(button(/Lock the design and produce/)).toBeDisabled();
    rerender(<Launchpad wb={wb} />);
    expect(button(/Lock the design and produce/)).toBeDisabled();
    expect(button(/Acknowledge (warnings|open questions)/)).toBeEnabled();
    fireEvent.click(button(/Acknowledge (warnings|open questions)/));
    rerender(<Launchpad wb={{ ...wb, selectedVersion: { ...reviewed, updated_at: "2026-12-31T11:00:00Z" } }} />);
    expect(button(/Lock the design and produce/)).toBeDisabled();
  });
});
