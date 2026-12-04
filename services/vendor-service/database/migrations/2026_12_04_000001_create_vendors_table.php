<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_user_id')->unique(); // owned by auth-service
            $table->string('business_name');
            $table->string('slug')->unique();
            $table->string('business_type', 20);
            $table->char('country', 2);
            $table->char('currency', 3);
            $table->string('email');
            $table->string('phone', 20);
            $table->string('address');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('status_reason')->nullable();
            $table->string('kyc_id_type', 20);
            $table->text('kyc_id_number'); // encrypted
            $table->string('payout_method', 20);
            $table->string('payout_bank_code', 20)->nullable();
            $table->string('payout_bank_name')->nullable();
            $table->text('payout_account_number'); // encrypted
            $table->string('payout_account_last4', 4);
            $table->string('payout_account_name');
            $table->string('payout_provider', 30)->nullable(); // mobile money network
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vendor_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_status_changes');
        Schema::dropIfExists('vendors');
    }
};
