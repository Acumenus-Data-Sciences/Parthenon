import { useQuery, useMutation, useQueryClient, type QueryClient } from "@tanstack/react-query";
import { isAxiosError } from "axios";
import type {
  StudyCreatePayload,
  StudyUpdatePayload,
  StudySite,
  StudyTeamMember,
  StudyCohort,
  StudyMilestone,
  StudyArtifact,
} from "../types/study";
import {
  listStudies,
  getStudy,
  getStudyStats,
  createStudy,
  updateStudy,
  deleteStudy,
  listStudyAnalyses,
  addStudyAnalysis,
  removeStudyAnalysis,
  executeAllStudyAnalyses,
  getStudyProgress,
  transitionStudy,
  getAllowedTransitions,
  listStudySites,
  createStudySite,
  updateStudySite,
  deleteStudySite,
  listStudyTeam,
  addStudyTeamMember,
  updateStudyTeamMember,
  removeStudyTeamMember,
  listStudyCohorts,
  addStudyCohort,
  updateStudyCohort,
  removeStudyCohort,
  listStudyMilestones,
  createStudyMilestone,
  updateStudyMilestone,
  deleteStudyMilestone,
  listStudyArtifacts,
  createStudyArtifact,
  updateStudyArtifact,
  deleteStudyArtifact,
  launchStudyArtifactShinyApp,
  launchStudyResultShinyApp,
  listStudyActivity,
  listStudyResults,
  updateStudyResult,
  listStudySyntheses,
  createStudySynthesis,
  deleteStudySynthesis,
  composeStudyManuscript,
  exportStudyManuscript,
  createManuscriptDraft,
  listStudyDesignSessions,
  createStudyDesignSession,
  listStudyDesignVersions,
  listStudyDesignAssets,
  generateStudyDesignIntent,
  importStudyDesignProtocol,
  importProtocolAsNewStudy,
  importExistingStudyDesign,
  updateStudyDesignVersion,
  critiqueStudyDesignVersion,
  recommendStudyPhenotypes,
  draftStudyConceptSets,
  verifyStudyConceptSetDraft,
  verifyStudyConceptSetDrafts,
  updateStudyConceptSetDraft,
  materializeStudyConceptSetDraft,
  reviewStudyDesignAsset,
  draftStudyCohorts,
  getStudyCohortReadiness,
  verifyStudyCohortDraft,
  updateStudyCohortDraft,
  materializeStudyCohortDraft,
  linkStudyCohortDraft,
  runStudyFeasibility,
  draftStudyAnalysisPlans,
  verifyStudyAnalysisPlan,
  materializeStudyAnalysisPlan,
  acceptStudyDesignVersion,
  getStudyDesignLockReadiness,
  getStudyDesignGuidance,
  lockStudyDesignVersion,
} from "../api/studyApi";

// ---------------------------------------------------------------------------
// Query hooks
// ---------------------------------------------------------------------------

export function useStudies(page?: number, search?: string, filters?: { status?: string; study_type?: string; phase?: string }) {
  return useQuery({
    queryKey: ["studies", { page, search, ...filters }],
    queryFn: () => listStudies({ page, search: search || undefined, ...filters }),
  });
}

export function useAllStudies() {
  return useQuery({
    queryKey: ["studies", "all"],
    queryFn: () => listStudies({ per_page: 200 }),
    staleTime: 30_000,
  });
}

export function useStudyStats() {
  return useQuery({
    queryKey: ["studies", "stats"],
    queryFn: getStudyStats,
  });
}

export function useStudy(idOrSlug: number | string | null) {
  return useQuery({
    queryKey: ["studies", idOrSlug],
    queryFn: () => getStudy(idOrSlug!),
    enabled: idOrSlug != null && idOrSlug !== "",
  });
}

export function useStudyAnalyses(slugOrId: string | number | null) {
  return useQuery({
    queryKey: ["studies", slugOrId, "analyses"],
    queryFn: () => listStudyAnalyses(slugOrId!),
    enabled: slugOrId != null && slugOrId !== "",
  });
}

export function useStudyProgress(slugOrId: string | number | null) {
  return useQuery({
    queryKey: ["studies", slugOrId, "progress"],
    queryFn: () => getStudyProgress(slugOrId!),
    enabled: slugOrId != null && slugOrId !== "",
    refetchInterval: (query) => {
      const status = query.state.data?.overall_status;
      if (status === "running" || status === "pending") {
        return 3000;
      }
      return false;
    },
  });
}

