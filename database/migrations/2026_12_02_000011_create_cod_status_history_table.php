<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cod_id')->constrained('cods')->cascadeOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('cod_statuses')->restrictOnDelete();
            $table->foreignId('to_status_id')->constrained('cod_statuses')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            // Append-only: no updated_at column and no update/delete route.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['cod_id', 'created_at']);
            $table->index(['actor_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cod_status_history');
    }
};
