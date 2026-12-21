<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Socle « Reprise des données » : dossiers de migration d'établissement et
 * périodes d'indisponibilité, carnets de saisie, pièces typées avec clé unique
 * anti-doublon, justificatifs privés, tables de correspondance et archive P2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_cases', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('type', 20); // 'migration' | 'outage'
            $table->string('title', 180);
            $table->string('source_system', 120);
            $table->string('timezone', 60)->default('Africa/Douala');
            $table->timestamp('cutover_at')->nullable();
            $table->timestamp('period_start_at')->nullable();
            $table->timestamp('period_end_at')->nullable();
            $table->json('services');
            $table->string('status', 30)->default('draft'); // draft | in_progress | reconciled | closed
            $table->json('reference_totals')->nullable();
            $table->text('notes')->nullable();
            $table->text('rollback_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->timestamps();

            $table->index(['type', 'status']);
        });

        Schema::create('recovery_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_case_id')->constrained('recovery_cases')->cascadeOnDelete();
            $table->string('service', 40);
            $table->foreignId('point_of_sale_id')->nullable()->constrained('points_of_sale')->nullOnDelete();
            $table->string('source_name', 120);
            $table->string('series_code', 40);
            $table->unsignedInteger('expected_start_number')->nullable();
            $table->unsignedInteger('expected_end_number')->nullable();
            $table->unsignedInteger('expected_count')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['recovery_case_id', 'service']);
        });

        Schema::create('recovery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_case_id')->constrained('recovery_cases')->cascadeOnDelete();
            $table->foreignId('recovery_register_id')->nullable()->constrained('recovery_registers')->nullOnDelete();
            $table->string('service', 40);
            $table->string('document_type', 60);
            $table->string('source_origin', 80);
            $table->string('external_reference', 120);
            $table->string('content_hash', 64);
            $table->timestamp('real_occurred_at');
            $table->date('business_date');
            $table->date('accounting_date')->nullable();
            $table->string('paper_author_name', 120)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->bigInteger('amount_cents')->default(0);
            $table->bigInteger('deposit_cents')->default(0);
            $table->string('cash_handling', 40)->default('none');
            $table->string('status', 30)->default('draft');
            $table->json('payload');
            $table->json('preview_impact')->nullable();
            $table->json('validation_errors')->nullable();
            $table->string('matched_model_type', 120)->nullable();
            $table->unsignedBigInteger('matched_model_id')->nullable();
            $table->string('target_model_type', 120)->nullable();
            $table->unsignedBigInteger('target_model_id')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->unique(['source_origin', 'document_type', 'external_reference'], 'recovery_items_unique_identity');
            $table->index(['recovery_case_id', 'service', 'status']);
            $table->index(['business_date', 'service']);
        });

        Schema::create('recovery_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_case_id')->constrained('recovery_cases')->cascadeOnDelete();
            $table->foreignId('recovery_item_id')->nullable()->constrained('recovery_items')->nullOnDelete();
            $table->string('title', 160);
            $table->string('disk', 30)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['recovery_case_id', 'recovery_item_id']);
        });

        Schema::create('recovery_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('source_origin', 80);
            $table->string('mapping_type', 40);
            $table->string('external_key', 120);
            $table->string('internal_id', 120);
            $table->string('internal_label', 160)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source_origin', 'mapping_type', 'external_key'], 'recovery_mappings_unique');
        });

        Schema::create('recovery_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recovery_case_id')->constrained('recovery_cases')->cascadeOnDelete();
            $table->foreignId('recovery_item_id')->nullable()->constrained('recovery_items')->nullOnDelete();
            $table->string('source_origin', 80);
            $table->string('document_type', 50);
            $table->string('external_number', 120);
            $table->date('document_date');
            $table->string('third_party_name', 160)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->bigInteger('total_cents')->default(0);
            $table->bigInteger('paid_cents')->default(0);
            $table->bigInteger('tax_cents')->default(0);
            $table->string('payment_status', 40)->default('paid');
            $table->json('lines_summary')->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('disk', 30)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['document_date', 'document_type']);
            $table->index('external_number');
            $table->index('third_party_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_archives');
        Schema::dropIfExists('recovery_mappings');
        Schema::dropIfExists('recovery_attachments');
        Schema::dropIfExists('recovery_items');
        Schema::dropIfExists('recovery_registers');
        Schema::dropIfExists('recovery_cases');
    }
};
