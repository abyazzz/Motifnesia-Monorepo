<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metode_pembayaran', function (Blueprint $table) {
            $table->string('midtrans_channel', 16)->nullable()->unique();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('midtrans_channel', 16)->nullable();
            $table->text('midtrans_snap_token')->nullable();
            $table->timestamp('midtrans_page_expires_at')->nullable();
        });

        DB::table('metode_pembayaran')->insert([
            [
                'nama_pembayaran' => 'Mandiri Bill Payment',
                'deskripsi_pembayaran' => 'Bayar dengan kode pembayaran Bank Mandiri melalui Midtrans.',
                'midtrans_channel' => 'echannel',
            ],
            [
                'nama_pembayaran' => 'QRIS',
                'deskripsi_pembayaran' => 'Pindai QRIS yang ditampilkan oleh Midtrans.',
                'midtrans_channel' => 'other_qris',
            ],
        ]);
    }

    public function down(): void
    {
        if (DB::table('orders')->whereNotNull('midtrans_channel')->exists()) {
            throw new RuntimeException('Riwayat pesanan Midtrans harus dipertahankan saat rollback.');
        }

        DB::table('metode_pembayaran')->whereNotNull('midtrans_channel')->delete();

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['midtrans_channel', 'midtrans_snap_token', 'midtrans_page_expires_at']);
        });

        Schema::table('metode_pembayaran', function (Blueprint $table) {
            $table->dropUnique(['midtrans_channel']);
            $table->dropColumn('midtrans_channel');
        });
    }
};
