<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gambar_produk', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('produk_id')->index();
            $table->foreign('produk_id')->references('id')->on('produk')->cascadeOnDelete();
            $table->string('path', 255);
        });

        Schema::table('produk', function (Blueprint $table) {
            $table->foreignId('id_gambar_produk')->nullable()->constrained('gambar_produk')->nullOnDelete();
        });

        DB::table('produk')->whereNotNull('gambar')->where('gambar', '!=', '')
            ->select('id', 'gambar')->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    $photo = DB::table('gambar_produk')->insertGetId([
                        'produk_id' => $product->id,
                        'path' => $product->gambar,
                    ]);
                    DB::table('produk')->where('id', $product->id)->update(['id_gambar_produk' => $photo]);
                }
            });

        Schema::table('produk', fn (Blueprint $table) => $table->dropColumn('gambar'));
    }

    public function down(): void
    {
        Schema::table('produk', fn (Blueprint $table) => $table->string('gambar', 255)->nullable());

        DB::table('produk')->join('gambar_produk', 'produk.id_gambar_produk', '=', 'gambar_produk.id')
            ->select('produk.id', 'gambar_produk.path')->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    DB::table('produk')->where('id', $product->id)->update(['gambar' => $product->path]);
                }
            }, 'produk.id', 'id');

        Schema::table('produk', fn (Blueprint $table) => $table->dropConstrainedForeignId('id_gambar_produk'));
        Schema::dropIfExists('gambar_produk');
    }
};
