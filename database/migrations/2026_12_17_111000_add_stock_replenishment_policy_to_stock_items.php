<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->decimal('safety_stock', 12, 3)->nullable()->after('min_stock');
            $table->decimal('average_daily_consumption', 12, 3)->nullable()->after('safety_stock');
            $table->decimal('target_stock', 12, 3)->nullable()->after('average_daily_consumption');
            $table->unsignedSmallInteger('supplier_delivery_lead_time_days')->nullable()->after('target_stock');
        });
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropColumn([
                'safety_stock',
                'average_daily_consumption',
                'target_stock',
                'supplier_delivery_lead_time_days',
            ]);
        });
    }
};
