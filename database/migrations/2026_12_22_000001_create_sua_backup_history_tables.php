<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Respaldos de SUA: folios de los respaldos renombrados, inventario de la carpeta compartida (lo que había en la última
 * revisión) e historial de todo lo que pasa en ella. Nada de esto borra archivos: solo los describe.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un folio por cada RESPSUA.TBK que el CRM renombró («2026-12-22_F00015_RESPSUA.TBK»). Nunca se reutiliza.
        Schema::create('sua_backup_folios', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('folio')->unique();
            // Carpeta del usuario (vacía si el archivo estaba suelto en la raíz) y ruta relativa a la carpeta compartida
            $table->string('machine')->default('');
            $table->string('original_path', 1024);
            $table->string('file_name');
            $table->string('relative_path', 1024);
            $table->unsignedBigInteger('bytes')->default(0);
            // Cuándo se hizo el respaldo (fecha de modificación del archivo) y cuándo se renombró
            $table->dateTime('backup_at');
            $table->dateTime('renamed_at');
            $table->timestamps();
        });

        // Lo que había en la carpeta en la última revisión: así se nota lo que aparece, cambia, se mueve o desaparece.
        Schema::create('sua_backup_entries', function (Blueprint $table) {
            $table->id();
            $table->string('path_hash', 64)->unique();
            $table->string('relative_path', 1024);
            $table->string('machine')->default('');
            $table->boolean('is_dir')->default(false);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedBigInteger('modified_ts')->default(0);
            // La carpeta existe pero no se pudo abrir (sin permiso)
            $table->boolean('denied')->default(false);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            // Ya no está en la carpeta (se conserva el renglón para saber qué hubo)
            $table->dateTime('missing_at')->nullable();
            $table->timestamps();
            $table->index(['machine', 'missing_at']);
        });

        // Historial: cada cambio de la carpeta y cada acción del CRM sobre ella (renombrar, descargar, copiar a USB…).
        Schema::create('sua_backup_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('machine')->default('');
            $table->string('relative_path', 1024)->nullable();
            $table->string('previous_path', 1024)->nullable();
            $table->unsignedInteger('folio')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedBigInteger('previous_bytes')->nullable();
            $table->string('message', 1024)->nullable();
            // Quién lo hizo, si fue una persona desde el CRM (descargas, copias a USB)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['machine', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sua_backup_events');
        Schema::dropIfExists('sua_backup_entries');
        Schema::dropIfExists('sua_backup_folios');
    }
};
