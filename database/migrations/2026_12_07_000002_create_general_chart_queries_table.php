<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('general_chart_queries', function (Blueprint $table) {
            $table->id();
            // Quién consultó y de quién
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date_from');
            $table->date('date_to');
            // Totales que se veían al consultar; vacío = esa fuente no estaba disponible
            $table->unsignedInteger('cron_seconds')->nullable();
            $table->unsignedInteger('clock_seconds')->nullable();
            $table->unsignedInteger('mc_seconds')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('general_chart_queries');
    }
};
