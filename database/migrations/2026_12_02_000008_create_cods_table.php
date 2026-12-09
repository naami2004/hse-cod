<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cods', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->unsignedSmallInteger('number_year');
            $table->unsignedInteger('number_seq');
            $table->foreignId('cod_type_id')->constrained('cod_types')->restrictOnDelete();
            $table->foreignId('status_id')->constrained('cod_statuses')->restrictOnDelete();
            $table->foreignId('site_id')->constrained('sites')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('location_free_text', 150)->nullable();
            $table->date('observed_date');
            $table->time('observed_time');
            $table->text('observation');
            $table->text('immediate_corrective_actions')->nullable();
            $table->boolean('hse_informed');
            $table->text('improvement_proposal')->nullable();
            $table->string('observer_name', 150)->nullable();
            $table->foreignId('observer_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('observer_service', 150)->nullable();
            $table->text('preventive_curative_actions')->nullable();
            $table->foreignId('responsible_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->boolean('potential_risk_gte3')->nullable();
            $table->string('reveil_report_number', 100)->nullable();
            $table->boolean('other_case')->default(false);
            $table->text('other_case_details')->nullable();
            $table->string('closure_name', 150)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('initiator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_anonymous')->default(false);
            $table->timestamps();

            $table->unique(['number_year', 'number_seq']);
            $table->index(['status_id', 'observed_date']);
            $table->index(['site_id', 'observed_date']);
            $table->index('responsible_department_id');
            $table->index('initiator_id');
            $table->index('created_at');
            $table->index('is_anonymous');
            $table->index('closed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cods');
    }
};
