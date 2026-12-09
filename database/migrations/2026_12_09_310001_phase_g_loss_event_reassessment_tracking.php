<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master Roadmap Phase G — Risk Events Management:
 * Add Event-Driven RCSA Reassessment tracking columns on loss_events.
 *
 * Compatible with MariaDB 10.4 ∩ MySQL 8.0.46.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loss_events', function (Blueprint $table) {
            if (! Schema::hasColumn('loss_events', 'reassessment_triggered_at')) {
                $table->timestamp('reassessment_triggered_at')->nullable()->after('linked_issue_id');
            }
            if (! Schema::hasColumn('loss_events', 'reassessment_triggered_by')) {
                $table->foreignId('reassessment_triggered_by')
                    ->nullable()
                    ->after('reassessment_triggered_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('loss_events', 'triggered_rcsa_assessment_id')) {
                $table->foreignId('triggered_rcsa_assessment_id')
                    ->nullable()
                    ->after('reassessment_triggered_by')
                    ->constrained('rcsa_assessments')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('loss_events', 'reassessment_notes')) {
                $table->text('reassessment_notes')->nullable()->after('triggered_rcsa_assessment_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('loss_events', function (Blueprint $table) {
            if (Schema::hasColumn('loss_events', 'triggered_rcsa_assessment_id')) {
                $table->dropConstrainedForeignId('triggered_rcsa_assessment_id');
            }
            if (Schema::hasColumn('loss_events', 'reassessment_triggered_by')) {
                $table->dropConstrainedForeignId('reassessment_triggered_by');
            }
            if (Schema::hasColumn('loss_events', 'reassessment_notes')) {
                $table->dropColumn('reassessment_notes');
            }
            if (Schema::hasColumn('loss_events', 'reassessment_triggered_at')) {
                $table->dropColumn('reassessment_triggered_at');
            }
        });
    }
};
