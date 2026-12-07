<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductPhotoTest extends TestCase
{
    public function test_edit_relays_replacement_addition_and_removal_to_server(): void
    {
        $endpoint = config('motifnesia.api_url').'/admin/products/7/update';
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(['success' => true])]);

        $this->withSession(['motifnesia_token' => 'fixture-token'])
            ->withHeader('Accept', 'application/json')
            ->post('/admin/products/7/update', [
                'replace_images' => [42 => UploadedFile::fake()->image('replacement.png')],
                'images' => [UploadedFile::fake()->image('extra.png')],
                'remove_photo_ids' => [31],
            ])->assertOk()->assertJsonPath('success', true);

        Http::assertSentCount(1);
        [$request] = Http::recorded()->first();
        $this->assertEquals($endpoint, $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer fixture-token'));
        $this->assertStringContainsString('name="replace_images[42]"; filename="replacement.png"', $request->body());
        $this->assertStringContainsString('name="images[0]"; filename="extra.png"', $request->body());
        $this->assertStringContainsString('name="remove_photo_ids[0]"', $request->body());
    }

    public function test_customer_detail_renders_each_gallery_photo_and_keeps_cart_action(): void
    {
        $first = 'https://fixtures.example/first.png';
        $second = 'https://fixtures.example/second.png';
        Http::preventStrayRequests();
        Http::fake([
            config('motifnesia.api_url').'/products/7' => Http::response([
                'page' => 'customer.pages.detailProduct',
                'viewer' => null,
                'data' => [
                    'product' => [
                        'id' => 7, 'nama' => 'Batik Uji', 'harga' => 120000, 'sku' => 'BATIK-7',
                        'stok' => 4, 'material' => 'Katun', 'proses' => 'Tulis', 'kategori' => 'Pria',
                        'deskripsi' => 'Deskripsi uji', 'size_stocks' => ['M' => 4],
                        'sleeves' => ['pendek' => 'Lengan Pendek', 'panjang' => 'Lengan Panjang'],
                        'sizes' => ['S', 'M', 'L', 'XL'],
                        'variant_stocks' => ['pendek' => ['M' => 1], 'panjang' => ['M' => 3]],
                        'photos' => [['id' => 1, 'url' => $first], ['id' => 2, 'url' => $second]],
                    ],
                    'relatedProducts' => ['_type' => 'collection', 'items' => []],
                    'reviews' => ['_type' => 'collection', 'items' => []],
                ],
            ]),
        ]);

        $this->get('/products/7')->assertOk()
            ->assertSee('data-photo-url="'.$first.'"', false)
            ->assertSee('data-photo-url="'.$second.'"', false)
            ->assertSee('aria-label="Lengan Pendek, ukuran M, 1 pcs"', false)
            ->assertSee('aria-label="Lengan Panjang, ukuran M, 3 pcs"', false)
            ->assertDontSee('4 pcs')
            ->assertSee('Tambahkan ke Keranjang')
            ->assertDontSee('Beli via WA');
    }
}
