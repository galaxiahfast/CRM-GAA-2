<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Se conserva el índice único por pareja (subordinado, jefe). Solo se
        // retira la regla anterior que impedía compartir una jefatura.
        if (Schema::hasIndex('user_hierarchy_relations', 'user_hierarchy_one_superior_unique')) {
            Schema::table('user_hierarchy_relations', function (Blueprint $table): void {
                $table->dropUnique('user_hierarchy_one_superior_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('user_hierarchy_relations', 'user_hierarchy_one_superior_unique')) {
            return;
        }

        // Para que una reversión sea determinista, conserva la relación más
        // antigua de cada persona antes de restaurar la regla de un solo jefe.
        DB::table('user_hierarchy_relations')
            ->select('subordinate_id')
            ->groupBy('subordinate_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('subordinate_id')
            ->each(function ($subordinateId): void {
                $relationIds = DB::table('user_hierarchy_relations')
                    ->where('subordinate_id', $subordinateId)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->pluck('id');

                DB::table('user_hierarchy_relations')
                    ->whereIn('id', $relationIds->slice(1)->all())
                    ->delete();
            });

        Schema::table('user_hierarchy_relations', function (Blueprint $table): void {
            $table->unique('subordinate_id', 'user_hierarchy_one_superior_unique');
        });
    }
};
