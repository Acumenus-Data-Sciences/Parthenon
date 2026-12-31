import { describe, it, expect, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { EstimationDesigner } from "../EstimationDesigner";
import type { EstimationAnalysis } from "../../types/estimation";

vi.mock("@/features/cohort-definitions/api/cohortApi", () => ({
  getCohortDefinitions: vi.fn().mockResolvedValue({ items: [], total: 0 }),
}));

vi.mock("../../hooks/useEstimations", () => ({
  useUpdateEstimation: () => ({ mutate: vi.fn(), isPending: false }),
  useCreateEstimation: () => ({ mutate: vi.fn(), isPending: false }),
}));

function estimationWith(
  method: "matching" | "stratification" | "iptw",
  enabled = true,
): EstimationAnalysis {
  return {
    id: 7,
    name: "Target vs comparator",
    description: null,
    design_json: {
      targetCohortId: 1,
      comparatorCohortId: 2,
      outcomeCohortIds: [3],
      model: {
        type: "cox",
        timeAtRiskStart: 1,
        timeAtRiskEnd: 365,
        endAnchor: "cohort end",
      },
      propensityScore: {
        enabled,
        method,
        trimming: 0.05,
        matching: { ratio: 1, caliper: 0.2 },
        stratification: { strata: 5 },
      },
      covariateSettings: {
        useDemographics: true,
        useConditionOccurrence: true,
        useDrugExposure: true,
        useProcedureOccurrence: false,
        useMeasurement: false,
        useObservation: false,
        timeWindows: [{ start: -365, end: 0 }],
      },
      negativeControlOutcomes: [],
    },
  } as unknown as EstimationAnalysis;
}

function renderDesigner(estimation: EstimationAnalysis) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <EstimationDesigner estimation={estimation} />
    </QueryClientProvider>,
  );
}

describe("EstimationDesigner propensity-score method", () => {
  it("offers IPTW only as a disabled option", () => {
    renderDesigner(estimationWith("matching"));

    const iptw = screen.getByRole("option", { name: /IPTW/i });
    expect(iptw).toBeDisabled();
    expect(iptw).toHaveTextContent("IPTW (not available)");
    expect(screen.getByRole("option", { name: "PS matching" })).toBeEnabled();
    expect(
      screen.getByRole("option", { name: "PS stratification" }),
    ).toBeEnabled();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("warns when a saved analysis still asks for IPTW", () => {
    renderDesigner(estimationWith("iptw"));

    expect(screen.getByRole("alert")).toHaveTextContent(
      /IPTW is not implemented/,
    );
  });

  it("does not warn when the propensity score is switched off", () => {
    renderDesigner(estimationWith("iptw", false));

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });
});
