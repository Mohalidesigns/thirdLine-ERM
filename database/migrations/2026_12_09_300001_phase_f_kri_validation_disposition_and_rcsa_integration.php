<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase F — KRI Management and RCSA Integration.
 *
 * Strictly additive and MariaDB 10.4 ∩ MySQL 8.0.46 compatible:
 *  - key_risk_indicators: data_provider_id + Maker-Checker approval workflow fields
 *  - kri_reading_revisions: Maker-Checker reading validation fields
 *  - measure_breaches: documented breach disposition + RCSA reassessment trigger linkage
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('key_risk_indicators')) {
            Schema::table('key_risk_indicators', function (Blueprint $table): void {
                if (! Schema::hasColumn('key_risk_indicators', 'data_provider_id')) {
                    $table->foreignId('data_provider_id')
                        ->nullable()
                        ->after('owner_id')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('key_risk_indicators', 'approval_status')) {
                    $table->string('approval_status', 24)
                        ->default('approved')
                        ->after('is_active')
                        ->index('kri_approval_status_idx');
                }

                if (! Schema::hasColumn('key_risk_indicators', 'approved_by')) {
                    $table->foreignId('approved_by')
                        ->nullable()
                        ->after('approval_status')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('key_risk_indicators', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }

                if (! Schema::hasColumn('key_risk_indicators', 'approval_notes')) {
                    $table->text('approval_notes')->nullable()->after('approved_at');
                }
            });
        }

        if (Schema::hasTable('kri_reading_revisions')) {
            Schema::table('kri_reading_revisions', function (Blueprint $table): void {
                if (! Schema::hasColumn('kri_reading_revisions', 'validation_status')) {
                    $table->string('validation_status', 24)
                        ->default('pending')
                        ->after('is_superseded')
                        ->index('kri_rev_validation_status_idx');
                }

                if (! Schema::hasColumn('kri_reading_revisions', 'validated_by')) {
                    $table->foreignId('validated_by')
                        ->nullable()
                        ->after('validation_status')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('kri_reading_revisions', 'validated_at')) {
                    $table->timestamp('validated_at')->nullable()->after('validated_by');
                }

                if (! Schema::hasColumn('kri_reading_revisions', 'validation_notes')) {
                    $table->text('validation_notes')->nullable()->after('validated_at');
                }
            });
        }

        if (Schema::hasTable('measure_breaches')) {
            Schema::table('measure_breaches', function (Blueprint $table): void {
                if (! Schema::hasColumn('measure_breaches', 'disposition')) {
                    $table->string('disposition', 40)
                        ->nullable()
                        ->after('status')
                        ->index('measure_breaches_disposition_idx');
                }

                if (! Schema::hasColumn('measure_breaches', 'disposition_notes')) {
                    $table->text('disposition_notes')->nullable()->after('disposition');
                }

                if (! Schema::hasColumn('measure_breaches', 'disposition_by')) {
                    $table->foreignId('disposition_by')
                        ->nullable()
                        ->after('disposition_notes')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('measure_breaches', 'disposition_at')) {
                    $table->timestamp('disposition_at')->nullable()->after('disposition_by');
                }

                if (! Schema::hasColumn('measure_breaches', 'reassessment_triggered_at')) {
                    $table->timestamp('reassessment_triggered_at')->nullable()->after('disposition_at');
                }

                if (! Schema::hasColumn('measure_breaches', 'reassessment_triggered_by')) {
                    $table->foreignId('reassessment_triggered_by')
                        ->nullable()
                        ->after('reassessment_triggered_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('measure_breaches', 'triggered_rcsa_assessment_id')) {
                    $table->unsignedBigInteger('triggered_rcsa_assessment_id')
                        ->nullable()
                        ->after('reassessment_triggered_by')
                        ->index('measure_breaches_rcsa_assessment_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('measure_breaches')) {
            Schema::table('measure_breaches', function (Blueprint $table): void {
                if (Schema::hasColumn('measure_breaches', 'triggered_rcsa_assessment_id')) {
                    $table->dropIndex('measure_breaches_rcsa_assessment_idx');
                    $table->dropColumn('triggered_rcsa_assessment_id');
                }
                if (Schema::hasColumn('measure_breaches', 'reassessment_triggered_by')) {
                    $table->dropConstrainedForeignId('reassessment_triggered_by');
                }
                if (Schema::hasColumn('measure_breaches', 'reassessment_triggered_at')) {
                    $table->dropColumn('reassessment_triggered_at');
                }
                if (Schema::hasColumn('measure_breaches', 'disposition_at')) {
                    $table->dropColumn('disposition_at');
                }
                if (Schema::hasColumn('measure_breaches', 'disposition_by')) {
                    $table->dropConstrainedForeignId('disposition_by');
                }
                if (Schema::hasColumn('measure_breaches', 'disposition_notes')) {
                    $table->dropColumn('disposition_notes');
                }
                if (Schema::hasColumn('measure_breaches', 'disposition')) {
                    $table->dropIndex('measure_breaches_disposition_idx');
                    $table->dropColumn('disposition');
                }
            });
        }

        if (Schema::hasTable('kri_reading_revisions')) {
            Schema::table('kri_reading_revisions', function (Blueprint $table): void {
                if (Schema::hasColumn('kri_reading_revisions', 'validation_notes')) {
                    $table->dropColumn('validation_notes');
                }
                if (Schema::hasColumn('kri_reading_revisions', 'validated_at')) {
                    $table->dropColumn('validated_at');
                }
                if (Schema::hasColumn('kri_reading_revisions', 'validated_by')) {
                    $table->dropConstrainedForeignId('validated_by');
                }
                if (Schema::hasColumn('kri_reading_revisions', 'validation_status')) {
                    $table->dropIndex('kri_rev_validation_status_idx');
                    $table->dropColumn('validation_status');
                }
            });
        }

        if (Schema::hasTable('key_risk_indicators')) {
            Schema::table('key_risk_indicators', function (Blueprint $table): void {
                if (Schema::hasColumn('key_risk_indicators', 'approval_notes')) {
                    $table->dropColumn('approval_notes');
                }
                if (Schema::hasColumn('key_risk_indicators', 'approved_at')) {
                    $table->dropColumn('approved_at');
                }
                if (Schema::hasColumn('key_risk_indicators', 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                if (Schema::hasColumn('key_risk_indicators', 'approval_status')) {
                    $table->dropIndex('kri_approval_status_idx');
                    $table->dropColumn('approval_status');
                }
                if (Schema::hasColumn('key_risk_indicators', 'data_provider_id')) {
                    $table->dropConstrainedForeignId('data_provider_id');
                }
            });
        }
    }
};
