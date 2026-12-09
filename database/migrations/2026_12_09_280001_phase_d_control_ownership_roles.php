<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase D (Master Roadmap #29) — Control Ownership Roles.
 *
 * Adds nullable `performer_id` and `reviewer_id` foreign keys to `controls`
 * so every control can distinguish Owner, Performer, and Reviewer.
 * Compatible with MariaDB 10.4 and MySQL 8.0.46.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('controls')) {
            return;
        }

        Schema::table('controls', function (Blueprint $table) {
            if (! Schema::hasColumn('controls', 'performer_id')) {
                $table->unsignedBigInteger('performer_id')->nullable()->after('owner_id');
                $table->foreign('performer_id', 'fk_controls_performer')
                    ->references('id')->on('users')
                    ->nullOnDelete();
                $table->index('performer_id', 'idx_controls_performer');
            }

            if (! Schema::hasColumn('controls', 'reviewer_id')) {
                $table->unsignedBigInteger('reviewer_id')->nullable()->after('performer_id');
                $table->foreign('reviewer_id', 'fk_controls_reviewer')
                    ->references('id')->on('users')
                    ->nullOnDelete();
                $table->index('reviewer_id', 'idx_controls_reviewer');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('controls')) {
            return;
        }

        Schema::table('controls', function (Blueprint $table) {
            if (Schema::hasColumn('controls', 'reviewer_id')) {
                $table->dropForeign('fk_controls_reviewer');
                $table->dropIndex('idx_controls_reviewer');
                $table->dropColumn('reviewer_id');
            }

            if (Schema::hasColumn('controls', 'performer_id')) {
                $table->dropForeign('fk_controls_performer');
                $table->dropIndex('idx_controls_performer');
                $table->dropColumn('performer_id');
            }
        });
    }
};
