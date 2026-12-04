<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only record of every back-office action (NFR-09).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->index();
            $table->string('actor_email');
            $table->string('action', 60)->index();
            $table->string('target_type', 30);
            $table->string('target_id', 40);
            $table->string('reason', 500)->nullable();
            $table->json('payload')->nullable();
            $table->string('outcome', 10);
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
