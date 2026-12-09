<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 3: Unified Issues & Action Plans Integration.
     *
     * Strictly additive and compatible with both MySQL 8.0.46 and MariaDB 10.4.
     */
    public function up(): void
    {
        if (Schema::hasTable('issues')) {
            Schema::table('issues', function (Blueprint $table) {
                if (! Schema::hasColumn('issues', 'source_module')) {
                    $table->string('source_module', 40)->nullable()->after('issue_source');
                }
                if (! Schema::hasColumn('issues', 'source_record_id')) {
                    $table->unsignedBigInteger('source_record_id')->nullable()->after('source_module');
                }
                if (! Schema::hasColumn('issues', 'rcsa_assessment_id')) {
                    $table->foreignId('rcsa_assessment_id')
                        ->nullable()
                        ->after('loss_event_id')
                        ->constrained('rcsa_assessments')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issues', 'rcsa_assessment_line_id')) {
                    $table->foreignId('rcsa_assessment_line_id')
                        ->nullable()
                        ->after('rcsa_assessment_id')
                        ->constrained('rcsa_assessment_lines')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issues', 'process_id')) {
                    $table->foreignId('process_id')
                        ->nullable()
                        ->after('rcsa_assessment_line_id')
                        ->constrained('business_processes')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issues', 'process_activity_id')) {
                    $table->foreignId('process_activity_id')
                        ->nullable()
                        ->after('process_id')
                        ->constrained('process_activities')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issues', 'control_id')) {
                    $table->foreignId('control_id')
                        ->nullable()
                        ->after('process_activity_id')
                        ->constrained('controls')
                        ->nullOnDelete();
                }
            });

            Schema::table('issues', function (Blueprint $table) {
                $table->index(['organization_id', 'source_module', 'source_record_id'], 'idx_issues_org_source');
            });
        }

        if (Schema::hasTable('rcsa_action_plans')) {
            Schema::table('rcsa_action_plans', function (Blueprint $table) {
                if (! Schema::hasColumn('rcsa_action_plans', 'issue_id')) {
                    $table->foreignId('issue_id')
                        ->nullable()
                        ->after('line_id')
                        ->constrained('issues')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('issue_remediation_actions')) {
            Schema::table('issue_remediation_actions', function (Blueprint $table) {
                if (! Schema::hasColumn('issue_remediation_actions', 'completed_by')) {
                    $table->foreignId('completed_by')
                        ->nullable()
                        ->after('actual_close_date')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable()->after('verified_by');
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'verification_notes')) {
                    $table->text('verification_notes')->nullable()->after('verified_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('issue_remediation_actions')) {
            Schema::table('issue_remediation_actions', function (Blueprint $table) {
                if (Schema::hasColumn('issue_remediation_actions', 'verification_notes')) {
                    $table->dropColumn('verification_notes');
                }
                if (Schema::hasColumn('issue_remediation_actions', 'verified_at')) {
                    $table->dropColumn('verified_at');
                }
                if (Schema::hasColumn('issue_remediation_actions', 'completed_by')) {
                    $table->dropConstrainedForeignId('completed_by');
                }
            });
        }

        if (Schema::hasTable('rcsa_action_plans')) {
            Schema::table('rcsa_action_plans', function (Blueprint $table) {
                if (Schema::hasColumn('rcsa_action_plans', 'issue_id')) {
                    $table->dropConstrainedForeignId('issue_id');
                }
            });
        }

        if (Schema::hasTable('issues')) {
            Schema::table('issues', function (Blueprint $table) {
                $table->dropIndex('idx_issues_org_source');
                foreach (['control_id', 'process_activity_id', 'process_id', 'rcsa_assessment_line_id', 'rcsa_assessment_id'] as $fk) {
                    if (Schema::hasColumn('issues', $fk)) {
                        $table->dropConstrainedForeignId($fk);
                    }
                }
                foreach (['source_record_id', 'source_module'] as $col) {
                    if (Schema::hasColumn('issues', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