// ---------------------------------------------------------------------------
// Mutation hooks
// ---------------------------------------------------------------------------

export function useCreateStudy() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: StudyCreatePayload) => createStudy(payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["studies"] });
    },
  });
}

export function useUpdateStudy() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      idOrSlug,
      payload,
    }: {
      idOrSlug: number | string;
      payload: StudyUpdatePayload;
    }) => updateStudy(idOrSlug, payload),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.idOrSlug],
      });
      queryClient.invalidateQueries({ queryKey: ["studies"] });
    },
  });
}

export function useDeleteStudy() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (idOrSlug: number | string) => deleteStudy(idOrSlug),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["studies"] });
    },
  });
}

export function useAddStudyAnalysis() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      slug,
      payload,
    }: {
      slug: string;
      payload: { analysis_type: string; analysis_id: number };
    }) => addStudyAnalysis(slug, payload),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug, "analyses"],
      });
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug],
      });
    },
  });
}

export function useRemoveStudyAnalysis() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      slug,
      entryId,
    }: {
      slug: string;
      entryId: number;
    }) => removeStudyAnalysis(slug, entryId),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug, "analyses"],
      });
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug],
      });
    },
  });
}

export function useExecuteAllStudyAnalyses() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      slug,
      sourceId,
    }: {
      slug: string;
      sourceId: number;
    }) => executeAllStudyAnalyses(slug, sourceId),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug, "progress"],
      });
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug, "analyses"],
      });
      queryClient.invalidateQueries({
        queryKey: ["studies", variables.slug],
      });
    },
  });
}

// ---------------------------------------------------------------------------
// Study Design Compiler
// ---------------------------------------------------------------------------

export function useStudyDesignSessions(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions"],
    queryFn: () => listStudyDesignSessions(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useStudyDesignVersions(slug: string | null, sessionId: number | null) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions", sessionId, "versions"],
    queryFn: () => listStudyDesignVersions(slug!, sessionId!),
    enabled: slug != null && slug !== "" && sessionId != null,
  });
}

export function useStudyDesignAssets(slug: string | null, sessionId: number | null, params?: { version_id?: number }) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions", sessionId, "assets", params],
    queryFn: () => listStudyDesignAssets(slug!, sessionId!, params),
    enabled: slug != null && slug !== "" && sessionId != null,
  });
}

export function useStudyCohortReadiness(slug: string | null, sessionId: number | null, versionId: number | null) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "cohorts", "readiness"],
    queryFn: () => getStudyCohortReadiness(slug!, sessionId!, versionId!),
    enabled: slug != null && slug !== "" && sessionId != null && versionId != null,
  });
}

export function useStudyDesignLockReadiness(slug: string | null, sessionId: number | null, versionId: number | null) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "lock-readiness"],
    queryFn: () => getStudyDesignLockReadiness(slug!, sessionId!, versionId!),
    refetchOnMount: "always",
    refetchOnWindowFocus: true,
    enabled: slug != null && slug !== "" && sessionId != null && versionId != null,
  });
}

export function useStudyDesignGuidance(slug: string | null, sessionId: number | null, versionId: number | null) {
  return useQuery({
    queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "guidance"],
    queryFn: () => getStudyDesignGuidance(slug!, sessionId!, versionId!),
    enabled: slug != null && slug !== "" && sessionId != null && versionId != null,
  });
}

export function invalidateStudyDesignCompiler(queryClient: QueryClient, slug: string, sessionId: number, versionId?: number) {
  queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions"] });
  queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions", sessionId, "versions"] });
  queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions", sessionId, "assets"] });
  if (versionId != null) {
    queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "cohorts", "readiness"] });
    queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "lock-readiness"] });
    queryClient.invalidateQueries({ queryKey: ["studies", slug, "design-sessions", sessionId, "versions", versionId, "guidance"] });
  }
}

export function useCreateStudyDesignSession() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: Parameters<typeof createStudyDesignSession>[1] }) =>
      createStudyDesignSession(slug, payload),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug, "design-sessions"] });
    },
  });
}

