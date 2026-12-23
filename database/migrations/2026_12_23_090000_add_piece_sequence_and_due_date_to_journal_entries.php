<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->string('piece_number', 24)->nullable()->unique()->after('reference');
            $table->string('invoice_number', 80)->nullable()->after('piece_number');
            $table->date('due_date')->nullable()->after('value_date');
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->string('account_kind', 16)->default('general')->after('account_code');
            $table->date('due_date')->nullable()->after('analytic_center');
        });
    }

    public function down(): void
    {
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->dropColumn(['account_kind', 'due_date']);
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropUnique(['piece_number']);
            $table->dropColumn(['piece_number', 'invoice_number', 'due_date']);
        });
    }
};
