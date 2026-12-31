import { useMemo, useState } from "react";
import { useParams, useNavigate } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { useTranslation } from "react-i18next";
import {
  ArrowLeft,
  Loader2,
  Trash2,
  Play,
  Database,
  ChevronDown,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { HelpButton } from "@/features/help";
import { fetchSources } from "@/features/data-sources/api/sourcesApi";
import { EstimationDesigner } from "../components/EstimationDesigner";
import { EstimationResults } from "../components/EstimationResults";
import { ExecutionStatusBadge } from "@/features/analyses/components/ExecutionStatusBadge";
import {
  useEstimation,
  useDeleteEstimation,
  useExecuteEstimation,
  useEstimationExecutions,
  useEstimationExecution,
} from "../hooks/useEstimations";
import { LifecycleHeaderControl } from "@/features/library/components/LifecycleHeaderControl";
import { useAuthStore } from "@/stores/authStore";
import type { LibraryStatus } from "@/features/library/types";

type Tab = "design" | "results";

export default function EstimationDetailPage() {
  const { t } = useTranslation("app");
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const estId = id ? Number(id) : null;

  const {
    data: estimation,
    isLoading,
    error,
  } = useEstimation(estId);
  const deleteMutation = useDeleteEstimation();
  const executeMutation = useExecuteEstimation();

  const { data: executions } = useEstimationExecutions(estId);

  const [activeTab, setActiveTab] = useState<Tab>("design");
  const [sourceId, setSourceId] = useState<number | null>(null);
  const [activeExecId, setActiveExecId] = useState<number | null>(null);

  const { data: sources, isLoading: loadingSources } = useQuery({
    queryKey: ["sources"],
    queryFn: fetchSources,
  });

  const autoSelectedExecId = useMemo(() => {
    if (!executions?.length) return null;
    const latest = executions.reduce((a, b) =>
      new Date(b.created_at) > new Date(a.created_at) ? b : a,
    );
    return latest.status === "completed" ? latest.id : null;
  }, [executions]);
  const selectedExecId = activeExecId ?? autoSelectedExecId;

  const { data: activeExec } = useEstimationExecution(estId, selectedExecId);

  const handleDelete = () => {
    if (!estId) return;
    if (
      window.confirm(
        t("analyses.auto.areYouSureYouWantToDeleteThisEstimationAnalysis_9355bf"),
      )
    ) {
      deleteMutation.mutate(estId, {
        onSuccess: () => navigate("/analyses"),
      });
    }
  };

  const handleExecute = () => {
    if (!estId || !sourceId) return;
    executeMutation.mutate(
      { id: estId, sourceId },
      {
        onSuccess: (exec) => {
          setActiveExecId(exec.id);
          setActiveTab("results");
        },
      },
    );
  };

  const isRunning =
    activeExec?.status === "running" ||
    activeExec?.status === "queued" ||
    activeExec?.status === "pending";

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <Loader2 size={24} className="animate-spin text-text-muted" />
      </div>
    );
  }

  if (error || !estimation) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-center">
          <p className="text-critical">
            {t("analyses.auto.failedToLoadEstimationAnalysis_de376d")}
          </p>
          <button
            type="button"
            onClick={() => navigate("/analyses")}
            className="mt-4 text-sm text-text-muted hover:text-text-primary transition-colors"
          >
            {t("analyses.auto.backToAnalyses_cdf536")}
          </button>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-start justify-between gap-4">
        <div className="flex-1 min-w-0">
          <button
            type="button"
            onClick={() => navigate("/analyses")}
            className="inline-flex items-center gap-1 text-sm text-text-muted hover:text-text-primary transition-colors mb-3"
          >
            <ArrowLeft size={14} />
            {t("analyses.auto.analyses_86859f")}
          </button>
          <h1 className="text-2xl font-bold text-text-primary">
            {estimation.name}
          </h1>
          {estimation.description && (
            <p className="mt-1 text-sm text-text-muted">
              {estimation.description}
            </p>
          )}
          <div className="mt-2">
            <LifecycleHeaderControl
              entity="estimation-analyses"
              id={estimation.id}
              status={(estimation.status as LibraryStatus | null | undefined) ?? "active"}
              name={estimation.name}
              canEdit={
                useAuthStore.getState().user?.id === estimation.author_id ||
                useAuthStore.getState().isSuperAdmin()
              }
            />
          </div>
        </div>

        <div className="flex items-center gap-2 shrink-0">
          <HelpButton helpKey="estimation" />
          {/* Execute Controls */}
          <div className="flex items-center gap-2">
            <div className="relative">
              <Database
                size={12}
                className="absolute left-3 top-1/2 -translate-y-1/2 text-text-ghost"
              />
              <select
                value={sourceId ?? ""}
                onChange={(e) =>
                  setSourceId(Number(e.target.value) || null)
                }
                disabled={loadingSources}
                className={cn(
                  "appearance-none rounded-lg border border-border-default bg-surface-base pl-8 pr-8 py-2 text-sm",
                  "text-text-primary focus:border-accent focus:outline-none focus:ring-1 focus:ring-accent/30",
                )}
              >
                <option value="">{t("analyses.auto.source_f31bbd")}</option>
                {sources?.map((src) => (
                  <option key={src.id} value={src.id}>
                    {src.source_name}
                  </option>
                ))}
              </select>
              <ChevronDown
                size={12}
                className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-text-ghost"
              />
            </div>
            <button
              type="button"
              onClick={handleExecute}
              disabled={
                !sourceId ||
                executeMutation.isPending ||
                isRunning
              }
              className="inline-flex items-center gap-1.5 rounded-lg bg-success px-3 py-2 text-sm font-medium text-surface-base hover:bg-success-dark transition-colors disabled:opacity-50"
            >
              {executeMutation.isPending || isRunning ? (
                <Loader2 size={14} className="animate-spin" />
              ) : (
                <Play size={14} />
              )}
              {t("analyses.auto.execute_40cd01")}
            </button>
          </div>

          <button
            type="button"
            onClick={handleDelete}
            disabled={deleteMutation.isPending}
            className="inline-flex items-center gap-1.5 rounded-lg border border-border-default bg-surface-raised px-3 py-2 text-sm text-text-muted hover:text-critical hover:border-critical/30 transition-colors disabled:opacity-50"
          >
            {deleteMutation.isPending ? (
              <Loader2 size={14} className="animate-spin" />
            ) : (
              <Trash2 size={14} />
            )}
            {t("analyses.auto.delete_f2a6c4")}
          </button>
        </div>
      </div>

      {/* Tab navigation */}
      <div className="flex items-center gap-1 border-b border-border-default">
        {(
          [
            { key: "design" as const, label: t("analyses.auto.design_1afa74") },
            { key: "results" as const, label: t("analyses.auto.results_fd69c5") },
          ]
        ).map((tab) => (
          <button
            key={tab.key}
            type="button"
            onClick={() => setActiveTab(tab.key)}
            className={cn(
              "relative px-4 py-2.5 text-sm font-medium transition-colors",
              activeTab === tab.key
                ? "text-success"
                : "text-text-muted hover:text-text-secondary",
            )}
          >
            {tab.label}
            {activeTab === tab.key && (
              <div className="absolute bottom-0 left-0 right-0 h-0.5 bg-success" />
            )}
          </button>
        ))}
      </div>

      {/* Tab content */}
      {activeTab === "design" ? (
        <EstimationDesigner estimation={estimation} />
      ) : (
        <div className="space-y-6">
          {estimation.design_json.propensityScore?.enabled &&
            estimation.design_json.propensityScore.method === "iptw" && (
              <p
                role="alert"
                className="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-warning"
              >
                {t("analyses.auto.iPTWResultsUnadjusted_c07f3d")}
              </p>
            )}
          <EstimationResults execution={activeExec} />

          {/* Execution History */}
          {executions && executions.length > 0 && (
            <div>
              <h3 className="text-sm font-semibold text-text-primary mb-3">
                {t("analyses.auto.executionHistory_1e5b64")}
              </h3>
              <div className="rounded-lg border border-border-default bg-surface-raised overflow-hidden">
                <table className="w-full">
                  <thead>
                    <tr className="bg-surface-overlay">
                      <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        {t("analyses.auto.status_ec53a8")}
                      </th>
                      <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        {t("analyses.auto.source_f31bbd")}
                      </th>
                      <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        {t("analyses.auto.started_842855")}
                      </th>
                      <th className="px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        {t("analyses.auto.completed_07ca50")}
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    {executions.map((exec, i) => (
                      <tr
                        key={exec.id}
                        onClick={() => {
                          if (exec.status === "completed") {
                            setActiveExecId(exec.id);
                          }
                        }}
                        className={cn(
                          "border-t border-border-subtle transition-colors",
                          exec.status === "completed" &&
                            "cursor-pointer hover:bg-surface-overlay",
                          i % 2 === 0
                            ? "bg-surface-raised"
                            : "bg-surface-overlay",
                          selectedExecId === exec.id &&
                            "ring-1 ring-inset ring-success/30",
                        )}
                      >
                        <td className="px-4 py-3">
                          <ExecutionStatusBadge
                            status={exec.status}
                          />
                        </td>
                        <td className="px-4 py-3 text-xs text-text-muted">
                          {t("analyses.auto.source_1ec88c")}
                          {exec.source_id}
                        </td>
                        <td className="px-4 py-3 text-xs text-text-muted">
                          {exec.started_at
                            ? new Date(
                                exec.started_at,
                              ).toLocaleString()
                            : "--"}
                        </td>
                        <td className="px-4 py-3 text-xs text-text-muted">
                          {exec.completed_at
                            ? new Date(
                                exec.completed_at,
                              ).toLocaleString()
                            : "--"}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
