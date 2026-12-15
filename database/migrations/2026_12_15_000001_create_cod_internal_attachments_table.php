<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_internal_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cod_id')->constrained('cods')->cascadeOnDelete();
            $table->string('disk', 30)->default('private');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('stored_name', 255);
            $table->string('extension', 10);
            $table->string('mime_type', 100);
            // No application size cap: must not overflow above 4 GB.
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['cod_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Metadata only; files under cods/*/internal/ are not removed here.
        Schema::dropIfExists('cod_internal_attachments');
    }
};
