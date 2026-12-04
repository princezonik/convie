<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Projection of vendor-service, kept current from vendor events.
        Schema::create('vendors', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->primary();
            $table->unsignedBigInteger('owner_user_id')->index();
            $table->string('name');
            $table->string('slug');
            $table->char('country', 2);
            $table->char('currency', 3);
            $table->string('status', 20);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category', 40)->index();
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->unsignedInteger('stock')->default(0);
            $table->json('images')->nullable();
            $table->string('status', 20)->default('pending_review');
            $table->string('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_key')->index();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->string('status', 20)->default('reserved');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('products');
        Schema::dropIfExists('vendors');
    }
};
