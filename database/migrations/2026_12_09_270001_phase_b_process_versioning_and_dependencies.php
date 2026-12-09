<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            if (! Schema::hasColumn('business_processes', 'current_version')) {
                $table->unsignedInteger('current_version')->default(1)->after('status');
            }
            if (! Schema::hasColumn('business_processes', 'key_systems')) {
                $table->json('key_systems')->nullable()->after('regulatory_relevance');
            }
            if (! Schema::hasColumn('business_processes', 'third_party_dependencies')) {
                $table->json('third_party_dependencies')->nullable()->after('key_systems');
            }
        });

        if (! Schema::hasTable('business_process_versions')) {
            Schema::create('business_process_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->unsignedInteger('version_number');
                $table->string('change_summary', 500)->nullable();
                $table->json('changed_fields')->nullable();
                $table->json('snapshot');
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('effective_from');
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['business_process_id', 'version_number'], 'bpv_bp_ver_unique');
                $table->index(['organization_id', 'business_process_id'], 'bpv_org_bp_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_process_versions');

        Schema::table('business_processes', function (Blueprint $table) {
            foreach (['third_party_dependencies', 'key_systems', 'current_version'] as $col) {
                if (Schema::hasColumn('business_processes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
