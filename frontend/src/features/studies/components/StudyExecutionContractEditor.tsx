import { useId, useState } from "react";
import { ClipboardCheck, Loader2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import { cn } from "@/lib/utils";
import type { useStudyDesignWorkbench } from "../hooks/useStudyDesignWorkbench";
import { useStudyAnalyses, useStudySites } from "../hooks/useStudies";
import type { StudyDesignVersion } from "../types/study";
import { arrayValue, isRecord, objectAt, textAt } from "./workbench/studyDesignWorkbenchHelpers";
import {
  availableSite, CONTRACT_FIELD, estimationAssets, hasEstimationPlan, hypotheses, initialReview,
  isPrimary, validateReview, verifiedEstimation, withExecutionContract, type ReviewDraft,
} from "./workbench/studyExecutionContract";

export type ContractWorkbench = Pick<ReturnType<typeof useStudyDesignWorkbench>,
  "slug" | "assets" | "selectedVersion" | "lockReadinessQuery" | "lockDesignVersion" | "versionsQuery"
  | "updateVersion" | "executionDraft" | "setExecutionDraft" | "lockEditsPending"
>;

function contractErrors(fields: Record<string, unknown>) {
  return Object.entries(fields)
    .filter(([field]) => field === CONTRACT_FIELD || field.startsWith(CONTRACT_FIELD + "."))
    .flatMap(([, messages]) => arrayValue(messages).filter((value): value is string => typeof value === "string"));
}

export function StudyExecutionContractEditor({ workbench: wb }: { workbench: ContractWorkbench }) {
  const { t } = useTranslation("app", { keyPrefix: "studies.executionReview" });
  const version = wb.selectedVersion;
  if (!version) return null;

  const readiness = wb.lockReadinessQuery.data;
  if (version.status === "locked" || version.locked_at) {
    const digest = textAt(version.provenance_json, "execution_contract_sha256") || readiness?.execution_contract_sha256;
    if (!digest) return null;
    return (
      <section className="min-w-56 rounded-lg border border-success/30 bg-success/5 p-4 text-xs">
        <h3 className="mb-1 font-semibold text-text-primary">{t("locked")}</h3>
        <code className="break-all text-text-secondary" dir="ltr">{digest}</code>
      </section>
    );
  }

  const rawPlan = version.normalized_spec_json?.validation_plan;
  const plan = objectAt(version.normalized_spec_json, "validation_plan");
  const saved = objectAt(plan, "execution_contract");
  const rejected = wb.lockDesignVersion.variables?.versionId === version.id
    ? objectAt(wb.lockDesignVersion.error, "response.data.errors") : {};
  const errors = contractErrors({ ...readiness?.execution_contract_errors, ...rejected });
  const estimates = estimationAssets(wb.assets);
  if (!errors.length && !("execution_contract" in plan) && !hasEstimationPlan(version) && !estimates.length) {
    return null;
  }
  if ((saved.version != null && saved.version !== 1)
    || (rawPlan != null && !isRecord(rawPlan) && !(Array.isArray(rawPlan) && !rawPlan.length))) {
    return <p role="alert" className="text-sm text-warning">{t("unsupported")}</p>;
  }
  if (!estimates.length || !estimates.every(verifiedEstimation)) {
    return <p role="status" className="text-xs text-warning">{t("unresolved")}</p>;
  }
  return <ReviewForm key={version.id} wb={wb} version={version} saved={saved} errors={[...new Set(errors)]} />;
}

const inputClass = "w-full min-w-0 rounded-md border border-border-default bg-surface-base px-3 py-2 text-sm text-text-primary focus:border-primary aria-[invalid=true]:border-critical";

function ReviewForm({ wb, version, saved, errors }: {
  wb: ContractWorkbench;
  version: StudyDesignVersion;
  saved: Record<string, unknown>;
  errors: string[];
}) {
  const { t } = useTranslation("app", { keyPrefix: "studies.executionReview" });
  const group = useId();
  const analyses = useStudyAnalyses(wb.slug);
  const [saveState, setSaveState] = useState<"idle" | "saving" | "failed">("idle");
  const pairs = hypotheses(wb.assets, analyses.data ?? [], saved);
  const draft = wb.executionDraft ?? initialReview(version, saved);
  const sites = useStudySites(draft.siteMode === "federated" ? wb.slug : null);
  const { invalid, needsS5, needsS6, complete } = validateReview(draft, pairs, sites.data ?? []);
  const saving = saveState === "saving" || wb.updateVersion.isPending;
  const stale = draft.updatedAt !== version.updated_at && !saving;
  const canSave = !!wb.executionDraft && complete && draft.reviewed && !stale && !saving
    && !analyses.isError && (draft.siteMode !== "federated" || !sites.isError);
  const unavailable = draft.siteIds.filter((siteId) => !sites.data?.some((site) => site.id === siteId && availableSite(site)));

  function change(fields: Partial<ReviewDraft>) {
    setSaveState("idle");
    wb.setExecutionDraft({ ...draft, reviewed: false, ...fields });
  }

  async function save() {
    if (!canSave) return;
    setSaveState("saving");
    try {
      await wb.updateVersion.mutateAsync({
        slug: wb.slug, sessionId: version.session_id, versionId: version.id,
        payload: { normalized_spec_json: withExecutionContract(version, draft, pairs) },
      });
      await Promise.all([
        wb.versionsQuery.refetch({ throwOnError: true }),
        wb.lockReadinessQuery.refetch({ throwOnError: true }),
      ]);
      wb.setExecutionDraft((current) => current?.versionId === version.id ? null : current);
      wb.lockDesignVersion.reset();
      setSaveState("idle");
    } catch {
      setSaveState("failed");
    }
  }

  return (
    <section aria-labelledby={group} className="flex min-w-56 flex-col gap-4 rounded-lg border border-border-default bg-surface-raised p-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h3 id={group} className="m-0 flex items-center gap-2 text-sm font-semibold text-text-primary">
          <ClipboardCheck size={16} className="shrink-0 text-success" aria-hidden />{t("title")}
        </h3>
        {complete && saved.primaries_reviewed === true && !wb.executionDraft && !errors.length && (
          <span className="rounded border border-success/30 bg-success/5 px-2 py-1 text-xs text-success" role="status">{t("saved")}</span>
        )}
      </header>
      {errors.length > 0 && (
        <div role="alert" className="break-words rounded-md border border-warning/30 bg-warning/5 p-3 text-xs text-warning">
          <ul className="m-0 list-inside list-disc space-y-1">
            {errors.map((message) => <li key={message}>{message}</li>)}
          </ul>
        </div>
      )}
      {analyses.isLoading ? <p role="status" className="text-xs text-text-muted">{t("loading")}</p> : analyses.isError || !pairs.length ? (
        <div className="flex flex-wrap items-center gap-2 text-xs text-warning">
          <span>{t("unresolved")}</span>
          <button type="button" className="btn btn-sm" onClick={() => void analyses.refetch()}>{t("retry")}</button>
        </div>
      ) : (
        <fieldset disabled={saving || wb.lockDesignVersion.isPending || stale} className="min-w-0 space-y-4">
          <fieldset className="min-w-0 space-y-2">
            <legend className="text-xs font-medium text-text-secondary">{t("choose")}</legend>
            {pairs.map((pair) => {
              const chosen = isPrimary(pair, draft);
              return (
                <label key={pair.contrast.key + ":" + pair.outcome.key} className={cn(
                  "flex cursor-pointer flex-wrap items-center gap-2 rounded-md border p-3 text-xs focus-within:ring-2 focus-within:ring-primary",
                  chosen ? "border-success/50 bg-success/5" : "border-border-default hover:bg-surface-elevated",
                )}>
                  <input type="radio" name={group} checked={chosen} className="shrink-0 accent-current"
                    onChange={() => change({ primaryContrast: pair.contrast.key, primaryOutcome: pair.outcome.key })} />
                  <span className="min-w-0 flex-1 basis-40 break-words">
                    <span className="block font-medium text-text-primary">{pair.analysis}</span>
                    <span className="block text-text-muted">{pair.comparison}</span>
                    <span className="mt-1 block font-medium text-text-secondary">{t("outcome", { name: pair.label })}</span>
                  </span>
                  {!invalid.primary && <span className={chosen ? "font-semibold text-success" : "text-text-muted"}>{t(chosen ? "primary" : "secondary")}</span>}
                </label>
              );
            })}
          </fieldset>
          <fieldset className="min-w-0 space-y-2">
            <legend className="text-xs font-medium text-text-secondary">{t("scope")}</legend>
            <div className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-text-primary">
              {(["single_source", "federated"] as const).map((mode) => (
                <label key={mode} className="flex items-center gap-2">
                  <input type="radio" name={group + "-scope"} checked={draft.siteMode === mode}
                    onChange={() => change({ siteMode: mode, siteIds: [] })} />
                  {t(mode)}
                </label>
              ))}
            </div>
            {draft.siteMode === "federated" && (
              <div className="flex flex-col gap-2 rounded-md border border-border-default p-3 text-xs text-text-secondary">
                <p className="m-0 text-text-muted">{t("requiredSites")}</p>
                {sites.isLoading ? <span role="status">{t("loading")}</span> : sites.isError ? (
                  <button type="button" className="btn btn-sm" onClick={() => void sites.refetch()}>{t("retry")}</button>
                ) : (
                  <>
                    {sites.data?.filter(availableSite).map((site) => (
                      <label key={site.id} className="flex items-center gap-2 break-words">
                        <input type="checkbox" checked={draft.siteIds.includes(site.id)} onChange={(e) => change({
                          siteIds: e.target.checked ? [...draft.siteIds, site.id] : draft.siteIds.filter((value) => value !== site.id),
                        })} />
                        {site.source?.source_name} #{site.id}
                      </label>
                    ))}
                    {unavailable.map((siteId) => (
                      <button key={siteId} type="button" className="btn btn-sm text-warning"
                        onClick={() => change({ siteIds: draft.siteIds.filter((value) => value !== siteId) })}>
                        {t("removeSite", { id: siteId })}
                      </button>
                    ))}
                    {!sites.data?.some(availableSite) && <p className="m-0 text-warning">{t("noSites")}</p>}
                  </>
                )}
              </div>
            )}
          </fieldset>
          <div className="grid min-w-0 grid-cols-[repeat(auto-fit,minmax(min(100%,15rem),1fr))] gap-3">
            {(["auc", "smd", "equipoise", "controls"] as const).map((name) => (
              <label key={name} className="min-w-0 space-y-1 text-xs text-text-secondary">
                <span className="block">{t(name)}</span>
                <input className={inputClass} type="number" step={name === "controls" ? 1 : "any"}
                  aria-invalid={invalid[name]} value={draft[name]} onChange={(e) => change({ [name]: e.target.value })} />
              </label>
            ))}
          </div>
          {(["s5Reason", "s6Reason"] as const).map((name) => (
            ((name === "s5Reason" ? needsS5 : needsS6) || draft[name]) && (
              <label key={name} className="block space-y-1 text-xs text-text-secondary">
                <span>{t(name)}</span>
                <textarea rows={2} className={inputClass} aria-invalid={invalid[name]}
                  value={draft[name]} onChange={(e) => change({ [name]: e.target.value })} />
              </label>
            )
          ))}
          <label className="flex items-start gap-2 text-xs leading-5 text-text-secondary">
            <input type="checkbox" className="mt-1" disabled={!complete} checked={complete && draft.reviewed}
              onChange={(e) => change({ reviewed: e.target.checked })} />
            {t("confirm")}
          </label>
        </fieldset>
      )}
      {stale && <p className="text-xs text-warning" role="alert">{t("stale")}</p>}
      {saveState === "failed" && <p className="text-xs text-critical" role="alert">{t("failed")}</p>}
      {wb.executionDraft && (
        <div className="flex flex-wrap items-center gap-2 border-t border-border-default pt-3">
          <span className="me-auto text-xs text-warning" role="status">{t("unsaved")}</span>
          <button type="button" disabled={saving} className="btn btn-sm" onClick={() => {
            wb.setExecutionDraft(null);
            setSaveState("idle");
          }}>{t("discard")}</button>
          <button type="button" className="btn btn-primary btn-sm" disabled={!canSave} onClick={() => void save()}>
            {saving && <Loader2 size={14} className="animate-spin" aria-hidden />}{t("save")}
          </button>
        </div>
      )}
    </section>
  );
}
