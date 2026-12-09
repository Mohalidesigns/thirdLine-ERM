<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Bridge RCSA v2 ↔ Central Risk Register & Process-Initiated RCSA.
 *
 * Strictly additive and compatible with both MariaDB 10.4 and MySQL 8.0.46.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rcsa_register_risks') && ! Schema::hasColumn('rcsa_register_risks', 'risk_id')) {
            Schema::table('rcsa_register_risks', function (Blueprint $table) {
                $table->foreignId('risk_id')
                    ->nullable()
                    ->after('organization_id')
                    ->constrained('risks')
                    ->nullOnDelete();

                $table->index(['organization_id', 'risk_id'], 'rcsa_reg_risks_org_risk_idx');
            });
        }

        if (Schema::hasTable('rcsa_assessments') && ! Schema::hasColumn('rcsa_assessments', 'business_process_id')) {
            Schema::table('rcsa_assessments', function (Blueprint $table) {
                $table->foreignId('business_process_id')
                    ->nullable()
                    ->after('business_unit_id')
                    ->constrained('business_processes')
                    ->nullOnDelete();

                $table->index(['organization_id', 'business_process_id'], 'rcsa_assess_org_process_idx');
            });
        }

        if (Schema::hasTable('rcsa_assessment_lines')) {
            Schema::table('rcsa_assessment_lines', function (Blueprint $table) {
                if (! Schema::hasColumn('rcsa_assessment_lines', 'risk_id')) {
                    $table->foreignId('risk_id')
                        ->nullable()
                        ->after('register_risk_id')
                        ->constrained('risks')
                        ->nullOnDelete();

                    $table->index(['organization_id', 'risk_id'], 'rcsa_lines_org_risk_idx');
                }

                if (! Schema::hasColumn('rcsa_assessment_lines', 'design_effectiveness')) {
                    $table->string('design_effectiveness', 40)
                        ->nullable()
                        ->after('control_effectiveness');
                }

                if (! Schema::hasColumn('rcsa_assessment_lines', 'operating_effectiveness')) {
                    $table->string('operating_effectiveness', 40)
                        ->nullable()
                        ->after('design_effectiveness');
                }

                if (! Schema::hasColumn('rcsa_assessment_lines', 'synced_to_register_at')) {
                    $table->timestamp('synced_to_register_at')
                        ->nullable()
                        ->after('orm_reviewed_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rcsa_assessment_lines')) {
            Schema::table('rcsa_assessment_lines', function (Blueprint $table) {
                if (Schema::hasColumn('rcsa_assessment_lines', 'risk_id')) {
                    $table->dropIndex('rcsa_lines_org_risk_idx');
                    $table->dropConstrainedForeignId('risk_id');
                }

                foreach (['design_effectiveness', 'operating_effectiveness', 'synced_to_register_at'] as $col) {
                    if (Schema::hasColumn('rcsa_assessment_lines', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('rcsa_assessments') && Schema::hasColumn('rcsa_assessments', 'business_process_id')) {
            Schema::table('rcsa_assessments', function (Blueprint $table) {
                $table->dropIndex('rcsa_assess_org_process_idx');
                $table->dropConstrainedForeignId('business_process_id');
            });
        }

        if (Schema::hasTable('rcsa_register_risks') && Schema::hasColumn('rcsa_register_risks', 'risk_id')) {
            Schema::table('rcsa_register_risks', function (Blueprint $table) {
                $table->dropIndex('rcsa_reg_risks_org_risk_idx');
                $table->dropConstrainedForeignId('risk_id');
            });
        }
    }
};
