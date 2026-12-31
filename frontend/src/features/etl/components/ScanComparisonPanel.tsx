import { useEffect, useState } from "react";
import { ArrowLeft, ArrowRightLeft, CalendarDays, Database } from "lucide-react";
import { useTranslation } from "react-i18next";
import { Modal } from "@/components/ui/Modal";
import { useSources } from "@/features/data-sources/hooks/useSources";
import {
  useComparisonHistory,
  useComparisonProjects,
  type ScanEntity,
} from "../hooks/useProfilerData";
import { ScanComparisonView } from "./ScanComparisonView";

export interface ComparisonPreset {
  projectId: number | null;
  currentId: number | null;
  baselineId: number | null;
}

interface Selection {
  entity: ScanEntity | null;
  scanId: number | null;
}

interface Choice extends ScanEntity {
  name: string;
}

const selectClass = "w-full min-w-0 truncate rounded-lg border border-border-default bg-surface-overlay py-2 ps-9 pe-5 text-sm text-text-primary focus:border-accent disabled:opacity-60";
const linkClass = "text-xs font-medium text-accent hover:underline disabled:opacity-50";

function ScanPicker({
  side, selection, otherId, choices, onChange,
}: {
  side: "current" | "baseline";
  selection: Selection;
  otherId: number | null;
  choices: Choice[];
  onChange: (selection: Selection) => void;
}) {
  const { t, i18n } = useTranslation("app", { keyPrefix: "etl.profiler.comparison" });
  const { entity, scanId } = selection;
  const history = useComparisonHistory(entity);
  const scans = history.data?.pages.flatMap((page) => page.data) ?? [];
  const selectedKey = entity ? `${entity.kind}:${entity.id}` : "";
  const role = t(side);
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: "medium", timeStyle: "short" });
  const empty = history.isSuccess && !scans.length;

  return (
    <fieldset className="min-w-0 flex-1 space-y-2">
      <legend className="text-sm font-semibold text-text-primary">{role}</legend>
      <div className="relative">
        <Database size={15} aria-hidden className="pointer-events-none absolute start-3 top-3 text-text-muted" />
        <select
          aria-label={`${role} · ${t("origin")}`}
          className={selectClass}
          value={selectedKey}
          onChange={(event) => {
            const choice = choices.find((item) => `${item.kind}:${item.id}` === event.target.value);
            onChange({ entity: choice ? { kind: choice.kind, id: choice.id } : null, scanId: null });
          }}
        >
          <option value="">{t("origin")}</option>
          {(["project", "source"] as const).map((kind) => {
            const items = choices.filter((item) => item.kind === kind);
            if (!items.length) return null;
            return (
              <optgroup key={kind} label={t(kind)}>
                {items.map((item) => (
                  <option key={item.id} value={`${kind}:${item.id}`}>{item.name}</option>
                ))}
              </optgroup>
            );
          })}
        </select>
      </div>
      <div className="relative">
        <CalendarDays size={15} aria-hidden className="pointer-events-none absolute start-3 top-3 text-text-muted" />
        <select
          aria-label={`${role} · ${t("scan")}`}
          className={selectClass}
          disabled={!scans.length}
          value={scanId ?? ""}
          onChange={(event) => onChange({ entity, scanId: Number(event.target.value) || null })}
        >
          <option value="">{history.isLoading ? t("loading") : empty ? t("noScans") : t("scan")}</option>
          {scans.map((scan) => (
            <option key={scan.id} value={scan.id} disabled={scan.id === otherId}>
              #{scan.id} · {dateFormat.format(new Date(scan.created_at))} · {scan.overall_grade ?? "—"}
            </option>
          ))}
        </select>
      </div>
      {history.isError ? (
        <p role="alert" className="text-xs text-critical">
          {t("historyError")}{" "}
          <button type="button" className={linkClass} onClick={() => history.isFetchNextPageError
            ? history.fetchNextPage() : history.refetch()}>{t("retry")}</button>
        </p>
      ) : history.hasNextPage && (
        <button type="button" className={linkClass} disabled={history.isFetchingNextPage}
          onClick={() => history.fetchNextPage()}>
          {history.isFetchingNextPage ? t("loading") : t("older")}
        </button>
      )}
    </fieldset>
  );
}

