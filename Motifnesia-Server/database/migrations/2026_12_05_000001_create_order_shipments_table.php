<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('delivery_recipient')->nullable();
        });

        Schema::create('order_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('recipient_name', 120);
            $table->string('recipient_phone', 25);
            $table->text('address');
            $table->string('carrier', 120);
            $table->string('service', 120);
            $table->string('tracking_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('photo_path');
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipments');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('delivery_recipient'));
    }
};
