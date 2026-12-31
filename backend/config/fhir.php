<?php

return [
    'export' => [
        // Days a completed bulk $export stays downloadable. After this the
        // NDJSON files are deleted by `fhir:prune-exports` and downloads
        // return 410. Bulk exports are PHI at rest, so keep this short.
        'retention_days' => (int) env('FHIR_EXPORT_RETENTION_DAYS', 7),
    ],
];
