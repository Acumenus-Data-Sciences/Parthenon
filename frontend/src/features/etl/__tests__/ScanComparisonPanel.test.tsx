import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useAuthStore } from "@/stores/authStore";
import type { User } from "@/types/models";
import { ScanComparisonPanel } from "../components/ScanComparisonPanel";
import SourceProfilerPage from "../pages/SourceProfilerPage";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/lib/api-client", () => ({ default: { get }, apiClient: { get } }));
vi.mock("@/features/help", () => ({ HelpButton: () => null }));

const project = { id: 7, name: "Intake", db_connection_config: { dbms: "pg", host: "demo", database: "test" } };
const scan = (id: number, day: number) => ({
  id, created_at: `2026-12-${day}T12:00:00Z`, table_count: 4,
  total_rows: 200, overall_grade: "A", scan_time_seconds: 1.2,
});
const empty = { projectId: null, currentId: null, baselineId: null };
const paginated = (data: unknown[], page = 1, last = 1) =>
  ({ data: { data, current_page: page, last_page: last, total: data.length } });
const compareUrl = "/scan-profiles/compare";

function request(url: string, options?: { params?: { page?: number } }) {
  const page = options?.params?.page ?? 1;
  switch (url) {
    case "/etl/scan/health": return { data: { data: { status: "ok" } } };
    case "/ingestion-projects":
      return paginated(page === 1 ? [project] : [{ id: 8, name: "Archive" }], page, 2);
    case "/sources":
      return { data: [{ id: 7, source_name: "North" }, { id: 9, source_name: "South" }] };
    case "/ingestion-projects/7/scan-profiles":
      return paginated([scan(42, 19), scan(40, 14), scan(39, 11)]);
    case "/ingestion-projects/8/scan-profiles": return paginated([]);
    case "/sources/7/scan-profiles": return paginated([scan(page === 1 ? 19 : 18, 10)], page, 2);
    case "/sources/9/scan-profiles": return paginated([scan(17, 17)]);
    case compareUrl:
      return {
        data: {
          current_label: "Current site", baseline_label: "Baseline site",
          data: {
            summary: {
              grade_change: { baseline: "A", current: "B" },
              row_count_delta: { baseline: 10, current: 12, delta_pct: 20 },
              regressions: 0, improvements: 0, schema_changes: 0,
              vocabulary_changes: 0, distribution_changes: 0, compared_distributions: 0,
            },
            regressions: [], improvements: [], schema_changes: [], vocabulary_changes: [], distribution_changes: [],
          },
        },
      };
    default: throw new Error(`Unexpected request ${url}`);
  }
}

function mount(element: ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: 0 } } });
  render(<QueryClientProvider client={client}>{element}</QueryClientProvider>);
}

async function choose(label: RegExp, value: string) {
  const select = screen.getByRole("combobox", { name: label });
  await waitFor(() => expect(select.querySelector(`option[value="${value}"]`)).toBeInTheDocument());
  fireEvent.change(select, { target: { value } });
}

function renderPage(permissions: string[]) {
  useAuthStore.setState({ user: { roles: [], permissions } as unknown as User });
  mount(<SourceProfilerPage />);
}

async function openHistory() {
  const option = await screen.findByRole("option", { name: /Intake/ });
  fireEvent.change(option.closest("select")!, { target: { value: "7" } });
  await screen.findByText("Scan History");
}

beforeEach(() => {
  get.mockReset().mockImplementation(async (...args: Parameters<typeof request>) => request(...args));
});
afterEach(() => {
  cleanup();
  useAuthStore.setState({ user: null });
});

