<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('shop_products', 'barcode')) {
            Schema::table('shop_products', function (Blueprint $table) {
                $table->string('barcode', 128)->nullable()->after('sku');
                $table->index(['tenant_id', 'barcode']);
            });
        }

        if (! Schema::hasTable('shop_scanner_sessions')) {
            Schema::create('shop_scanner_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->timestamp('paired_at')->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shop_scanner_scans')) {
            Schema::create('shop_scanner_scans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_scanner_session_id')
                    ->constrained('shop_scanner_sessions')
                    ->cascadeOnDelete();
                $table->foreignId('shop_product_id')
                    ->constrained('shop_products')
                    ->cascadeOnDelete();
                $table->string('scanned_code', 128);
                $table->foreignId('scanned_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();

                $table->index(['shop_scanner_session_id', 'consumed_at'], 'shop_scans_session_consumed_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_scanner_scans');
        Schema::dropIfExists('shop_scanner_sessions');

        if (Schema::hasColumn('shop_products', 'barcode')) {
            Schema::table('shop_products', function (Blueprint $table) {
                $table->dropIndex(['tenant_id', 'barcode']);
                $table->dropColumn('barcode');
            });
        }
    }
};
