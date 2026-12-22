<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_orders') || ! Schema::hasColumn('shop_orders', 'payment_method')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_orders DROP CONSTRAINT IF EXISTS shop_orders_payment_method_check');
            DB::statement('ALTER TABLE shop_orders ALTER COLUMN payment_method TYPE VARCHAR(50)');

            return;
        }

        Schema::table('shop_orders', function (Blueprint $table) {
            $table->string('payment_method', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shop_orders') || ! Schema::hasColumn('shop_orders', 'payment_method')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_orders ALTER COLUMN payment_method TYPE VARCHAR(255)');
        }
    }
};
