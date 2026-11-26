<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Actividad reciente» y «archivos de hoy» del Panel General ordenan y filtran por created_at: con decenas de miles de archivos,
 * sin este índice se leía toda la tabla en cada visita.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('customer_files', 'customer_files_created_at_index')) {
            return;
        }

        Schema::table('customer_files', function (Blueprint $table) {
            $table->index('created_at', 'customer_files_created_at_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('customer_files', 'customer_files_created_at_index')) {
            return;
        }

        Schema::table('customer_files', function (Blueprint $table) {
            $table->dropIndex('customer_files_created_at_index');
        });
    }
};
