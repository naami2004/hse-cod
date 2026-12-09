<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_group_roles', function (Blueprint $table) {
            $table->id();
            $table->string('ad_group_dn_or_name', 191)->unique();
            $table->string('role', 30);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_group_roles');
    }
};