export function ScanComparisonPanel({ preset, onClose }: { preset: ComparisonPreset; onClose: () => void }) {
  const { t } = useTranslation("app", { keyPrefix: "etl.profiler.comparison" });
  const [compact, setCompact] = useState(() => window.matchMedia?.("(max-width: 767px)").matches ?? false);
  useEffect(() => {
    const query = window.matchMedia?.("(max-width: 767px)");
    if (!query) return;
    const update = () => setCompact(query.matches);
    query.addEventListener("change", update);
    return () => query.removeEventListener("change", update);
  }, []);
  const sources = useSources();
  const projects = useComparisonProjects();
  const choices: Choice[] = [
    ...(projects.data?.pages.flatMap((page) => page.projects) ?? [])
      .map(({ id, name }) => ({ kind: "project" as const, id, name })),
    ...(sources.data ?? []).map(({ id, source_name }) => ({ kind: "source" as const, id, name: source_name })),
  ];
  const project: ScanEntity | null = preset.projectId ? { kind: "project", id: preset.projectId } : null;
  const [baseline, setBaseline] = useState<Selection>({ entity: project, scanId: preset.baselineId });
  const [current, setCurrent] = useState<Selection>({ entity: project, scanId: preset.currentId });
  const pending = projects.isLoading || sources.isLoading;
  const failed = projects.isError || sources.isError;

  const content = (
    <div className="@container space-y-4">
      <div className="space-y-3 md:rounded-xl md:border md:border-border-default md:bg-surface-raised md:p-5">
        <div className="flex flex-col gap-3 @xl:flex-row @xl:gap-5">
          <ScanPicker side="baseline" selection={baseline} otherId={current.scanId} choices={choices} onChange={setBaseline} />
          <button
            type="button"
            onClick={() => { setCurrent(baseline); setBaseline(current); }}
            disabled={!baseline.entity && !current.entity}
            aria-label={t("swap")}
            title={t("swap")}
            className="self-center rounded-full border border-border-default bg-surface-overlay p-2.5 text-accent hover:border-accent disabled:opacity-40"
          >
            <ArrowRightLeft size={18} className="rotate-90 @xl:rotate-0" />
          </button>
          <ScanPicker side="current" selection={current} otherId={baseline.scanId} choices={choices} onChange={setCurrent} />
        </div>
        {pending && <p role="status" className="text-xs text-text-muted">{t("loading")}</p>}
        {failed && (
          <p role="alert" className="text-xs text-critical">
            {t("originsError")}{" "}
            <button
              type="button"
              className={linkClass}
              onClick={() => {
                if (sources.isError) void sources.refetch();
                if (projects.isError) {
                  if (projects.isFetchNextPageError) void projects.fetchNextPage();
                  else void projects.refetch();
                }
              }}
            >{t("retry")}</button>
          </p>
        )}
        {!pending && !failed && !choices.length && (
          <p role="status" className="text-xs text-text-muted">{t("noOrigins")}</p>
        )}
        {projects.hasNextPage && !projects.isFetchNextPageError && (
          <button type="button" className={linkClass} disabled={projects.isFetchingNextPage}
            onClick={() => projects.fetchNextPage()}>
            {projects.isFetchingNextPage ? t("loading") : t("moreProjects")}
          </button>
        )}
      </div>
      <ScanComparisonView
        key={`${baseline.scanId}:${current.scanId}`}
        baselineId={baseline.scanId}
        currentId={current.scanId}
      />
    </div>
  );

  // The permanent application sidebar leaves too little room on a phone.
  if (compact) {
    return <Modal open size="full" title={t("title")} onClose={onClose}>{content}</Modal>;
  }
  return (
    <div className="space-y-5">
      <div>
        <button type="button" onClick={onClose} className="mb-2 inline-flex items-center gap-1.5 text-sm text-text-muted hover:text-text-primary">
          <ArrowLeft size={15} className="rtl:rotate-180" /> {t("back")}
        </button>
        <h1 className="text-2xl font-bold text-text-primary">{t("title")}</h1>
      </div>
      {content}
    </div>
  );
}
