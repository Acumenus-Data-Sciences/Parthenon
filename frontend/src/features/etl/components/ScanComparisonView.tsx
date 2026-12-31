import { useState, type ReactNode } from "react";
import {
  AlertTriangle, ArrowRight, ChartNoAxesColumn, CheckCircle2, GitCompareArrows,
  ListFilter, Loader2, TableProperties, TrendingDown, TrendingUp,
} from "lucide-react";
import { useTranslation } from "react-i18next";
import { cn } from "@/lib/utils";
import type { CrossComparison } from "../api";
import { useCrossComparison } from "../hooks/useProfilerData";

const groups = [
  { key: "regressions", icon: TrendingDown, color: "text-critical" },
  { key: "improvements", icon: TrendingUp, color: "text-success" },
  { key: "schema_changes", icon: TableProperties, color: "text-info" },
  { key: "vocabulary_changes", icon: ListFilter, color: "text-accent" },
  { key: "distribution_changes", icon: ChartNoAxesColumn, color: "text-accent" },
] as const;
type Group = typeof groups[number]["key"];

function ComparisonResults({
  comparison: { data, baseline_label, current_label }, baselineId, currentId,
}: {
  comparison: CrossComparison;
  currentId: number;
  baselineId: number;
}) {
  const { t, i18n } = useTranslation("app", { keyPrefix: "etl.profiler.comparison" });
  const { t: app } = useTranslation("app");
  const [group, setGroup] = useState<Group>(() =>
    groups.find(({ key }) => data[key]?.length)?.key ?? "regressions",
  );
  const { grade_change: grades, row_count_delta: rows, compared_distributions: compared } = data.summary;
  const number = new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 2 });
  const signed = new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 2, signDisplay: "exceptZero" });
  const percent = new Intl.NumberFormat(i18n.language, { style: "percent", maximumFractionDigits: 2 });
  const share = (value: number) => percent.format(value / 100);
  const isQuality = group === "regressions" || group === "improvements";
  const sampled = group === "vocabulary_changes" || group === "distribution_changes";
  const count = data[group]?.length ?? 0;

  function cells(index: number): ReactNode[] {
    switch (group) {
      case "regressions":
      case "improvements": {
        const change = data[group][index];
        const nulls = change.metric === "null_pct";
        const format = nulls ? share : number.format;
        return [
          t(change.metric), format(change.baseline), format(change.current),
          <span className={group === "regressions" ? "text-critical" : "text-success"}>
            {nulls ? t("points", { value: signed.format(change.delta) }) : signed.format(change.delta)}
          </span>,
        ];
      }
      case "schema_changes": {
        const change = data.schema_changes[index];
        return [
          t("dataType"), change.change === "added" ? "—" : change.baseline_type ?? change.type,
          change.change === "removed" ? "—" : change.current_type ?? change.type, t(change.change),
        ];
      }
      case "vocabulary_changes": {
        const change = data.vocabulary_changes[index];
        return [
          t("values"), number.format(change.baseline), number.format(change.current),
          t("addedRemoved", { added: number.format(change.added), removed: number.format(change.removed) }),
        ];
      }
      case "distribution_changes": {
        const change = data.distribution_changes[index];
        return [
          t("topShare"), share(change.baseline_top_pct), share(change.current_top_pct),
          <div className="flex items-center justify-end gap-2">
            <div aria-hidden className="h-1.5 w-16 overflow-hidden rounded-full bg-surface-overlay">
              <div className="h-full bg-accent" style={{ width: `${change.total_variation_pct}%` }} />
            </div>
            {share(change.total_variation_pct)}
          </div>,
        ];
      }
    }
  }

  const headings = ["field", "metric", "baseline", "current", group === "distribution_changes" ? "variation" : "change"];
  return (
    <section aria-label={t("title")} className="@container space-y-4">
      <div className="grid gap-4 rounded-xl border border-border-default bg-surface-raised p-4 text-sm @md:grid-cols-2 @3xl:grid-cols-[2fr_1fr_2fr]">
        <div className="min-w-0 space-y-1 @md:col-span-2 @3xl:col-span-1">
          <p className="text-xs font-medium text-text-muted">{t("baseline")} → {t("current")}</p>
          <p className="flex flex-wrap items-center gap-2 break-all font-medium text-text-primary">
            <bdi>{baseline_label} #{baselineId}</bdi>
            <ArrowRight size={15} className="shrink-0 text-text-muted rtl:rotate-180" />
            <bdi>{current_label} #{currentId}</bdi>
          </p>
        </div>
        <div className="space-y-1">
          <p className="text-xs font-medium text-text-muted">{app("etl.profiler.metrics.grade")}</p>
          <p className="flex items-center gap-2 font-semibold text-text-primary">
            {grades.baseline ?? "—"} <ArrowRight size={15} className="text-text-muted rtl:rotate-180" /> {grades.current ?? "—"}
          </p>
        </div>
        <div className="space-y-1">
          <p className="text-xs font-medium text-text-muted">{app("etl.profiler.metrics.totalRows")}</p>
          <p className="flex flex-wrap items-center gap-2 font-semibold tabular-nums text-text-primary">
            {rows.baseline == null ? "—" : number.format(rows.baseline)}
            <ArrowRight size={15} className="text-text-muted rtl:rotate-180" />
            {rows.current == null ? "—" : number.format(rows.current)}
            {rows.delta_pct != null && (
              <bdi className="rounded bg-surface-overlay px-1.5 text-xs font-medium text-text-secondary">
                {signed.format(rows.delta_pct)}%
              </bdi>
            )}
          </p>
        </div>
      </div>

      <div className="grid grid-cols-2 gap-2 @md:grid-cols-3 @2xl:grid-cols-5">
        {groups.map(({ key, icon: Icon, color }) => (
          <button
            key={key}
            type="button"
            aria-pressed={group === key}
            onClick={() => setGroup(key)}
            className={cn(
              "flex min-w-0 flex-col gap-2 rounded-lg border px-3 py-3 text-start text-xs font-medium text-text-secondary transition-colors hover:bg-surface-overlay",
              group === key ? "border-accent bg-surface-overlay" : "border-border-default bg-surface-raised",
            )}
          >
            <span className="flex w-full items-center justify-between gap-2">
              <span className="text-xl font-semibold tabular-nums text-text-primary">{data[key]?.length ?? "—"}</span>
              <Icon size={17} className={color} />
            </span>
            <span className="[overflow-wrap:anywhere]">{t(key)}</span>
          </button>
        ))}
      </div>

      <div className="overflow-hidden rounded-xl border border-border-default bg-surface-raised">
        <div className="space-y-1 px-4 py-4">
          <h2 className="text-sm font-semibold text-text-primary">{t(group)}</h2>
          {isQuality && <p className="text-xs text-text-muted">{t("thresholds")}</p>}
          {sampled && !!compared && (
            <p className="text-xs text-text-muted">{t("sampleHint", { fields: number.format(compared) })}</p>
          )}
          {group === "distribution_changes" && !!compared && (
            <p className="text-xs text-text-muted">{t("variationHint")}</p>
          )}
        </div>
        {count === 0 ? (
          <p role="status" className="flex items-center justify-center gap-2 border-t border-border-subtle px-4 py-10 text-sm text-text-muted">
            {sampled && !compared ? t("noSamples") : (
              <><CheckCircle2 size={16} className="text-success" /> {t("noChanges")}</>
            )}
          </p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-text-secondary">
              <caption className="sr-only">{t(group)}</caption>
              <thead className="bg-surface-overlay text-xs text-text-muted @max-xl:sr-only">
                <tr>
                  {headings.map((heading, i) => (
                    <th key={heading} scope="col" className={cn("px-4 py-2.5 font-medium", i < 2 ? "text-start" : "text-end")}>
                      {t(heading)}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-border-subtle">
                {data[group].map(({ table, column }, index) => (
                  <tr key={`${group}-${index}`} className="hover:bg-surface-overlay @max-xl:flex @max-xl:flex-col @max-xl:pb-2">
                    <th scope="row" className="max-w-xs px-4 py-3 text-start font-mono text-xs font-medium text-text-primary [overflow-wrap:anywhere] @max-xl:max-w-none @max-xl:bg-surface-overlay">
                      <bdi><span className="text-text-muted">{table}.</span><wbr />{column}</bdi>
                    </th>
                    {cells(index).map((cell, i) => (
                      <td key={headings[i + 1]} className={cn(
                        "px-4 py-3 tabular-nums @max-xl:flex @max-xl:flex-wrap @max-xl:items-center @max-xl:justify-between @max-xl:gap-2 @max-xl:py-1.5",
                        i === 0 ? "text-start" : "text-end",
                      )}>
                        <span aria-hidden className="text-xs text-text-muted @xl:hidden">{t(headings[i + 1])}</span>
                        {cell}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </section>
  );
}

export function ScanComparisonView({ currentId, baselineId }: { currentId: number | null; baselineId: number | null }) {
  const { t } = useTranslation("app", { keyPrefix: "etl.profiler.comparison" });
  const comparison = useCrossComparison(currentId, baselineId);
  const statusClass = "flex items-center justify-center gap-3 rounded-xl border border-border-default bg-surface-raised px-5 py-12 text-sm text-text-muted";

  if (currentId === null || baselineId === null || baselineId === currentId) {
    return <p role="status" className={statusClass}><GitCompareArrows size={20} />{t("choose")}</p>;
  }
  if (comparison.isError) {
    return (
      <div role="alert" className={statusClass}>
        <AlertTriangle size={18} className="shrink-0 text-critical" />
        {t("compareError")}
        <button type="button" className="font-medium text-accent hover:underline" onClick={() => comparison.refetch()}>
          {t("retry")}
        </button>
      </div>
    );
  }
  if (comparison.isPending) {
    return <p role="status" className={statusClass}><Loader2 size={18} className="animate-spin" />{t("loading")}</p>;
  }
  return <ComparisonResults comparison={comparison.data} currentId={currentId} baselineId={baselineId} />;
}
