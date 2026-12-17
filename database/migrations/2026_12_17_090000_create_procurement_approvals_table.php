<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('in_progress');
            $table->string('approval_step', 30)->nullable();
            $table->unsignedSmallInteger('approval_round')->default(1);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('draft');
            $table->string('approval_step', 30)->nullable();
            $table->unsignedSmallInteger('approval_round')->default(1);
        });

        DB::table('purchase_requests')->where('status', 'pending')->update([
            'approval_status' => 'in_progress',
            'approval_step' => 'purchasing_manager',
        ]);
        DB::table('purchase_requests')->whereIn('status', ['approved', 'converted'])->update([
            'approval_status' => 'validated',
            'approval_step' => null,
        ]);
        DB::table('purchase_requests')->where('status', 'rejected')->update([
            'approval_status' => 'rejected',
            'approval_step' => null,
        ]);
        DB::table('purchase_requests')->where('status', 'cancelled')->update([
            'approval_status' => 'cancelled',
            'approval_step' => null,
        ]);

        DB::table('purchase_orders')->where('status', 'draft')->update([
            'approval_status' => 'in_progress',
            'approval_step' => 'purchasing_manager',
        ]);
        DB::table('purchase_orders')->whereIn('status', ['sent', 'partially_received', 'received'])->update([
            'approval_status' => 'validated',
            'approval_step' => null,
        ]);
        DB::table('purchase_orders')->where('status', 'cancelled')->update([
            'approval_status' => 'cancelled',
            'approval_step' => null,
        ]);

        Schema::create('procurement_approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->unsignedSmallInteger('approval_round')->default(1);
            $table->string('step', 30);
            $table->string('decision', 20);
            $table->text('note')->nullable();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signed_name', 120)->nullable();
            $table->timestamp('acted_at');
            $table->timestamps();

            $table->unique(['approvable_type', 'approvable_id', 'approval_round', 'step'],
                'procurement_approvals_step_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_approvals');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['approval_status', 'approval_step', 'approval_round']);
        });

        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn(['approval_status', 'approval_step', 'approval_round']);
        });
    }
};
