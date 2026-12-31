import { useState } from "react";
import { Clock, ChevronUp, ChevronDown, Trash2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import { cn } from "@/lib/utils";
import { scoreToGrade } from "../lib/profiler-utils";
import type { ProfileSummary } from "../api";

// Grade letter → approximate numeric score for display badge
function gradeToScore(grade: string): number {
  switch (grade.toUpperCase()) {
    case "A": return 0.02;
    case "B": return 0.10;
    case "C": return 0.22;
    case "D": return 0.40;
    case "F": return 0.60;
    default: return 0.50;
  }
}

export function ScanHistorySidebar({
  profiles,
  onSelect,
  onDelete,
  onCompare,
  selectedId,
}: {
  profiles: ProfileSummary[];
  onSelect: (profile: ProfileSummary) => void;
  onDelete: (profileId: number) => void;
  onCompare?: (currentId: number, baselineId: number | null) => void;
  selectedId: number | null;
}) {
  const { t } = useTranslation("app");
  const [expanded, setExpanded] = useState(true);
  const [compareIds, setCompareIds] = useState<Set<number>>(new Set());

  if (profiles.length === 0) return null;

  const selected = profiles
    .filter((profile) => compareIds.has(profile.id))
    .sort((a, b) => Date.parse(b.created_at) - Date.parse(a.created_at) || b.id - a.id);

  return (
    <div className="rounded-lg border border-border-default bg-surface-raised overflow-hidden">
      <button
        type="button"
        onClick={() => setExpanded((p) => !p)}
        className="w-full flex items-center gap-2 px-4 py-3 bg-surface-overlay border-b border-border-default text-left"
      >
        <Clock size={14} className="text-text-muted" />
        <span className="flex-1 text-sm font-medium text-text-primary">
          {t("etl.profiler.history.title")}
        </span>
        <span className="text-[11px] text-text-ghost">{profiles.length}</span>
        {expanded ? (
          <ChevronUp size={14} className="text-text-muted" />
        ) : (
          <ChevronDown size={14} className="text-text-muted" />
        )}
      </button>

      {expanded && (
        <div className="max-h-[400px] overflow-y-auto">
          {onCompare && selected.length > 0 && (
            <div className="sticky top-0 z-10 bg-surface-raised px-3 py-2 border-b border-border-default">
              <button
                type="button"
                onClick={() => {
                  onCompare(selected[0].id, selected[1]?.id ?? null);
                  setCompareIds(new Set());
                }}
                className="w-full py-2 bg-teal-600 hover:bg-teal-500 text-white text-sm rounded-lg font-medium transition-colors"
              >
                {selected.length === 2
                  ? t("etl.profiler.history.compareSelected")
                  : t("etl.profiler.comparison.compareAgainst")}
              </button>
            </div>
          )}
          {profiles.map((profile) => {
            const grade = scoreToGrade(gradeToScore(profile.overall_grade ?? ""));
            return (
              <div
                key={profile.id}
                className={cn(
                  "flex items-center gap-3 px-4 py-2.5 border-b border-border-subtle cursor-pointer hover:bg-surface-overlay transition-colors",
                  selectedId === profile.id && "bg-surface-overlay border-l-2 border-l-primary",
                )}
                onClick={() => onSelect(profile)}
              >
                {onCompare && (
                  <input
                    type="checkbox"
                    aria-label={`${t("etl.profiler.history.selectForComparison")} #${profile.id}`}
                    checked={compareIds.has(profile.id)}
                    disabled={selected.length === 2 && !compareIds.has(profile.id)}
                    onClick={(e) => e.stopPropagation()}
                    onChange={(e) => {
                      const next = new Set(selected.map(({ id }) => id));
                      if (e.target.checked) next.add(profile.id);
                      else next.delete(profile.id);
                      setCompareIds(next);
                    }}
                    className="w-4 h-4 rounded border-border-hover bg-transparent accent-teal-500 shrink-0 disabled:opacity-40"
                    title={t("etl.profiler.history.selectForComparison")}
                  />
                )}
                <span
                  className="w-5 h-5 rounded flex items-center justify-center text-[10px] font-bold shrink-0"
                  style={{ backgroundColor: grade.bg, color: grade.color }}
                >
                  {profile.overall_grade}
                </span>
                <div className="flex-1 min-w-0">
                  <p className="text-xs font-medium text-text-primary truncate">
                    {t("etl.profiler.history.summary", {
                      count: profile.table_count,
                      grade: profile.overall_grade,
                    })}
                  </p>
                  <p className="text-[10px] text-text-ghost">
                    {t("etl.profiler.history.timestampDuration", {
                      timestamp: new Date(profile.created_at).toLocaleString(),
                      seconds: Number(profile.scan_time_seconds).toFixed(1),
                    })}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    onDelete(profile.id);
                  }}
                  className="p-1 rounded hover:bg-surface-accent text-text-ghost hover:text-critical transition-colors"
                  title={t("etl.profiler.history.deleteScan")}
                >
                  <Trash2 size={12} />
                </button>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
