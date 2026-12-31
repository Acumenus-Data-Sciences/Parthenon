import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ACTIVE_FHIR_EXPORT_STATUSES,
  cancelFhirExport,
  downloadFhirExportFile,
  fetchFhirExportStatus,
  startFhirExport,
  type FhirExportJob,
  type StartFhirExportPayload,
} from "../api/fhirExportApi";

export function useStartFhirExport() {
  return useMutation({
    mutationFn: (payload: StartFhirExportPayload) => startFhirExport(payload),
  });
}

export function useFhirExportStatus(jobId: string | null) {
  return useQuery({
    queryKey: ["admin", "fhir-export", jobId],
    queryFn: () => fetchFhirExportStatus(jobId as string),
    enabled: !!jobId,
    // Poll until the job reaches a terminal state.
    refetchInterval: (query) => {
      const status = (query.state.data as FhirExportJob | undefined)?.status;
      return status === undefined || ACTIVE_FHIR_EXPORT_STATUSES.includes(status)
        ? 3000
        : false;
    },
  });
}

export function useCancelFhirExport() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => cancelFhirExport(id),
    onSuccess: (_data, id) =>
      queryClient.invalidateQueries({ queryKey: ["admin", "fhir-export", id] }),
  });
}

export function useDownloadFhirExportFile() {
  return useMutation({
    mutationFn: ({ id, file }: { id: string; file: string }) =>
      downloadFhirExportFile(id, file),
  });
}
