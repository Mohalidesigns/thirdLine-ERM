<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('business_processes')) {
            return;
        }

        // Align column length with StoreProcessRequest / UpdateProcessRequest (max:32).
        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('code', 32)->nullable()->change();
        });

        // Reconcile any pre-existing duplicate (organization_id, code) pairs before
        // adding the unique constraint. Keep the lowest id intact and suffix later rows.
        $duplicates = DB::table('business_processes')
            ->select('organization_id', 'code')
            ->whereNotNull('code')
            ->groupBy('organization_id', 'code')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('business_processes')
                ->where('organization_id', $dup->organization_id)
                ->where('code', $dup->code)
                ->orderBy('id')
                ->get(['id', 'code']);

            foreach ($rows->slice(1) as $row) {
                $suffix = '-'.$row->id;
                $newCode = substr((string) $row->code, 0, max(1, 32 - strlen($suffix))).$suffix;

                DB::table('business_processes')
                    ->where('id', $row->id)
                    ->update(['code' => $newCode]);
            }
        }

        Schema::table('business_processes', function (Blueprint $table) {
            $table->unique(['organization_id', 'code'], 'bp_org_code_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('business_processes')) {
            return;
        }

        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropUnique('bp_org_code_unique');
        });
    }
};
