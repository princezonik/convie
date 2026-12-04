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
            $table->char('currency', 3);
            $table->timestamp('approved_at')->nullable();
            $table->boolean('suspended')->default(false);
            $table->boolean('held')->default(false);
            $table->string('hold_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('type', 20); // asset, liability, revenue, fx
            $table->char('currency', 3);
            $table->unsignedBigInteger('vendor_id')->nullable()->index();
            $table->timestamps();
        });

        // Append-only: corrections are reversing entries, never updates.
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key')->unique();
            $table->string('type', 40)->index();
            $table->string('description');
            $table->unsignedBigInteger('vendor_id')->nullable()->index();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained();
            $table->foreignId('ledger_account_id')->constrained();
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->char('currency', 3);
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sub_order_id')->unique();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('release_at')->nullable()->index();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->index(); // in_transit, paid, failed
            $table->string('transfer_reference')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payouts', 'releases', 'journal_lines', 'journal_entries', 'ledger_accounts', 'vendors'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
