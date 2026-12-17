<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Returns are settled between buyer and seller; a buyer who disagrees reports the shop, with the order or return
// and photos, and an administrator decides a sanction. shop_sanctions: warning, fewer recommendations N days, the
// trusted badge taken away, the shop hidden N days, the shop locked; lifted when it ends or when an appeal (one per
// sanction) is approved. shops.sanction_hidden_at: hidden by a sanction now. return_requests.refund_paid_by: who
// paid the refund (SELLER from now on; empty on older rows: the platform for ZaloPay orders, the seller for COD).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_sanctions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->string('type', 16);
            $table->string('reason', 1000);
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6)->nullable();
            $table->dateTime('lifted_at', 6)->nullable();
            $table->string('lift_reason', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['shop_id', 'lifted_at', 'ends_at']);
            $table->index(['lifted_at', 'ends_at']);
        });
        DB::statement("ALTER TABLE shop_sanctions ADD CONSTRAINT shop_sanctions_type_check CHECK (type IN ('WARNING', 'DEMOTE', 'REMOVE_BADGE', 'HIDE', 'LOCK'))");
        DB::statement('ALTER TABLE shop_sanctions ADD CONSTRAINT shop_sanctions_time_check CHECK (ends_at IS NULL OR ends_at > starts_at)');

        Schema::table('reports', function (Blueprint $table): void {
            $table->foreignId('shop_order_id')->nullable()->after('target_name')->constrained('shop_orders')->nullOnDelete();
            $table->foreignId('return_request_id')->nullable()->after('shop_order_id')->constrained('return_requests')->nullOnDelete();
            $table->json('evidence')->nullable()->after('description');
        });
        Schema::table('shops', function (Blueprint $table): void {
            $table->dateTime('sanction_hidden_at', 6)->nullable()->after('deposit_refund_due_at');
        });
        Schema::table('shop_appeals', function (Blueprint $table): void {
            $table->foreignId('sanction_id')->nullable()->after('owner_id')->unique()->constrained('shop_sanctions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->string('refund_paid_by', 16)->nullable()->after('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->dropColumn('refund_paid_by');
        });
        Schema::table('shop_appeals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sanction_id');
        });
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn('sanction_hidden_at');
        });
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('return_request_id');
            $table->dropConstrainedForeignId('shop_order_id');
            $table->dropColumn('evidence');
        });
        Schema::dropIfExists('shop_sanctions');
    }
};
