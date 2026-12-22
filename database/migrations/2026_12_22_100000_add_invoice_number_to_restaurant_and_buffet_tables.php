<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('restaurant_customer_orders') && ! Schema::hasColumn('restaurant_customer_orders', 'invoice_number')) {
            Schema::table('restaurant_customer_orders', function (Blueprint $table) {
                $table->string('invoice_number', 40)->nullable()->unique()->after('id');
            });
        }

        if (Schema::hasTable('restaurant_buffet_entries') && ! Schema::hasColumn('restaurant_buffet_entries', 'invoice_number')) {
            Schema::table('restaurant_buffet_entries', function (Blueprint $table) {
                $table->string('invoice_number', 40)->nullable()->unique()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('restaurant_customer_orders') && Schema::hasColumn('restaurant_customer_orders', 'invoice_number')) {
            Schema::table('restaurant_customer_orders', function (Blueprint $table) {
                $table->dropUnique(['invoice_number']);
                $table->dropColumn('invoice_number');
            });
        }

        if (Schema::hasTable('restaurant_buffet_entries') && Schema::hasColumn('restaurant_buffet_entries', 'invoice_number')) {
            Schema::table('restaurant_buffet_entries', function (Blueprint $table) {
                $table->dropUnique(['invoice_number']);
                $table->dropColumn('invoice_number');
            });
        }
    }
};
