<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->enum('action_type', ['Refund', 'Tukar Barang'])->nullable()->default(null)->change();
            $table->unsignedInteger('replacement_product_id')->nullable();
            $table->foreign('replacement_product_id')->references('id')->on('produk')->restrictOnDelete();
            $table->string('replacement_sleeve', 12)->nullable();
            $table->string('replacement_size', 5)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->unsignedInteger('received_qty')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('inspection_note')->nullable();
            $table->boolean('restocked')->default(false);
            $table->string('replacement_carrier', 80)->nullable();
            $table->string('replacement_tracking_number', 100)->nullable();
            $table->string('refund_proof')->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('return_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->string('path');
        });

        // Earlier approvals had no stock reservation or inspection. Preserve their status and evidence for Kasir to review.
        DB::table('returns')->whereIn('status', ['Disetujui', 'Diproses'])->update([
            'return_stage' => 'legacy_review',
        ]);
        DB::table('returns')->where('status', 'Pending')->update(['action_type' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('return_photos');
        DB::table('returns')->whereNull('action_type')->update(['action_type' => 'Refund']);
        Schema::table('returns', function (Blueprint $table) {
            $table->dropForeign(['replacement_product_id']);
            $table->dropForeign(['inspected_by']);
            $table->dropForeign(['refunded_by']);
            $table->dropColumn([
                'replacement_product_id', 'replacement_sleeve', 'replacement_size', 'received_at', 'received_qty', 'inspected_by',
                'inspection_note', 'restocked', 'replacement_carrier', 'replacement_tracking_number',
                'refund_proof', 'refund_reference', 'refunded_at', 'refunded_by',
            ]);
            $table->enum('action_type', ['Refund', 'Tukar Barang'])->default('Refund')->change();
        });
    }
};
