<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laureates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laureate_period_id')->constrained('laureate_periods')->cascadeOnDelete();
            $table->foreignId('cod_id')->constrained('cods')->restrictOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->foreignId('selected_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('selected_at');
            $table->timestamps();

            $table->unique(['laureate_period_id', 'cod_id']);
            $table->unique(['laureate_period_id', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laureates');
    }
};
