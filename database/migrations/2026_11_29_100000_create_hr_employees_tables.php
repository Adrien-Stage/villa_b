<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 RH : Dossier salarié, périodes d'emploi, contrats, pièces privées
 * et historique des changements depuis l'embauche.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 40)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('work_regime_id')->nullable()->constrained('work_regimes')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 120)->nullable();
            $table->string('nationality', 80)->nullable();
            $table->string('national_id_number', 80)->nullable();
            $table->string('cnps_number', 80)->nullable();
            $table->string('personal_email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();
            $table->string('job_title', 120);
            $table->string('status', 30)->default('actif');
            $table->date('hired_at')->nullable();
            $table->date('left_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('department_id');
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('hr_employment_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('job_title', 120);
            $table->date('started_at');
            $table->date('ended_at')->nullable();
            $table->string('end_reason', 160)->nullable();
            $table->boolean('is_current')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'is_current']);
        });

        Schema::create('hr_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('employment_period_id')->nullable()->constrained('hr_employment_periods')->nullOnDelete();
            $table->string('contract_type', 40);
            $table->string('reference', 80)->nullable();
            $table->string('job_title', 120);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->date('effective_at');
            $table->unsignedBigInteger('base_salary_cents')->nullable();
            $table->string('status', 30)->default('actif');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::create('hr_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('hr_contracts')->nullOnDelete();
            $table->foreignId('replaced_document_id')->nullable()->constrained('hr_documents')->nullOnDelete();
            $table->string('type', 50);
            $table->string('title', 160);
            $table->date('document_date')->nullable();
            $table->date('expires_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_current')->default(true);
            $table->boolean('is_confidential')->default(true);
            $table->string('disk', 30)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'type', 'is_current']);
        });

        Schema::create('hr_employee_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('event_type', 50);
            $table->date('effective_at');
            $table->string('summary', 255);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'effective_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_histories');
        Schema::dropIfExists('hr_documents');
        Schema::dropIfExists('hr_contracts');
        Schema::dropIfExists('hr_employment_periods');
        Schema::dropIfExists('hr_employees');
    }
};
