<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Enrich business_processes with canonical process profile fields.
        Schema::table('business_processes', function (Blueprint $table) {
            if (! Schema::hasColumn('business_processes', 'risk_owner_id')) {
                $table->foreignId('risk_owner_id')
                    ->nullable()
                    ->after('owner_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('business_processes', 'frequency')) {
                $table->string('frequency', 30)->nullable()->after('criticality');
            }
            if (! Schema::hasColumn('business_processes', 'objectives')) {
                $table->text('objectives')->nullable()->after('description');
            }
            if (! Schema::hasColumn('business_processes', 'regulatory_relevance')) {
                $table->text('regulatory_relevance')->nullable()->after('objectives');
            }
            if (! Schema::hasColumn('business_processes', 'status')) {
                $table->string('status', 20)->default('active')->after('is_active');
                $table->index(['organization_id', 'status'], 'bp_org_status_idx');
            }
            if (! Schema::hasColumn('business_processes', 'effective_date')) {
                $table->date('effective_date')->nullable()->after('status');
            }
            if (! Schema::hasColumn('business_processes', 'last_review_date')) {
                $table->date('last_review_date')->nullable()->after('effective_date');
            }
            if (! Schema::hasColumn('business_processes', 'next_review_date')) {
                $table->date('next_review_date')->nullable()->after('last_review_date');
            }
        });

        // Sync status with existing is_active flag.
        DB::table('business_processes')
            ->where('is_active', false)
            ->update(['status' => 'inactive']);

        // 2. Process Activities (optional Level 3/4 operational steps under a process/sub-process).
        if (! Schema::hasTable('process_activities')) {
            Schema::create('process_activities', function (Blueprint $table) {
                $table->id();
                $table->char('uuid', 36)->unique();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 200);
                $table->text('description')->nullable();
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedSmallInteger('sequence')->default(1);
                $table->text('inputs')->nullable();
                $table->text('outputs')->nullable();
                $table->text('systems_used')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['organization_id', 'business_process_id', 'code'], 'pa_org_bp_code_unique');
                $table->index(['organization_id', 'business_process_id', 'sequence'], 'pa_org_bp_seq_idx');
            });
        }

        // 3. Canonical M:N risk_process_mappings (keeps risks.process_id synced as primary).
        if (! Schema::hasTable('risk_process_mappings')) {
            Schema::create('risk_process_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('risk_id')->constrained('risks')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->foreignId('process_activity_id')->nullable()->constrained('process_activities')->nullOnDelete();
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->unique(['organization_id', 'risk_id', 'business_process_id'], 'rpm_org_risk_bp_unique');
                $table->index(['organization_id', 'business_process_id'], 'rpm_org_bp_idx');
            });

            // Backfill existing risks.process_id links into risk_process_mappings.
            $now = now()->utc();
            DB::table('risks')
                ->whereNotNull('process_id')
                ->orderBy('id')
                ->select(['id', 'organization_id', 'process_id'])
                ->chunk(500, function ($rows) use ($now): void {
                    $inserts = [];
                    foreach ($rows as $row) {
                        $inserts[] = [
                            'organization_id' => $row->organization_id,
                            'risk_id' => $row->id,
                            'business_process_id' => $row->process_id,
                            'process_activity_id' => null,
                            'is_primary' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                    if ($inserts !== []) {
                        DB::table('risk_process_mappings')->insertOrIgnore($inserts);
                    }
                });
        }

        // 4. Canonical M:N control_process_mappings.
        if (! Schema::hasTable('control_process_mappings')) {
            Schema::create('control_process_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('control_id')->constrained('controls')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'control_id', 'business_process_id'], 'cpm_org_ctrl_bp_unique');
                $table->index(['organization_id', 'business_process_id'], 'cpm_org_bp_idx');
            });
        }

        // 5. Canonical M:N kri_process_mappings.
        if (! Schema::hasTable('kri_process_mappings')) {
            Schema::create('kri_process_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('kri_id')->constrained('key_risk_indicators')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'kri_id', 'business_process_id'], 'kpm_org_kri_bp_unique');
                $table->index(['organization_id', 'business_process_id'], 'kpm_org_bp_idx');
            });
        }

        // 6. Canonical M:N kri_control_mappings.
        if (! Schema::hasTable('kri_control_mappings')) {
            Schema::create('kri_control_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('kri_id')->constrained('key_risk_indicators')->cascadeOnDelete();
                $table->foreignId('control_id')->constrained('controls')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'kri_id', 'control_id'], 'kcm_org_kri_ctrl_unique');
                $table->index(['organization_id', 'control_id'], 'kcm_org_ctrl_idx');
            });
        }

        // 7. Supporting Business Units for a Process.
        if (! Schema::hasTable('process_business_unit')) {
            Schema::create('process_business_unit', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->foreignId('business_unit_id')->constrained('business_units')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'business_process_id', 'business_unit_id'], 'pbu_org_bp_bu_unique');
            });
        }

        // 8. Upstream / Downstream Process Dependencies.
        if (! Schema::hasTable('process_dependencies')) {
            Schema::create('process_dependencies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('business_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->foreignId('related_process_id')->constrained('business_processes')->cascadeOnDelete();
                $table->string('direction', 20); // upstream | downstream
                $table->timestamps();

                $table->unique(
                    ['organization_id', 'business_process_id', 'related_process_id', 'direction'],
                    'pdep_org_bp_rel_dir_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('process_dependencies');
        Schema::dropIfExists('process_business_unit');
        Schema::dropIfExists('kri_control_mappings');
        Schema::dropIfExists('kri_process_mappings');
        Schema::dropIfExists('control_process_mappings');
        Schema::dropIfExists('risk_process_mappings');
        Schema::dropIfExists('process_activities');

        Schema::table('business_processes', function (Blueprint $table) {
            if (Schema::hasColumn('business_processes', 'risk_owner_id')) {
                $table->dropConstrainedForeignId('risk_owner_id');
            }
            if (Schema::hasColumn('business_processes', 'status')) {
                $table->dropIndex('bp_org_status_idx');
            }
            foreach (['frequency', 'objectives', 'regulatory_relevance', 'status', 'effective_date', 'last_review_date', 'next_review_date'] as $col) {
                if (Schema::hasColumn('business_processes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
