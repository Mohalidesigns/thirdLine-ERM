<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Process-Driven ERM Architecture — Phase 4:
 * KRI Governance & Immutable Readings.
 *
 * Strictly additive and MariaDB 10.4 ∩ MySQL 8.0.46 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Add governed lifecycle_status on key_risk_indicators (preserving is_active)
        Schema::table('key_risk_indicators', function (Blueprint $table) {
            if (! Schema::hasColumn('key_risk_indicators', 'lifecycle_status')) {
                $table->string('lifecycle_status', 30)->default('active')->after('is_active');
            }
        });

        // 2. Append-only KRI reading revision ledger with supersession
        if (! Schema::hasTable('kri_reading_revisions')) {
            Schema::create('kri_reading_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('kri_id')->constrained('key_risk_indicators')->cascadeOnDelete();
                $table->foreignId('measure_value_id')->nullable()->constrained('measure_values')->nullOnDelete();
                $table->foreignId('period_id')->nullable()->constrained('periods')->nullOnDelete();
                $table->unsignedInteger('revision_number')->default(1);
                $table->foreignId('supersedes_revision_id')->nullable()->constrained('kri_reading_revisions')->nullOnDelete();
                $table->boolean('is_superseded')->default(false);
                $table->decimal('value', 28, 6);
                $table->string('rag_band', 32)->nullable();
                $table->string('data_source', 40)->nullable();
                $table->string('evidence_ref', 500)->nullable();
                $table->text('notes')->nullable();
                $table->text('correction_reason')->nullable();
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('entered_at')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'kri_id', 'period_id'], 'idx_kri_rev_org_kri_period');
                $table->index(['kri_id', 'is_superseded'], 'idx_kri_rev_kri_superseded');
            });
        }

        // 3. Governed threshold change requests with Maker-Checker SoD
        if (! Schema::hasTable('kri_threshold_change_requests')) {
            Schema::create('kri_threshold_change_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('kri_id')->constrained('key_risk_indicators')->cascadeOnDelete();
                $table->string('direction', 32)->default('higher_is_worse');
                $table->decimal('old_green_threshold', 18, 4)->nullable();
                $table->decimal('old_red_threshold', 18, 4)->nullable();
                $table->decimal('new_green_threshold', 18, 4)->nullable();
                $table->decimal('new_red_threshold', 18, 4)->nullable();
                $table->text('change_reason');
                $table->string('status', 20)->default('pending'); // pending | approved | rejected
                $table->foreignId('requested_by')->constrained('users');
                $table->timestamp('requested_at');
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('decision_notes')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'kri_id', 'status'], 'idx_kri_tcr_org_kri_status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kri_threshold_change_requests');
        Schema::dropIfExists('kri_reading_revisions');

        Schema::table('key_risk_indicators', function (Blueprint $table) {
            if (Schema::hasColumn('key_risk_indicators', 'lifecycle_status')) {
                $table->dropColumn('lifecycle_status');
            }
        });
    }
};
