<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('erm_recommendation_decisions')) {
            Schema::create('erm_recommendation_decisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->string('subject_type', 50);
                $table->unsignedBigInteger('subject_id');
                $table->string('recommendation_type', 30); // control | kri | risk
                $table->string('source', 40); // risk_library | process_graph | ai
                $table->string('suggestion_key', 120);
                $table->string('title', 255);
                $table->json('payload')->nullable();
                $table->string('decision', 20); // accepted | rejected
                $table->text('decision_notes')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at');
                $table->string('linked_entity_type', 50)->nullable();
                $table->unsignedBigInteger('linked_entity_id')->nullable();
                $table->timestamps();

                $table->index(
                    ['organization_id', 'subject_type', 'subject_id'],
                    'erm_rec_dec_org_subject_idx'
                );
                $table->index(
                    ['organization_id', 'subject_type', 'subject_id', 'suggestion_key'],
                    'erm_rec_dec_org_key_idx'
                );
            });
        }

        if (! Schema::hasTable('erm_evidence_items')) {
            Schema::create('erm_evidence_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->string('evidenceable_type', 50);
                $table->unsignedBigInteger('evidenceable_id');
                $table->string('title', 255);
                $table->string('category', 60)->nullable();
                $table->string('file_name', 255);
                $table->string('file_path', 500);
                $table->string('disk', 40)->default('local');
                $table->string('mime_type', 120)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('checksum_sha256', 64)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(
                    ['organization_id', 'evidenceable_type', 'evidenceable_id'],
                    'erm_evidence_org_subject_idx'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erm_evidence_items');
        Schema::dropIfExists('erm_recommendation_decisions');
    }
};
