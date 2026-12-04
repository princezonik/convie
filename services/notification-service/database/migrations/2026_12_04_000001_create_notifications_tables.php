<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // user, vendor
            $table->unsignedBigInteger('ref_id');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->timestamps();
            $table->unique(['kind', 'ref_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('channel', 10);
            $table->string('template', 40);
            $table->string('recipient');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->json('data')->nullable();
            $table->string('status', 10);
            $table->string('event_id', 64)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'template', 'channel', 'recipient'], 'notifications_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('contacts');
    }
};
