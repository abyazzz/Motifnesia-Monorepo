<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE = '/api/v1/admin/products/create';

    private string $uploadSandbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->uploadSandbox = sys_get_temp_dir().'/motifnesia-product-test-'.bin2hex(random_bytes(8));
        $this->app->usePublicPath($this->uploadSandbox);
    }

    protected function tearDown(): void
    {
        if (isset($this->uploadSandbox)) {
            File::deleteDirectory($this->uploadSandbox);
        }
        parent::tearDown();
    }

    public function test_gudang_can_add_five_photos_and_update_individual_photos(): void
    {
        $this->authenticateAdmin('gudang');
        $fields = array_diff_key($this->fields(), array_flip(['stock', 'ukuran', 'jenis_lengan']));
        $this->post(self::CREATE, $fields + [
            'images' => $this->images(5),
            'variant_stocks' => ['pendek' => ['M' => 1], 'panjang' => ['M' => 4]],
        ])->assertOk();
        $product = Produk::firstOrFail();
        $original = $product->photos()->get();
        $this->assertCount(5, $original);
        $this->assertSame($original[0]->id, $product->id_gambar_produk);

        $this->post($this->updateUrl($product), [
            'name' => 'Batik Galeri Revisi',
            'replace_images' => [$original[1]->id => UploadedFile::fake()->image('detail.png')],
            'remove_photo_ids' => [$original[0]->id],
            'images' => $this->images(1),
        ])->assertOk();

        $updated = $product->photos()->get();
        $this->assertCount(5, $updated);
        $this->assertSame($original[1]->id, $product->fresh()->id_gambar_produk);
        $this->assertNotSame($original[1]->path, $updated[0]->path);
        $this->assertFileExists(public_path($updated[0]->path));
        $this->assertSame($original[2]->path, $updated[1]->path);
        $this->assertDatabaseMissing('gambar_produk', ['id' => $original[0]->id]);

        $this->withToken('')->getJson('/api/v1/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.product.nama', 'Batik Galeri Revisi')
            ->assertJsonPath('data.product.gambar', $updated[0]->path)
            ->assertJsonPath('data.product.photos.0.id', $updated[0]->id)
            ->assertJsonPath('data.product.variant_stocks.pendek.M', 1)
            ->assertJsonPath('data.product.variant_stocks.panjang.M', 4)
            ->assertJsonCount(5, 'data.product.photos');

        $this->authenticateAdmin('gudang');
        $this->post('/api/v1/admin/products/'.$product->id.'/delete')->assertOk();
        $this->withToken('')->getJson('/api/v1/products/'.$product->id)->assertNotFound();
        $this->assertDatabaseHas('gambar_produk', ['id' => $updated[0]->id, 'produk_id' => $product->id]);
    }

    public function test_invalid_photo_changes_cannot_modify_products(): void
    {
        $this->authenticateAdmin('kasir');
        $this->post(self::CREATE, $this->fields() + ['images' => $this->images(1)])->assertForbidden();
        $this->authenticateAdmin('gudang');
        $this->postJson(self::CREATE, $this->fields())->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->post(self::CREATE, $this->fields() + ['images' => $this->images(6)])
            ->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->post(self::CREATE, $this->fields() + ['images' => [UploadedFile::fake()->create('bukan-gambar.pdf')]])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->assertDatabaseCount('produk', 0);

        $this->post(self::CREATE, $this->fields() + ['image' => $this->images(1)[0]])->assertOk();
        $product = Produk::firstOrFail();
        $this->postJson($this->updateUrl($product), ['stock' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('stock');
        $this->assertSame(5, $product->fresh()->stockForSize('M'));
        $photoId = $product->id_gambar_produk;
        $other = Produk::create(['nama_produk' => 'Produk lain']);
        $otherPhoto = $other->photos()->create(['path' => 'images/another.jpg']);
        $this->postJson($this->updateUrl($product), ['remove_photo_ids' => [$photoId]])
            ->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->post($this->updateUrl($product), [
            'name' => 'Jangan simpan',
            'replace_images' => [$otherPhoto->id => $this->images(1)[0]],
        ])->assertUnprocessable()->assertJsonValidationErrors('replace_images');
        $this->postJson($this->updateUrl($product), ['remove_photo_ids' => [$otherPhoto->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('remove_photo_ids');
        $this->post($this->updateUrl($product), ['images' => $this->images(5)])
            ->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->assertSame('Batik Galeri', $product->fresh()->nama_produk);
        $this->assertDatabaseHas('gambar_produk', ['id' => $otherPhoto->id, 'path' => 'images/another.jpg']);
    }

    public function test_migration_preserves_legacy_cover_path_and_restores_it_on_rollback(): void
    {
        $migration = require database_path('migrations/2026_11_30_000001_create_gambar_produk_table.php');
        $migration->down();
        $id = DB::table('produk')->insertGetId(['nama_produk' => 'Produk lama', 'gambar' => 'images/legacy.jpg']);
        $noPhotoId = DB::table('produk')->insertGetId(['nama_produk' => 'Produk tanpa foto']);

        $migration->up();
        $this->assertFalse(Schema::hasColumn('produk', 'gambar'));
        $product = Produk::findOrFail($id);
        $this->assertSame('images/legacy.jpg', $product->gambar);
        $this->assertSame($product->photos()->firstOrFail()->id, $product->id_gambar_produk);
        $this->assertNull(Produk::findOrFail($noPhotoId)->id_gambar_produk);

        $migration->down();
        $this->assertSame('images/legacy.jpg', DB::table('produk')->where('id', $id)->value('gambar'));
        $migration->up();
    }

    private function authenticateAdmin(string $role): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'admin_role' => $role]);
        $this->withToken($admin->createToken('product-test', ['motifnesia:v1'])->plainTextToken)
            ->withHeader('Accept', 'application/json');
    }

    private function fields(): array
    {
        return [
            'name' => 'Batik Galeri', 'description' => 'Batik uji', 'price' => 100000,
            'category' => 'Pria', 'stock' => 5, 'material' => 'Katun', 'process' => 'Tulis',
            'sku' => 'GALERI-UJI', 'tags' => 'batik', 'ukuran' => 'M', 'jenis_lengan' => 'Pendek',
            'diskon_persen' => 0,
        ];
    }

    private function images(int $count): array
    {
        return array_map(fn (int $index) => UploadedFile::fake()->image("batik-{$index}.png"), range(1, $count));
    }

    private function updateUrl(Produk $product): string
    {
        return '/api/v1/admin/products/'.$product->id.'/update';
    }
}
