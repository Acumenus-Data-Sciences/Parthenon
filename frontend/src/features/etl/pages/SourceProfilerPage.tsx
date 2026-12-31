import { useState, useMemo, useCallback, useEffect } from "react";
import { useQuery } from "@tanstack/react-query";
import { useTranslation } from "react-i18next";
import {
  GitCompareArrows,
  ScanSearch,
  Loader2,
  ChevronDown,
  ChevronUp,
  AlertTriangle,
  CheckCircle2,
  Download,
  ArrowUpDown,
  Search,
  Database,
  X,
  Grid3X3,
  List,
  Clock,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/stores/authStore";
import { fetchIngestionProjects, type IngestionProject } from "@/features/ingestion/api/ingestionApi";
import { useWhiteRabbitHealth, type ScanResult } from "../api";
import type { ProfileSummary, PersistedFieldProfile } from "../api";
import ScanProgressIndicator from "../components/ScanProgressIndicator";
import { useProjectProfileHistory, useRunProjectScanWithProgress, useDeleteProjectProfile } from "../hooks/useProfilerData";
import { fetchProjectProfile } from "../api";
import {
  fmtNumber,
  fmtNumberFull,
  overallGrade,
  scoreToGrade,
  tableNullScore,
  exportJson,
  exportCsv,
  HISTORY_KEY,
  type SortField,
  type SortDir,
  type ViewMode,
} from "../lib/profiler-utils";
import { getProfilerMetricLabel, getProfilerSortLabel } from "../lib/i18n";
import { GradeBadge } from "../components/profiler-badges";
import { HelpButton } from "@/features/help";
import { CompletenessHeatmap } from "../components/CompletenessHeatmap";
import { DataQualityScorecard } from "../components/DataQualityScorecard";
import { TableSizeChart } from "../components/TableSizeChart";
import { FkRelationshipGraph } from "../components/FkRelationshipGraph";
import { TableAccordion } from "../components/TableAccordion";
import { ScanHistorySidebar } from "../components/ScanHistorySidebar";
import { ScanComparisonPanel, type ComparisonPreset } from "../components/ScanComparisonPanel";


// ---------------------------------------------------------------------------
// Transform persisted field data into the ScanResult shape used by rendering
// ---------------------------------------------------------------------------

function transformPersistedToScanResult(
  fields: PersistedFieldProfile[],
  summary: ProfileSummary,
): ScanResult {
  const tableMap = new Map<
    string,
    {
      columns: Array<{
        name: string;
        type: string;
        n_rows: number;
        fraction_empty: number;
        unique_count: number;
        values?: Record<string, number>;
        is_potential_pii?: boolean;
        pii_type?: string | null;
      }>;
      row_count: number;
    }
  >();

  for (const f of fields) {
    if (!tableMap.has(f.table_name)) {
      tableMap.set(f.table_name, { columns: [], row_count: f.row_count });
    }
    tableMap.get(f.table_name)!.columns.push({
      name: f.column_name,
      type: f.inferred_type,
      n_rows: f.row_count,
      fraction_empty: f.null_percentage / 100,
      unique_count: f.distinct_count,
      values: f.sample_values ?? undefined,
      is_potential_pii: f.is_potential_pii,
      pii_type: f.pii_type,
    });
  }

  const tables = Array.from(tableMap.entries()).map(([table_name, data]) => ({
    table_name,
    row_count: data.row_count,
    column_count: data.columns.length,
    columns: data.columns,
  }));

  return {
    status: "ok",
    tables,
    scan_time_seconds: summary.scan_time_seconds,
  };
}

// ---------------------------------------------------------------------------
// Main Page Component
// ---------------------------------------------------------------------------

export default function SourceProfilerPage() {
  const { t } = useTranslation("app");
  const canCompare = useAuthStore((state) => state.isSuperAdmin() || state.hasPermission("profiler.view"));

  // -- State ----------------------------------------------------------------
  const [selectedProjectId, setSelectedProjectId] = useState<number | "">("");
  const [tableFilter, setTableFilter] = useState("");
  const [result, setResult] = useState<ScanResult | null>(null);
  const [resultSourceName, setResultSourceName] = useState("");
  const [selectedHistoryId, setSelectedHistoryId] = useState<number | null>(null);
  const [comparison, setComparison] = useState<ComparisonPreset | null>(null);
  const [tableSearch, setTableSearch] = useState("");
  const [sortField, setSortField] = useState<SortField>("name");
  const [sortDir, setSortDir] = useState<SortDir>("asc");
  const [viewMode, setViewMode] = useState<ViewMode>("list");
  const [showAdvanced, setShowAdvanced] = useState(false);
  const [sampleRows, setSampleRows] = useState(10000);


  // -- Clear stale localStorage on mount --
  useEffect(() => {
    localStorage.removeItem(HISTORY_KEY);
  }, []);

  // -- Queries --------------------------------------------------------------
  const { data: projectsData } = useQuery({
    queryKey: ["ingestion-projects"],
    queryFn: fetchIngestionProjects,
  });
  // Only show projects that have a database connection configured
  const dbProjects: IngestionProject[] = useMemo(
    () => (projectsData?.data ?? []).filter((p) => p.db_connection_config != null),
    [projectsData],
  );

  const projectIdNum = Number(selectedProjectId) || 0;
  const { data: health } = useWhiteRabbitHealth();
  const { data: profileHistoryData } = useProjectProfileHistory(projectIdNum);
  const profileHistory: ProfileSummary[] = profileHistoryData?.data ?? [];
  const { startScan, cancel: cancelScan, progress: scanProgress, error: scanError } = useRunProjectScanWithProgress(projectIdNum);
  const deleteMutation = useDeleteProjectProfile(projectIdNum);

  // -- Derived data ---------------------------------------------------------
  const selectedProject = dbProjects.find((p) => p.id === selectedProjectId);

  const filteredTables = useMemo(() => {
    if (!result) return [];
    let tables = result.tables;

    if (tableSearch) {
      const lc = tableSearch.toLowerCase();
      tables = tables.filter((t) => t.table_name.toLowerCase().includes(lc));
    }

    const sorted = [...tables].sort((a, b) => {
      let cmp = 0;
      switch (sortField) {
        case "name":
          cmp = a.table_name.localeCompare(b.table_name);
          break;
        case "rows":
          cmp = a.row_count - b.row_count;
          break;
        case "columns":
          cmp = a.column_count - b.column_count;
          break;
        case "nullScore":
          cmp = tableNullScore(a) - tableNullScore(b);
          break;
        case "grade":
          cmp = tableNullScore(a) - tableNullScore(b);
          break;
      }
      return sortDir === "asc" ? cmp : -cmp;
    });

    return sorted;
  }, [result, tableSearch, sortField, sortDir]);

  const totalCols = result?.tables.reduce((s, t) => s + t.column_count, 0) ?? 0;
  const totalRows = result?.tables.reduce((s, t) => s + t.row_count, 0) ?? 0;
  const piiColumnCount = useMemo(
    () =>
      result?.tables.reduce(
        (s, t) => s + t.columns.filter((c) => c.is_potential_pii === true).length,
        0,
      ) ?? 0,
    [result],
  );

  const graphFields = useMemo(() => {
    if (!result) return [];
    return result.tables.flatMap((t) =>
      t.columns.map((c) => ({
        table_name: t.table_name,
        column_name: c.name,
        inferred_type: c.type,
        row_count: t.row_count,
      }))
    );
  }, [result]);

  // -- Handlers -------------------------------------------------------------
  const handleScan = useCallback(() => {
    if (!selectedProjectId) return;
    const tables = tableFilter
      .split(",")
      .map((t) => t.trim())
      .filter(Boolean);

    startScan({
      tables: tables.length ? tables : undefined,
      sample_rows: sampleRows !== 10000 ? sampleRows : undefined,
    });
  }, [selectedProjectId, tableFilter, sampleRows, startScan]);

  const handleHistorySelect = useCallback(
    async (profile: ProfileSummary) => {
      setTableSearch("");
      const projName = selectedProject?.name ?? `Project ${selectedProjectId}`;
      setResultSourceName(projName);
      setSelectedHistoryId(profile.id);

      try {
        const detail = await fetchProjectProfile(projectIdNum, profile.id);
        const scanResult = transformPersistedToScanResult(detail.fields, profile);
        setResult(scanResult);
      } catch {
        setResult({
          status: "ok",
          tables: [],
          scan_time_seconds: profile.scan_time_seconds,
        });
      }
    },
    [selectedProject, selectedProjectId, projectIdNum],
  );

  const handleHistoryDelete = useCallback(
    (profileId: number) => {
      deleteMutation.mutate(profileId);
      if (selectedHistoryId === profileId) {
        setResult(null);
        setSelectedHistoryId(null);
      }
    },
    [selectedHistoryId, deleteMutation],
  );

  const toggleSort = useCallback(
    (field: SortField) => {
      if (sortField === field) {
        setSortDir((d) => (d === "asc" ? "desc" : "asc"));
      } else {
        setSortField(field);
        setSortDir("asc");
      }
    },
    [sortField],
  );

  // -- Render ---------------------------------------------------------------
  if (canCompare && comparison) {
    return <ScanComparisonPanel preset={comparison} onClose={() => setComparison(null)} />;
  }

  return (
    <div className="space-y-6">
      {/* Page header */}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-text-primary">
            {t("etl.profiler.page.title")}
          </h1>
          <p className="mt-1 text-sm text-text-muted">
            {t("etl.profiler.page.subtitle")}
          </p>
        </div>
        <div className="flex items-center gap-2">
          {canCompare && (
            <button
              type="button"
              disabled={scanProgress.isScanning}
              onClick={() => setComparison({
                projectId: projectIdNum || null,
                currentId: profileHistory.some((p) => p.id === selectedHistoryId) ? selectedHistoryId : null,
                baselineId: null,
              })}
              className="inline-flex items-center gap-2 rounded-lg border border-border-default bg-surface-raised px-3 py-2 text-sm font-medium text-text-primary hover:bg-surface-overlay disabled:opacity-50"
            >
              <GitCompareArrows size={16} className="text-accent" />
              {t("etl.profiler.comparison.title")}
            </button>
          )}
          <HelpButton helpKey="source-profiler" />
          <div className="flex items-center justify-center w-10 h-10 rounded-full bg-[rgba(155,27,48,0.12)]">
            <ScanSearch size={20} className="text-primary" />
          </div>
        </div>
      </div>

      {/* Service health */}
      {health !== undefined && (
        <div
          className={cn(
            "flex items-center gap-2 px-3 py-2 rounded-lg text-xs",
            health.available
              ? "bg-[rgba(45,212,191,0.08)] text-success"
              : "bg-[rgba(232,90,107,0.08)] text-critical",
          )}
        >
          {health.available ? (
            <CheckCircle2 size={13} />
          ) : (
            <AlertTriangle size={13} />
          )}
          {t("etl.profiler.page.blackRabbitService")}{" "}
          {health.available
            ? t("etl.profiler.page.available")
            : t("etl.profiler.page.unavailableScanMayFail")}{" "}
          {health.version ? `(v${health.version})` : ""}
        </div>
      )}

      {/* -- Two-column layout: config + history -- */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left: scan config */}
        <div className="lg:col-span-2 space-y-4">
          <div className="rounded-lg border border-border-default bg-surface-raised p-5 space-y-4">
            <h3 className="text-sm font-medium text-text-primary flex items-center gap-2">
              <Database size={15} className="text-text-muted" />
              {t("etl.profiler.page.scanConfiguration")}
            </h3>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <label className="block text-xs font-medium text-text-muted uppercase tracking-wider">
                  {t("etl.profiler.page.database")}
                </label>
                <select
                  value={selectedProjectId}
                  onChange={(e) => {
                    setSelectedProjectId(e.target.value ? Number(e.target.value) : "");
                    setSelectedHistoryId(null);
                    setResult(null);
                  }}
                  className="w-full rounded-lg bg-surface-overlay border border-border-default px-3 py-2 text-sm text-text-primary focus:outline-none focus:border-primary"
                >
                  <option value="">{t("etl.profiler.page.selectDatabase")}</option>
                  {dbProjects.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name}
                      {p.db_connection_config ? ` (${p.db_connection_config.dbms}://${p.db_connection_config.host}/${p.db_connection_config.database})` : ""}
                    </option>
                  ))}
                </select>
                {dbProjects.length === 0 && (
                  <p className="text-[11px] text-text-ghost">
                    {t("etl.profiler.page.noDatabaseConnections")}
                  </p>
                )}
              </div>

              <div className="space-y-1.5">
                <label className="block text-xs font-medium text-text-muted uppercase tracking-wider">
                  {t("etl.profiler.page.tableFilter")}{" "}
                  <span className="normal-case font-normal text-text-ghost">
                    {t("etl.profiler.page.commaSeparated")}
                  </span>
                </label>
                <input
                  type="text"
                  value={tableFilter}
                  onChange={(e) => setTableFilter(e.target.value)}
                  placeholder={t("etl.profiler.page.tableFilterPlaceholder")}
                  className="w-full rounded-lg bg-surface-overlay border border-border-default px-3 py-2 text-sm text-text-primary placeholder:text-text-ghost focus:outline-none focus:border-primary"
                />
              </div>
            </div>

            {/* Advanced options */}
            <button
              type="button"
              onClick={() => setShowAdvanced((p) => !p)}
              className="flex items-center gap-1.5 text-xs text-text-ghost hover:text-text-muted transition-colors"
            >
              {showAdvanced ? <ChevronUp size={12} /> : <ChevronDown size={12} />}
              {t("etl.profiler.page.advancedOptions")}
            </button>

            {showAdvanced && (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pl-4 border-l-2 border-border-default">
                <div className="space-y-1.5">
                  <label className="block text-xs font-medium text-text-muted uppercase tracking-wider">
                    {t("etl.profiler.page.sampleRowsPerTable")}
                  </label>
                  <input
                    type="number"
                    value={sampleRows}
                    onChange={(e) =>
                      setSampleRows(
                        Math.max(100, Math.min(1_000_000, Number(e.target.value))),
                      )
                    }
                    min={100}
                    max={1_000_000}
                    className="w-full rounded-lg bg-surface-overlay border border-border-default px-3 py-2 text-sm text-text-primary focus:outline-none focus:border-primary"
                  />
                  <p className="text-[11px] text-text-ghost">
                    {t("etl.profiler.page.sampleRowsHelp")}
                  </p>
                </div>
              </div>
            )}

            <div className="flex items-center gap-3 pt-1">
              <button
                type="button"
                onClick={handleScan}
                disabled={!selectedProjectId || scanProgress.isScanning}
                className="inline-flex items-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground hover:bg-primary-light transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {scanProgress.isScanning ? (
                  <>
                    <Loader2 size={15} className="animate-spin" />
                    {t("etl.profiler.page.scanning")}
                  </>
                ) : (
                  <>
                    <ScanSearch size={15} />
                    {t("etl.profiler.page.scanDatabase")}
                  </>
                )}
              </button>

              {result && (
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => exportJson(result, resultSourceName)}
                    className="inline-flex items-center gap-2 rounded-lg border border-border-default bg-surface-overlay px-3 py-2.5 text-xs text-text-secondary hover:bg-surface-elevated transition-colors"
                  >
                    <Download size={13} />
                    {t("etl.profiler.page.json")}
                  </button>
                  <button
                    type="button"
                    onClick={() => exportCsv(result, resultSourceName)}
                    className="inline-flex items-center gap-2 rounded-lg border border-border-default bg-surface-overlay px-3 py-2.5 text-xs text-text-secondary hover:bg-surface-elevated transition-colors"
                  >
                    <Download size={13} />
                    {t("etl.profiler.page.csv")}
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Right: scan history */}
        <div>
          <ScanHistorySidebar
            key={projectIdNum}
            profiles={profileHistory}
            onSelect={handleHistorySelect}
            onDelete={handleHistoryDelete}
            onCompare={canCompare && !scanProgress.isScanning
              ? (currentId, baselineId) => setComparison({ projectId: projectIdNum, currentId, baselineId })
              : undefined}
            selectedId={selectedHistoryId}
          />
        </div>
      </div>

      {/* -- Loading state -- */}
      <ScanProgressIndicator
        progress={scanProgress}
        onCancel={cancelScan}
      />

      {/* -- Error state -- */}
      {scanError && (
        <div className="flex items-start gap-3 rounded-lg bg-[rgba(232,90,107,0.08)] border border-[rgba(232,90,107,0.2)] px-4 py-3">
          <AlertTriangle size={16} className="text-critical shrink-0 mt-0.5" />
          <div>
            <p className="text-sm font-medium text-critical">
              {t("etl.profiler.page.scanFailed")}
            </p>
            <p className="text-xs text-text-muted mt-0.5">
              {scanError}
            </p>
          </div>
        </div>
      )}

      {/* -- Results Dashboard -- */}
      {result && !scanProgress.isScanning && (
        <div className="space-y-6">
          {/* Source name + timestamp header */}
          {resultSourceName && (
            <div className="flex items-center gap-3">
              <h2 className="text-lg font-semibold text-text-primary">
                {resultSourceName}
              </h2>
              {selectedHistoryId && (
                <span className="text-xs text-text-ghost flex items-center gap-1">
                  <Clock size={11} />
                  {new Date(
                    profileHistory.find((h) => h.id === selectedHistoryId)?.created_at ?? "",
                  ).toLocaleString()}
                </span>
              )}
            </div>
          )}

          {/* Summary metric cards */}
          <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
            {[
              {
                label: getProfilerMetricLabel(t, "tables"),
                value: fmtNumberFull(result.tables.length),
                color: "var(--success)",
              },
              {
                label: getProfilerMetricLabel(t, "columns"),
                value: fmtNumberFull(totalCols),
                color: "var(--info)",
              },
              {
                label: getProfilerMetricLabel(t, "totalRows"),
                value: fmtNumber(totalRows),
                color: "var(--accent)",
              },
              {
                label: getProfilerMetricLabel(t, "scanTime"),
                value: `${result.scan_time_seconds.toFixed(1)}s`,
                color: "var(--domain-observation)",
              },
              {
                label: getProfilerMetricLabel(t, "grade"),
                value: overallGrade(result.tables).letter,
                color: overallGrade(result.tables).color,
              },
            ].map((stat) => (
              <div
                key={stat.label}
                className="rounded-lg border border-border-default bg-surface-raised px-4 py-3"
              >
                <p className="text-[11px] uppercase tracking-wider text-text-muted">
                  {stat.label}
                </p>
                <p
                  className="text-2xl font-bold mt-1 tabular-nums"
                  style={{ color: stat.color }}
                >
                  {stat.value}
                </p>
              </div>
            ))}
          </div>

          {/* Scorecard + size chart row */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <DataQualityScorecard tables={result.tables} piiColumnCount={piiColumnCount} />
            <TableSizeChart tables={result.tables} />
          </div>

          {/* Heatmap */}
          {result.tables.length > 1 && (
            <CompletenessHeatmap tables={result.tables} />
          )}

          {/* FK Relationship Graph */}
          {graphFields.length > 0 && (
            <FkRelationshipGraph
              fields={graphFields}
              onTableClick={(tableName) => {
                setTableSearch(tableName);
              }}
            />
          )}

          {/* -- Table list section -- */}
          <div className="space-y-3">
            {/* Toolbar */}
            <div className="flex flex-wrap items-center gap-3">
              <div className="relative flex-1 min-w-[200px] max-w-md">
                <Search
                  size={14}
                  className="absolute left-3 top-1/2 -translate-y-1/2 text-text-ghost"
                />
                <input
                  type="text"
                  value={tableSearch}
                  onChange={(e) => setTableSearch(e.target.value)}
                  placeholder={t("etl.profiler.page.searchTablesPlaceholder")}
                  className="w-full rounded-lg bg-surface-overlay border border-border-default pl-9 pr-8 py-2 text-sm text-text-primary placeholder:text-text-ghost focus:outline-none focus:border-primary"
                />
                {tableSearch && (
                  <button
                    type="button"
                    onClick={() => setTableSearch("")}
                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-text-ghost hover:text-text-secondary"
                  >
                    <X size={14} />
                  </button>
                )}
              </div>

              {/* Sort controls */}
              <div className="flex items-center gap-1.5 text-xs text-text-muted">
                <ArrowUpDown size={13} />
                {(
                  [
                    ["name", "name"],
                    ["rows", "rows"],
                    ["columns", "columns"],
                    ["grade", "grade"],
                  ] as [SortField, string][]
                ).map(([field, label]) => (
                  <button
                    key={field}
                    type="button"
                    onClick={() => toggleSort(field)}
                    className={cn(
                      "px-2 py-1 rounded text-[11px] transition-colors",
                      sortField === field
                        ? "bg-primary/20 text-text-primary"
                        : "bg-surface-overlay text-text-ghost hover:text-text-muted",
                    )}
                  >
                    {getProfilerSortLabel(t, label)}
                    {sortField === field && (sortDir === "asc" ? " \u2191" : " \u2193")}
                  </button>
                ))}
              </div>

              {/* View mode toggle */}
              <div className="flex items-center gap-1 bg-surface-overlay rounded-lg p-0.5">
                <button
                  type="button"
                  onClick={() => setViewMode("list")}
                  className={cn(
                    "p-1.5 rounded transition-colors",
                    viewMode === "list"
                      ? "bg-primary/20 text-text-primary"
                      : "text-text-ghost hover:text-text-muted",
                  )}
                  title={t("etl.profiler.page.listView")}
                >
                  <List size={14} />
                </button>
                <button
                  type="button"
                  onClick={() => setViewMode("heatmap")}
                  className={cn(
                    "p-1.5 rounded transition-colors",
                    viewMode === "heatmap"
                      ? "bg-primary/20 text-text-primary"
                      : "text-text-ghost hover:text-text-muted",
                  )}
                  title={t("etl.profiler.page.compactView")}
                >
                  <Grid3X3 size={14} />
                </button>
              </div>

              <span className="text-[11px] text-text-ghost">
                {tableSearch
                  ? t("etl.profiler.page.filteredTableCount", {
                    visible: filteredTables.length,
                    total: result.tables.length,
                  })
                  : t("etl.profiler.page.tableCount", {
                    count: filteredTables.length,
                  })}
              </span>
            </div>

            {/* Table list or compact view */}
            {viewMode === "list" ? (
              <div className="space-y-2">
                {filteredTables.map((table) => (
                  <TableAccordion key={table.table_name} table={table} />
                ))}
              </div>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
                {filteredTables.map((table) => {
                  const score = tableNullScore(table);
                  const grade = scoreToGrade(score);
                  const highNullCount = table.columns.filter(
                    (c) => c.fraction_empty > 0.5,
                  ).length;

                  return (
                    <div
                      key={table.table_name}
                      className="rounded-lg border border-border-default bg-surface-raised p-3 hover:bg-surface-overlay transition-colors"
                    >
                      <div className="flex items-center gap-2 mb-2">
                        <GradeBadge score={score} />
                        <span className="font-mono text-xs text-text-primary truncate flex-1">
                          {table.table_name}
                        </span>
                      </div>
                      <div className="flex items-center gap-4 text-[11px] text-text-muted">
                        <span>
                          {fmtNumber(table.row_count)} {t("etl.profiler.compact.rows")}
                        </span>
                        <span>
                          {table.column_count} {t("etl.profiler.compact.cols")}
                        </span>
                        {highNullCount > 0 && (
                          <span className="text-accent">
                            {highNullCount} {t("etl.profiler.compact.highNull")}
                          </span>
                        )}
                      </div>
                      {/* Mini completeness bar */}
                      <div className="mt-2 h-1 rounded-full bg-surface-elevated overflow-hidden">
                        <div
                          className="h-full rounded-full"
                          style={{
                            width: `${Math.max((1 - score) * 100, 2)}%`,
                            backgroundColor: grade.color,
                          }}
                        />
                      </div>
                    </div>
                  );
                })}
              </div>
            )}

            {/* No results from search */}
            {filteredTables.length === 0 && tableSearch && (
              <div className="text-center py-8 text-sm text-text-muted">
                {t("etl.profiler.page.noTablesMatching", { query: tableSearch })}
              </div>
            )}
          </div>
        </div>
      )}

      {/* -- Empty state -- */}
      {!result && !scanProgress.isScanning && !scanError && (
        <div className="flex flex-col items-center justify-center py-20 rounded-lg border border-dashed border-border-default bg-surface-raised">
          <div className="w-16 h-16 rounded-full bg-surface-overlay flex items-center justify-center mb-4">
            <ScanSearch size={28} className="text-text-muted" />
          </div>
          <h3 className="text-text-primary font-semibold text-lg">
            {t("etl.profiler.page.noScanResultsYet")}
          </h3>
          <p className="text-sm text-text-muted mt-1 text-center max-w-md">
            {t("etl.profiler.page.emptyDescription")}
          </p>
          {profileHistory.length > 0 && (
            <p className="text-xs text-text-ghost mt-3">
              {t("etl.profiler.page.historyHint")}
            </p>
          )}
        </div>
      )}
    </div>
  );
}
