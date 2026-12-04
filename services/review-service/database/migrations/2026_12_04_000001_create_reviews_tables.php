<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('buyer_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('sub_order_id');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['buyer_id', 'product_id', 'sub_order_id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('buyer_id');
            $table->string('buyer_name');
            $table->unsignedBigInteger('sub_order_id');
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->default('published');
            $table->string('hidden_reason')->nullable();
            $table->timestamps();
            $table->unique(['buyer_id', 'product_id', 'sub_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('review_eligibilities');
    }
};
