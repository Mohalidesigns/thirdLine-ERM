<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: Risk Events Unification & Process Risk Coverage Analytics.
 *
 * Strictly additive and MariaDB 10.4 ∩ MySQL 8.0.46 compatible:
 * - Adds process/activity/control/incident/issue traceability to `loss_events`.
 * - Adds process_activity/control/loss_event/issue cross-links to `incidents`.
 * - Adds canonical M:N `loss_event_risk_mappings` pivot table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loss_events')) {
            Schema::table('loss_events', function (Blueprint $table): void {
                if (! Schema::hasColumn('loss_events', 'process_id')) {
                    $table->foreignId('process_id')
                        ->nullable()
                        ->after('business_unit_id')
                        ->constrained('business_processes')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('loss_events', 'process_activity_id')) {
                    $table->foreignId('process_activity_id')
                        ->nullable()
                        ->after('process_id')
                        ->constrained('process_activities')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('loss_events', 'control_id')) {
                    $table->foreignId('control_id')
                        ->nullable()
                        ->after('risk_register_id')
                        ->constrained('controls')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('loss_events', 'incident_id')) {
                    $table->foreignId('incident_id')
                        ->nullable()
                        ->after('control_id')
                        ->constrained('incidents')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('loss_events', 'linked_issue_id')) {
                    $table->foreignId('linked_issue_id')
                        ->nullable()
                        ->after('incident_id')
                        ->constrained('issues')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('loss_events', 'root_cause_category')) {
                    $table->string('root_cause_category', 60)
                        ->nullable()
                        ->after('initial_root_cause');
                }

                $table->index(['organization_id', 'process_id'], 'loss_events_org_process_idx');
            });
        }

        if (Schema::hasTable('incidents')) {
            Schema::table('incidents', function (Blueprint $table): void {
                if (! Schema::hasColumn('incidents', 'process_activity_id')) {
                    $table->foreignId('process_activity_id')
                        ->nullable()
                        ->after('process_id')
                        ->constrained('process_activities')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('incidents', 'control_id')) {
                    $table->foreignId('control_id')
                        ->nullable()
                        ->after('process_activity_id')
                        ->constrained('controls')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('incidents', 'linked_loss_event_id')) {
                    $table->foreignId('linked_loss_event_id')
                        ->nullable()
                        ->after('control_id')
                        ->constrained('loss_events')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('incidents', 'linked_issue_id')) {
                    $table->foreignId('linked_issue_id')
                        ->nullable()
                        ->after('linked_loss_event_id')
                        ->constrained('issues')
                        ->nullOnDelete();
                }

                $table->index(['organization_id', 'process_id'], 'incidents_org_process_idx');
            });
        }

        if (! Schema::hasTable('loss_event_risk_mappings')) {
            Schema::create('loss_event_risk_mappings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('loss_event_id')->constrained('loss_events')->cascadeOnDelete();
                $table->foreignId('risk_id')->constrained('risks')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'loss_event_id', 'risk_id'], 'lerm_org_event_risk_uq');
                $table->index(['organization_id', 'risk_id'], 'lerm_org_risk_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loss_event_risk_mappings');

        if (Schema::hasTable('incidents')) {
            Schema::table('incidents', function (Blueprint $table): void {
                $table->dropIndex('incidents_org_process_idx');
                foreach (['linked_issue_id', 'linked_loss_event_id', 'control_id', 'process_activity_id'] as $col) {
                    if (Schema::hasColumn('incidents', $col)) {
                        $table->dropConstrainedForeignId($col);
                    }
                }
            });
        }

        if (Schema::hasTable('loss_events')) {
            Schema::table('loss_events', function (Blueprint $table): void {
                $table->dropIndex('loss_events_org_process_idx');
                foreach (['linked_issue_id', 'incident_id', 'control_id', 'process_activity_id', 'process_id'] as $col) {
                    if (Schema::hasColumn('loss_events', $col)) {
                        $table->dropConstrainedForeignId($col);
                    }
                }
                if (Schema::hasColumn('loss_events', 'root_cause_category')) {
                    $table->dropColumn('root_cause_category');
                }
            });
        }
    }
};