export function useGenerateStudyDesignIntent() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, researchQuestion }: { slug: string; sessionId: number; researchQuestion: string }) =>
      generateStudyDesignIntent(slug, sessionId, researchQuestion),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useGenerateStudyIntent() {
  return useGenerateStudyDesignIntent();
}

export function useImportStudyDesignProtocol() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, file }: { slug: string; sessionId: number; file: File }) =>
      importStudyDesignProtocol(slug, sessionId, file),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useImportProtocolAsNewStudy() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ file }: { file: File }) => importProtocolAsNewStudy(file),
    onSuccess: (data) => {
      queryClient.invalidateQueries({ queryKey: ["studies"] });
      queryClient.invalidateQueries({ queryKey: ["studies", "all"] });
      queryClient.invalidateQueries({ queryKey: ["studies", data.study.slug] });
      queryClient.invalidateQueries({ queryKey: ["studies", data.study.slug, "design-sessions"] });
    },
  });
}

export function useImportExistingStudyDesign() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId }: { slug: string; sessionId: number }) =>
      importExistingStudyDesign(slug, sessionId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useUpdateStudyDesignVersion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      payload: Parameters<typeof updateStudyDesignVersion>[3];
    }) => updateStudyDesignVersion(slug, sessionId, versionId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useCritiqueStudyDesignVersion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, versionId }: { slug: string; sessionId: number; versionId: number }) =>
      critiqueStudyDesignVersion(slug, sessionId, versionId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useRecommendStudyPhenotypes() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, versionId }: { slug: string; sessionId: number; versionId: number }) =>
      recommendStudyPhenotypes(slug, sessionId, versionId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useDraftStudyConceptSets() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      payload?: Parameters<typeof draftStudyConceptSets>[3];
    }) => draftStudyConceptSets(slug, sessionId, versionId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useVerifyStudyConceptSetDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      verifyStudyConceptSetDraft(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useVerifyStudyConceptSetDrafts() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, versionId }: { slug: string; sessionId: number; versionId: number }) =>
      verifyStudyConceptSetDrafts(slug, sessionId, versionId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useUpdateStudyConceptSetDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      assetId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      assetId: number;
      payload: Record<string, unknown>;
    }) => updateStudyConceptSetDraft(slug, sessionId, assetId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useMaterializeStudyConceptSetDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      materializeStudyConceptSetDraft(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useReviewStudyDesignAsset() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      assetId,
      decision,
      reviewNotes,
      acknowledgeWarnings,
    }: {
      slug: string;
      sessionId: number;
      assetId: number;
      decision: "accept" | "reject" | "defer";
      reviewNotes?: string | null;
      acknowledgeWarnings?: boolean;
    }) => reviewStudyDesignAsset(slug, sessionId, assetId, {
      decision,
      review_notes: reviewNotes,
      ...(acknowledgeWarnings === true ? { acknowledge_warnings: true } : {}),
    }),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useDraftStudyCohorts() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      payload?: Parameters<typeof draftStudyCohorts>[3];
    }) => draftStudyCohorts(slug, sessionId, versionId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useVerifyStudyCohortDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      verifyStudyCohortDraft(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useUpdateStudyCohortDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      assetId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      assetId: number;
      payload: Record<string, unknown>;
    }) => updateStudyCohortDraft(slug, sessionId, assetId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useMaterializeStudyCohortDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      materializeStudyCohortDraft(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug, "cohorts"] });
    },
  });
}

export function useLinkStudyCohortDraft() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      assetId,
      role,
    }: {
      slug: string;
      sessionId: number;
      assetId: number;
      role?: string;
    }) => linkStudyCohortDraft(slug, sessionId, assetId, { role }),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug, "cohorts"] });
    },
  });
}

export function useRunStudyFeasibility() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      sourceIds,
      minCellCount,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      sourceIds: number[];
      minCellCount: number;
    }) => runStudyFeasibility(slug, sessionId, versionId, {
      source_ids: sourceIds,
      min_cell_count: minCellCount,
    }),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useDraftStudyAnalysisPlans() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      payload,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      payload?: Parameters<typeof draftStudyAnalysisPlans>[3];
    }) => draftStudyAnalysisPlans(slug, sessionId, versionId, payload),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useVerifyStudyAnalysisPlan() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      verifyStudyAnalysisPlan(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
    },
  });
}

