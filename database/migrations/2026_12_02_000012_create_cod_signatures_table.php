<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cod_id')->unique()->constrained('cods')->cascadeOnDelete();
            $table->foreignId('signed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('signer_name', 150);
            $table->timestamp('signed_at');
            $table->char('integrity_hash', 64);
            $table->json('payload_snapshot');
            $table->timestamps();

            $table->index(['signed_by_user_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cod_signatures');
    }
};
