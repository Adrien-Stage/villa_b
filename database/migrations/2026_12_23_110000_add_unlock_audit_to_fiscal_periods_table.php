<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_periods', function (Blueprint $table) {
            $table->timestamp('unlocked_at')->nullable()->after('locked_by');
            // Identifiant conservé même si le compte utilisateur est supprimé (évite aussi la reconstruction SQLite).
            $table->unsignedBigInteger('unlocked_by')->nullable()->index()->after('unlocked_at');
            $table->string('unlock_reason', 255)->nullable()->after('unlocked_by');
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_periods', function (Blueprint $table) {
            $table->dropIndex(['unlocked_by']);
            $table->dropColumn(['unlocked_at', 'unlocked_by', 'unlock_reason']);
        });
    }
};
