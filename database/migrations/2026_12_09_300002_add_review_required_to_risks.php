<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('risks') && ! Schema::hasColumn('risks', 'review_required')) {
            Schema::table('risks', function (Blueprint $table): void {
                $table->boolean('review_required')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('risks') && Schema::hasColumn('risks', 'review_required')) {
            Schema::table('risks', function (Blueprint $table): void {
                $table->dropColumn('review_required');
            });
        }
    }
};