export function useMaterializeStudyAnalysisPlan() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, assetId }: { slug: string; sessionId: number; assetId: number }) =>
      materializeStudyAnalysisPlan(slug, sessionId, assetId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId);
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug, "analyses"] });
    },
  });
}

export function useAcceptStudyDesignVersion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, sessionId, versionId }: { slug: string; sessionId: number; versionId: number }) =>
      acceptStudyDesignVersion(slug, sessionId, versionId),
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
    },
  });
}

export function useLockStudyDesignVersion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      sessionId,
      versionId,
      ifUnmodifiedSince,
    }: {
      slug: string;
      sessionId: number;
      versionId: number;
      ifUnmodifiedSince?: string | null;
    }) => lockStudyDesignVersion(slug, sessionId, versionId, ifUnmodifiedSince),
    onError: (error, { slug }) => {
      // An analysis or site's eligibility can change between readiness and
      // confirmation. Refresh the choices before the reviewer tries again.
      if (isAxiosError(error) && error.response?.status === 422) {
        void queryClient.invalidateQueries({ queryKey: ["studies", slug, "sites"] });
        void queryClient.invalidateQueries({ queryKey: ["studies", slug, "analyses"] });
      }
    },
    onSuccess: (_data, variables) => {
      invalidateStudyDesignCompiler(queryClient, variables.slug, variables.sessionId, variables.versionId);
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug, "artifacts"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Status Transitions
// ---------------------------------------------------------------------------

export function useAllowedTransitions(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "transitions"],
    queryFn: () => getAllowedTransitions(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useTransitionStudy() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ slug, status }: { slug: string; status: string }) =>
      transitionStudy(slug, status),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({ queryKey: ["studies", variables.slug] });
      queryClient.invalidateQueries({ queryKey: ["studies"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Sites
// ---------------------------------------------------------------------------

export function useStudySites(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "sites"],
    queryFn: () => listStudySites(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useCreateStudySite() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: Partial<StudySite> }) =>
      createStudySite(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "sites"] });
    },
  });
}

export function useUpdateStudySite() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, siteId, payload }: { slug: string; siteId: number; payload: Partial<StudySite> }) =>
      updateStudySite(slug, siteId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "sites"] });
    },
  });
}

export function useDeleteStudySite() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, siteId }: { slug: string; siteId: number }) =>
      deleteStudySite(slug, siteId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "sites"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Team Members
// ---------------------------------------------------------------------------

export function useStudyTeam(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "team"],
    queryFn: () => listStudyTeam(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useAddStudyTeamMember() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: { user_id: number; role: string; site_id?: number } }) =>
      addStudyTeamMember(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "team"] });
    },
  });
}

export function useUpdateStudyTeamMember() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, memberId, payload }: { slug: string; memberId: number; payload: Partial<StudyTeamMember> }) =>
      updateStudyTeamMember(slug, memberId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "team"] });
    },
  });
}

export function useRemoveStudyTeamMember() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, memberId }: { slug: string; memberId: number }) =>
      removeStudyTeamMember(slug, memberId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "team"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Cohorts
// ---------------------------------------------------------------------------

export function useStudyCohorts(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "cohorts"],
    queryFn: () => listStudyCohorts(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useAddStudyCohort() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: Partial<StudyCohort> }) =>
      addStudyCohort(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "cohorts"] });
    },
  });
}

export function useUpdateStudyCohort() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, cohortId, payload }: { slug: string; cohortId: number; payload: Partial<StudyCohort> }) =>
      updateStudyCohort(slug, cohortId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "cohorts"] });
    },
  });
}

export function useRemoveStudyCohort() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, cohortId }: { slug: string; cohortId: number }) =>
      removeStudyCohort(slug, cohortId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "cohorts"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Milestones
// ---------------------------------------------------------------------------

export function useStudyMilestones(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "milestones"],
    queryFn: () => listStudyMilestones(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useCreateStudyMilestone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: Partial<StudyMilestone> }) =>
      createStudyMilestone(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "milestones"] });
    },
  });
}

export function useUpdateStudyMilestone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, milestoneId, payload }: { slug: string; milestoneId: number; payload: Partial<StudyMilestone> }) =>
      updateStudyMilestone(slug, milestoneId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "milestones"] });
    },
  });
}

