<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A suspended shop asks to be reopened after fixing the problem. At most one open appeal per shop.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_appeals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->string('status', 16)->default('PENDING');
            $table->string('message', 2000);
            $table->string('admin_note', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('decided_at', 6)->nullable();
            $table->unsignedBigInteger('pending_shop_id')->nullable()->storedAs("CASE WHEN status = 'PENDING' THEN shop_id ELSE NULL END")->unique();
            $table->index(['status', 'created_at', 'id']);
            $table->index(['shop_id', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `shop_appeals` ADD CONSTRAINT `shop_appeals_status_enum_check` CHECK (`status` IN ('PENDING', 'APPROVED', 'REJECTED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_appeals');
    }
};
