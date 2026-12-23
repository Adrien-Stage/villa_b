<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('journal_entries', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('validated_by');
                $table->index('updated_by');
            }
            if (! Schema::hasColumn('journal_entries', 'last_edited_at')) {
                $table->timestamp('last_edited_at')->nullable()->after('updated_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            if (Schema::hasColumn('journal_entries', 'updated_by')) {
                $table->dropIndex(['updated_by']);
                $table->dropColumn('updated_by');
            }
            if (Schema::hasColumn('journal_entries', 'last_edited_at')) {
                $table->dropColumn('last_edited_at');
            }
        });
    }
};
