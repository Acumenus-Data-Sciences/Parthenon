<?php

use App\Http\Controllers\Api\V1\FhirR4Controller;
use Illuminate\Support\Facades\Route;

// Public endpoint — no auth required
Route::get('fhir/metadata', [FhirR4Controller::class, 'metadata']);

// FHIR R4 read/search — requires auth
Route::middleware(['auth:sanctum', 'throttle:fhir'])->prefix('fhir')->group(function () {
    $resourceTypes = ['Patient', 'Condition', 'Encounter', 'Observation',
        'MedicationStatement', 'Procedure', 'Immunization', 'AllergyIntolerance'];

    foreach ($resourceTypes as $type) {
        Route::get($type, [FhirR4Controller::class, 'search'])->middleware('permission:profiles.view')->defaults('type', $type);
        Route::get("{$type}/{id}", [FhirR4Controller::class, 'read'])->middleware('permission:profiles.view')->defaults('type', $type);
    }

    // Bulk export writes PHI to disk for download, so it needs its own
    // permission on top of source visibility and job ownership.
    Route::middleware('permission:profiles.export')->group(function () {
        Route::post('$export', [FhirR4Controller::class, 'startExport']);
        Route::get('$export/{id}', [FhirR4Controller::class, 'exportStatus']);
        Route::delete('$export/{id}', [FhirR4Controller::class, 'cancelExport']);
        Route::get('$export/{id}/download/{file}', [FhirR4Controller::class, 'downloadExportFile']);
    });
});