export function useDeleteStudyMilestone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, milestoneId }: { slug: string; milestoneId: number }) =>
      deleteStudyMilestone(slug, milestoneId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "milestones"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Artifacts
// ---------------------------------------------------------------------------

export function useStudyArtifacts(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "artifacts"],
    queryFn: () => listStudyArtifacts(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useCreateStudyArtifact() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, payload }: { slug: string; payload: Partial<StudyArtifact> }) =>
      createStudyArtifact(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "artifacts"] });
    },
  });
}

export function useUpdateStudyArtifact() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, artifactId, payload }: { slug: string; artifactId: number; payload: Partial<StudyArtifact> }) =>
      updateStudyArtifact(slug, artifactId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "artifacts"] });
    },
  });
}

export function useDeleteStudyArtifact() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, artifactId }: { slug: string; artifactId: number }) =>
      deleteStudyArtifact(slug, artifactId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "artifacts"] });
    },
  });
}

export function useLaunchStudyArtifactShinyApp() {
  return useMutation({
    mutationFn: ({
      slug,
      artifactId,
      payload,
    }: {
      slug: string;
      artifactId: number;
      payload: { app_key?: string; mode?: "embedded" | "full_page" };
    }) => launchStudyArtifactShinyApp(slug, artifactId, payload),
  });
}

export function useLaunchStudyResultShinyApp() {
  return useMutation({
    mutationFn: ({
      slug,
      resultId,
      payload,
    }: {
      slug: string;
      resultId: number;
      payload: { app_key?: string; mode?: "embedded" | "full_page" };
    }) => launchStudyResultShinyApp(slug, resultId, payload),
  });
}

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------

export function useStudyResults(
  slug: string | null,
  params?: { result_type?: string; site_id?: number; publishable_only?: boolean; page?: number; per_page?: number },
) {
  return useQuery({
    queryKey: ["studies", slug, "results", params],
    queryFn: () => listStudyResults(slug!, params),
    enabled: slug != null && slug !== "",
  });
}

export function useUpdateStudyResult() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      resultId,
      payload,
    }: {
      slug: string;
      resultId: number;
      payload: { is_primary?: boolean; is_publishable?: boolean };
    }) => updateStudyResult(slug, resultId, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "results"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Synthesis
// ---------------------------------------------------------------------------

export function useStudySyntheses(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "syntheses"],
    queryFn: () => listStudySyntheses(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useCreateStudySynthesis() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      slug,
      payload,
    }: {
      slug: string;
      payload: {
        study_analysis_id?: number;
        synthesis_type: string;
        input_result_ids: number[];
        method_settings?: Record<string, unknown>;
      };
    }) => createStudySynthesis(slug, payload),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "syntheses"] });
    },
  });
}

export function useDeleteStudySynthesis() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ slug, synthesisId }: { slug: string; synthesisId: number }) =>
      deleteStudySynthesis(slug, synthesisId),
    onSuccess: (_d, v) => {
      queryClient.invalidateQueries({ queryKey: ["studies", v.slug, "syntheses"] });
    },
  });
}

// ---------------------------------------------------------------------------
// Manuscript (composed STROBE/RECORD document)
// ---------------------------------------------------------------------------

export function useStudyManuscript(slug: string | null) {
  return useQuery({
    queryKey: ["studies", slug, "manuscript"],
    queryFn: () => composeStudyManuscript(slug!),
    enabled: slug != null && slug !== "",
  });
}

export function useExportStudyManuscript() {
  return useMutation({
    mutationFn: ({ slug, format }: { slug: string; format: "docx" | "pdf" }) =>
      exportStudyManuscript(slug, format),
  });
}

export function useCreateManuscriptDraft() {
  return useMutation({
    mutationFn: (slug: string) => createManuscriptDraft(slug),
  });
}

// ---------------------------------------------------------------------------
// Activity Log
// ---------------------------------------------------------------------------

export function useStudyActivity(slug: string | null, page?: number) {
  return useQuery({
    queryKey: ["studies", slug, "activity", { page }],
    queryFn: () => listStudyActivity(slug!, { page }),
    enabled: slug != null && slug !== "",
  });
}
