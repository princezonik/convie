<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->primary();
            $table->unsignedBigInteger('owner_user_id')->index();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->unsignedBigInteger('buyer_id')->index();
            $table->string('buyer_email');
            $table->char('country', 2);
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('shipping_minor');
            $table->unsignedBigInteger('total_minor');
            $table->string('status', 20)->default('pending_payment')->index();
            $table->string('cancel_reason', 40)->nullable();
            $table->string('payment_reference')->nullable()->index();
            $table->string('payment_gateway', 20)->nullable();
            $table->json('shipping_address');
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sub_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->string('vendor_name')->nullable();
            $table->char('vendor_currency', 3);
            $table->string('status', 20)->default('pending_payment')->index();
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('shipping_minor');
            $table->unsignedBigInteger('commission_minor');
            $table->unsignedBigInteger('vendor_net_minor');
            $table->unsignedBigInteger('charged_total_minor');
            $table->decimal('fx_rate', 20, 10);
            $table->decimal('fx_spread', 6, 4);
            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('name');
            $table->string('category', 40)->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('charged_unit_price_minor');
            $table->unsignedBigInteger('commission_minor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('sub_orders');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('vendors');
    }
};
