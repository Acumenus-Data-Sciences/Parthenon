import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { etlAqueductResources } from "@/i18n/etlAqueductResources";
import { dataSourceIngestionResources } from "@/i18n/dataSourceIngestionResources";
import { ScanComparisonView } from "../components/ScanComparisonView";
import type { CrossComparison } from "../api";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/lib/api-client", () => ({ default: { get } }));

const field = { table: "visit", column: "category" };
const response: CrossComparison = {
  baseline_label: "Archive",
  current_label: "Warehouse",
  data: {
    summary: {
      grade_change: { baseline: "A", current: "B" },
      row_count_delta: { baseline: 1000, current: 1125, delta_pct: 12.5 },
      regressions: 2, improvements: 1, schema_changes: 3,
      vocabulary_changes: 1, distribution_changes: 1, compared_distributions: 6,
    },
    regressions: [
      { ...field, metric: "null_pct", baseline: 2, current: 10.75, delta: 8.75 },
      { ...field, metric: "distinct_count", baseline: 30, current: 20, delta: -10 },
    ],
    improvements: [{ ...field, metric: "null_pct", baseline: 10, current: 4, delta: -6 }],
    schema_changes: [
      { ...field, change: "type_changed", type: "text", baseline_type: "int", current_type: "text" },
      { ...field, column: "start", change: "added", type: "date" },
      { ...field, column: "code", change: "removed", type: "varchar" },
    ],
    vocabulary_changes: [{ ...field, baseline: 6, current: 5, added: 1, removed: 2 }],
    distribution_changes: [{ ...field, baseline_top_pct: 75, current_top_pct: 50, total_variation_pct: 27.5 }],
  },
};

function show(currentId: number | null = 42, baselineId: number | null = 19) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <ScanComparisonView currentId={currentId} baselineId={baselineId} />
    </QueryClientProvider>,
  );
}

beforeEach(() => get.mockReset());

describe("ScanComparisonView", () => {
  it.each([[null, 19], [19, null], [19, 19]])("does not compare invalid selections %s and %s", (a, b) => {
    show(a, b);
    expect(screen.getByRole("status")).toHaveTextContent("Choose two different scans");
    expect(get).not.toHaveBeenCalled();
  });

  it("shows pending, handles an error without exposing server details and retries the same pair", async () => {
    get.mockRejectedValueOnce(new Error("internal detail")).mockResolvedValueOnce({ data: response });
    show();
    expect(screen.getByRole("status")).toHaveTextContent("Loading");
    expect(await screen.findByRole("alert")).toHaveTextContent("Could not compare");
    expect(screen.queryByText(/internal detail/)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Retry" }));
    expect(await screen.findByText("Warehouse #42")).toBeInTheDocument();
    expect(get).toHaveBeenCalledTimes(2);
    expect(get).toHaveBeenLastCalledWith("/scan-profiles/compare", { params: { current: 42, baseline: 19 } });
  });

  it("shows both sides and keeps percentages, percentage points and counts distinct", async () => {
    get.mockResolvedValueOnce({ data: response });
    show();
    expect(await screen.findByText("Archive #19")).toBeInTheDocument();
    expect(screen.getByText("Warehouse #42")).toBeInTheDocument();
    expect(screen.getByText("+12.5%")).toBeInTheDocument();
    const table = within(screen.getByRole("table", { name: "Regressions" }));
    expect(table.getByText("10.75%")).toBeInTheDocument();
    expect(table.getByText("+8.75 pp")).toBeInTheDocument();
    expect(table.getByText("-10")).toBeInTheDocument();

    for (const [group, expected] of [
      ["Improvements", ["-6 pp"]],
      ["Schema changes", ["int", "text", "Type changed", "Added", "Removed", "date", "varchar"]],
      ["Vocabulary changes", ["6", "5", "1 added · 2 removed"]],
      ["Distribution changes", ["75%", "50%", "27.5%"]],
    ] as const) {
      const button = screen.getByRole("button", { name: new RegExp(group) });
      fireEvent.click(button);
      expect(button).toHaveAttribute("aria-pressed", "true");
      const changes = within(screen.getByRole("table", { name: group }));
      for (const value of expected) expect(changes.getByText(value)).toBeInTheDocument();
    }
    expect(screen.getByRole("columnheader", { name: "Total variation" })).toBeInTheDocument();
    expect(screen.getByText(/Comparable fields · 6/)).toBeInTheDocument();
    expect(get).toHaveBeenCalledOnce();
  });

  it("distinguishes missing samples from unchanged metrics and omits undefined row growth", async () => {
    const result = structuredClone(response);
    result.data.summary.row_count_delta = { baseline: 0, current: 10, delta_pct: null };
    result.data.summary.compared_distributions = 0;
    for (const key of ["regressions", "improvements", "schema_changes", "vocabulary_changes", "distribution_changes"] as const) {
      result.data[key] = [];
      result.data.summary[key] = 0;
    }
    get.mockResolvedValueOnce({ data: result });
    show();
    expect(await screen.findByText("No changes in this category.")).toBeInTheDocument();
    expect(screen.queryByText(/NaN|Infinity|^0%$/)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /Vocabulary changes/ }));
    expect(screen.getByRole("status")).toHaveTextContent("No comparable value counts");
    expect(screen.queryByRole("table")).not.toBeInTheDocument();
  });

  it.each([
    ["en-US", "Source Profiler"],
    ["fr-FR", "Profiler de source"],
    ["pt-BR", "Perfilador de fonte"],
  ])("keeps the entry tab in the selected language %s", (locale, label) => {
    expect(dataSourceIngestionResources[locale]).toHaveProperty("ingestion.dashboard.tabs.profiler", label);
  });

  it("provides translated labels with matching interpolation variables in every supported locale", () => {
    function messages(locale: string) {
      const root = etlAqueductResources[locale] as { etl: { profiler: { comparison: Record<string, string> } } };
      return root.etl.profiler.comparison;
    }
    const english = messages("en-US");
    for (const locale of Object.keys(etlAqueductResources)) {
      const translation = messages(locale);
      if (!["en-US", "en-XA"].includes(locale)) expect(translation.title).not.toBe(english.title);
      for (const [key, value] of Object.entries(english)) {
        expect(translation[key].trim()).not.toBe("");
        expect(translation[key].match(/{{\w+}}/g)?.sort()).toEqual(value.match(/{{\w+}}/g)?.sort());
      }
    }
  });
});
