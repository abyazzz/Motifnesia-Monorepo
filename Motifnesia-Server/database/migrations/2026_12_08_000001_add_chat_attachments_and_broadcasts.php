<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id');
            $table->string('title');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->timestamps();
            $table->unique(['sender_id', 'request_id']);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->json('product')->nullable();
            $table->uuid('client_id')->nullable();
            $table->foreignId('broadcast_id')->nullable()->constrained('chat_broadcasts')->nullOnDelete();
            $table->unique(['client_id', 'sender_id']);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('broadcast_id');
            $table->dropUnique(['client_id', 'sender_id']);
            $table->dropColumn(['product', 'client_id']);
        });

        Schema::dropIfExists('chat_broadcasts');
    }
};
