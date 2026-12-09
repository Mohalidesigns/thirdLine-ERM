<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase E (Issues and Action Plan Integration):
 * - Issue reopening audit metadata (reopen_count, reopened_at, reopened_by, reopen_reason)
 * - Action plan review/approval workflow columns on issue_remediation_actions
 * - Structured action plan milestones/tasks table (issue_action_tasks)
 *
 * MariaDB 10.4 ∩ MySQL 8.0.46 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('issues')) {
            Schema::table('issues', function (Blueprint $table) {
                if (! Schema::hasColumn('issues', 'reopen_count')) {
                    $table->unsignedInteger('reopen_count')->default(0)->after('closed_by');
                }
                if (! Schema::hasColumn('issues', 'reopened_at')) {
                    $table->timestamp('reopened_at')->nullable()->after('reopen_count');
                }
                if (! Schema::hasColumn('issues', 'reopened_by')) {
                    $table->foreignId('reopened_by')
                        ->nullable()
                        ->after('reopened_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issues', 'reopen_reason')) {
                    $table->text('reopen_reason')->nullable()->after('reopened_by');
                }
            });
        }

        if (Schema::hasTable('issue_remediation_actions')) {
            Schema::table('issue_remediation_actions', function (Blueprint $table) {
                if (! Schema::hasColumn('issue_remediation_actions', 'approval_status')) {
                    $table->string('approval_status', 30)->default('pending_approval')->after('status');
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'proposed_by')) {
                    $table->foreignId('proposed_by')
                        ->nullable()
                        ->after('approval_status')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'approved_by')) {
                    $table->foreignId('approved_by')
                        ->nullable()
                        ->after('proposed_by')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
                if (! Schema::hasColumn('issue_remediation_actions', 'approval_notes')) {
                    $table->text('approval_notes')->nullable()->after('approved_at');
                }
            });
        }

        if (! Schema::hasTable('issue_action_tasks')) {
            Schema::create('issue_action_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('issue_remediation_action_id')
                    ->constrained('issue_remediation_actions')
                    ->cascadeOnDelete();
                $table->string('title', 255);
                $table->string('milestone_label', 120)->nullable();
                $table->foreignId('responsible_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->date('due_date')->nullable();
                $table->string('status', 30)->default('pending');
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('completed_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->text('completion_notes')->nullable();
                $table->timestamps();

                $table->index(['issue_remediation_action_id', 'status'], 'iat_action_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_action_tasks');

        if (Schema::hasTable('issue_remediation_actions')) {
            Schema::table('issue_remediation_actions', function (Blueprint $table) {
                if (Schema::hasColumn('issue_remediation_actions', 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                if (Schema::hasColumn('issue_remediation_actions', 'proposed_by')) {
                    $table->dropConstrainedForeignId('proposed_by');
                }
                foreach (['approval_notes', 'approved_at', 'approval_status'] as $col) {
                    if (Schema::hasColumn('issue_remediation_actions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('issues')) {
            Schema::table('issues', function (Blueprint $table) {
                if (Schema::hasColumn('issues', 'reopened_by')) {
                    $table->dropConstrainedForeignId('reopened_by');
                }
                foreach (['reopen_reason', 'reopened_at', 'reopen_count'] as $col) {
                    if (Schema::hasColumn('issues', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
