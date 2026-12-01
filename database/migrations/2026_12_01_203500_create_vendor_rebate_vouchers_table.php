<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_rebate_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no')->unique();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->date('voucher_date');
            $table->decimal('total_rebate', 15, 2)->default(0);
            $table->unsignedInteger('items_count')->default(0);
            $table->text('remarks')->nullable();
            $table->string('status', 30)->default('posted');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vendor_rebate_voucher_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_rebate_voucher_id')->index();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->unsignedBigInteger('purchase_id')->nullable()->index();
            $table->unsignedBigInteger('purchase_item_id')->nullable();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('product_serial_id')->nullable()->index();
            $table->string('serial_number')->nullable()->index();
            $table->string('model')->nullable();
            $table->decimal('original_purchase_price', 15, 2)->default(0);
            $table->decimal('previous_cost_price', 15, 2)->default(0);
            $table->decimal('new_cost_price', 15, 2)->default(0);
            $table->decimal('remaining_stock', 15, 4)->default(1);
            $table->decimal('rebate_amount', 15, 2)->default(0);
            $table->timestamps();

            $table->foreign('vendor_rebate_voucher_id')
                ->references('id')
                ->on('vendor_rebate_vouchers')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_rebate_voucher_items');
        Schema::dropIfExists('vendor_rebate_vouchers');
    }
};