describe("Scan comparison picker", () => {
  it("compares sources across pages and clears an old result when the origin changes", async () => {
    mount(<ScanComparisonPanel preset={empty} onClose={vi.fn()} />);
    await choose(/Baseline · Choose a project/, "source:7");
    fireEvent.click(await screen.findByRole("button", { name: "Load older scans" }));
    await choose(/Baseline · Choose a scan/, "18");
    await choose(/Current · Choose a project/, "source:9");
    expect(get).not.toHaveBeenCalledWith(compareUrl, expect.anything());
    await choose(/Current · Choose a scan/, "17");
    expect(await screen.findByText("Current site #17")).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith(compareUrl, { params: { current: 17, baseline: 18 } });

    fireEvent.click(screen.getByRole("button", { name: "Swap scans" }));
    expect(await screen.findByText("Current site #18")).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith(compareUrl, { params: { current: 18, baseline: 17 } });
    fireEvent.click(screen.getByRole("button", { name: "Load more projects" }));
    await choose(/Baseline · Choose a project/, "project:8");
    expect(await screen.findByText("No saved scans")).toBeInTheDocument();
    expect(screen.queryByText("Current site #18")).not.toBeInTheDocument();
    expect(screen.getByRole("combobox", { name: /Baseline · Choose a scan/ })).toBeDisabled();
    expect(get.mock.calls.filter(([url]) => url === compareUrl)).toHaveLength(2);
  });

  it("offers another source for one checked scan even when the source and project IDs coincide", async () => {
    renderPage(["ingestion.view", "profiler.view"]);
    await openHistory();
    fireEvent.click(screen.getByRole("checkbox", { name: /#42/ }));
    fireEvent.click(screen.getByRole("button", { name: "Compare against…" }));
    expect(await screen.findByText(/Choose two different scans/)).toBeInTheDocument();
    const baseline = screen.getByRole("combobox", { name: /Baseline · Choose a scan/ });
    expect(await within(baseline).findByRole("option", { name: /#42/ })).toBeDisabled();
    await choose(/Baseline · Choose a project/, "source:7");
    await choose(/Baseline · Choose a scan/, "19");
    expect(await screen.findByText("Baseline site #19")).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith(compareUrl, { params: { current: 42, baseline: 19 } });
    expect(get).not.toHaveBeenCalledWith("/ingestion-projects/7/scan-profiles/42");
  });

  it("selects the newer history entry as current regardless of click order, and returns to the project", async () => {
    renderPage(["ingestion.view", "profiler.view"]);
    await openHistory();
    fireEvent.click(screen.getByRole("checkbox", { name: /#40/ }));
    fireEvent.click(screen.getByRole("checkbox", { name: /#42/ }));
    expect(screen.getByRole("checkbox", { name: /#39/ })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Compare Selected" }));
    expect(await screen.findByText("Baseline site #40")).toBeInTheDocument();
    expect(get).toHaveBeenCalledWith(compareUrl, { params: { current: 42, baseline: 40 } });
    fireEvent.click(screen.getByRole("button", { name: "Back to profiler" }));
    expect(await screen.findByText("Scan History")).toBeInTheDocument();
    expect(screen.getByRole("checkbox", { name: /#40/ })).not.toBeChecked();
  });

  it("allows entry without a project and recovers from a scan history error", async () => {
    renderPage(["profiler.view", "ingestion.view"]);
    fireEvent.click(screen.getByRole("button", { name: "Compare scans" }));
    await screen.findAllByRole("option", { name: "North" });
    get.mockRejectedValueOnce(new Error("Unavailable"));
    await choose(/Current · Choose a project/, "source:9");
    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent("Could not load scan history");
    fireEvent.click(within(alert).getByRole("button", { name: "Retry" }));
    await choose(/Current · Choose a scan/, "17");
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("does not offer comparisons or send comparison requests without profiler.view", async () => {
    renderPage(["ingestion.view"]);
    await openHistory();
    expect(screen.queryByRole("button", { name: "Compare scans" })).not.toBeInTheDocument();
    expect(screen.queryByRole("checkbox", { name: /Select for comparison/ })).not.toBeInTheDocument();
    expect(get).not.toHaveBeenCalledWith(compareUrl, expect.anything());
  });
});
