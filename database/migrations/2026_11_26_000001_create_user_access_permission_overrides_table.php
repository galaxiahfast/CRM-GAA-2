<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_access_permission_overrides', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('access_permission_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_allowed');
            $table->timestamps();
            $table->primary(['user_id', 'access_permission_id'], 'user_access_permission_override_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_access_permission_overrides');
    }
};
