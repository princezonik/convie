<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('order_number', 20)->nullable();
            $table->unsignedBigInteger('buyer_id')->index();
            $table->string('email');
            $table->char('country', 2);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_reference')->nullable();
            $table->text('authorization_url')->nullable();
            $table->text('callback_url');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->string('failure_reason')->nullable();
            $table->string('fake_outcome', 10)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->unsignedBigInteger('sub_order_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('amount_minor');
            $table->char('vendor_currency', 3);
            $table->unsignedBigInteger('vendor_amount_minor');
            $table->unsignedBigInteger('commission_reversed_minor');
            $table->string('status', 20);
            $table->string('gateway_refund_id')->nullable();
            $table->string('reason', 500);
            $table->timestamps();
            $table->unique(['payment_id', 'sub_order_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_key');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_key']);
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->unsignedBigInteger('payout_id')->unique();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('gateway', 20);
            $table->string('gateway_transfer_id')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('failure_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('vendor_subaccounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            $table->string('gateway', 20);
            $table->string('subaccount_code');
            $table->timestamps();
            $table->unique(['vendor_id', 'gateway']);
        });
    }

    public function down(): void
    {
        foreach (['vendor_subaccounts', 'transfers', 'webhook_events', 'refunds', 'payments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
