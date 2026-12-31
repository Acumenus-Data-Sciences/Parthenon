<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fhir_export_jobs', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('finished_at');
            $table->timestamp('cancelled_at')->nullable()->after('expires_at');
            $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');

            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('fhir_export_jobs', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['expires_at', 'cancelled_at', 'cancelled_by']);
        });
    }
};
