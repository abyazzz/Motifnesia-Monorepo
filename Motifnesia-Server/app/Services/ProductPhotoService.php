<?php

namespace App\Services;

use App\Models\Produk;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductPhotoService
{
    private const UPLOAD_DIRECTORY = 'assets/photoProduct/uploads';

    public static function rules(bool $creating = false): array
    {
        $file = 'image|mimes:jpeg,png,gif,webp|max:2048';

        return [
            'image' => ($creating ? 'required_without:images|' : 'sometimes|').'prohibits:images,replace_images,remove_photo_ids|'.$file,
            'images' => ($creating ? 'required_without:image|' : 'sometimes|').'array|list|min:1|max:5',
            'images.*' => 'required|'.$file,
        ] + ($creating ? [] : [
            'replace_images' => 'sometimes|array|max:5',
            'replace_images.*' => 'required|'.$file,
            'remove_photo_ids' => 'sometimes|array|list|max:5',
            'remove_photo_ids.*' => 'required|integer|distinct|min:1',
        ]);
    }

    public function save(Produk $product, array $data, Closure $saveProduct): Produk
    {
        $uploaded = [];
        $obsolete = [];
        try {
            return DB::transaction(function () use ($product, $data, $saveProduct, &$uploaded, &$obsolete) {
                if ($product->exists) {
                    $product = Produk::query()->lockForUpdate()->findOrFail($product->id);
                }
                $photos = $product->photos()->get()->keyBy('id');
                $additions = $data['images'] ?? [];
                $replacements = $data['replace_images'] ?? [];
                $removals = $data['remove_photo_ids'] ?? [];

                if (isset($data['image'])) {
                    if ($photos->isEmpty()) {
                        $additions = [$data['image']];
                    } else {
                        $replacements[$product->id_gambar_produk ?? $photos->first()->id] = $data['image'];
                    }
                }
                foreach (array_keys($replacements) as $id) {
                    if (! $photos->has($id) || in_array($id, $removals)) {
                        throw ValidationException::withMessages(['replace_images' => 'Foto yang akan diganti tidak tersedia untuk produk ini.']);
                    }
                }
                foreach ($removals as $id) {
                    if (! $photos->has($id)) {
                        throw ValidationException::withMessages(['remove_photo_ids' => 'Foto yang akan dihapus tidak tersedia untuk produk ini.']);
                    }
                }
                $count = $photos->count() - count($removals) + count($additions);
                if ($count < 1 || $count > 5) {
                    throw ValidationException::withMessages(['images' => 'Produk harus memiliki 1 sampai 5 foto.']);
                }

                $saveProduct($product);

                foreach ($replacements as $id => $file) {
                    $obsolete[] = $photos[$id]->path;
                    $uploaded[] = $path = $this->store($file);
                    $photos[$id]->update(['path' => $path]);
                }
                foreach ($additions as $file) {
                    $uploaded[] = $path = $this->store($file);
                    $product->photos()->create(['path' => $path]);
                }
                foreach ($removals as $id) {
                    $obsolete[] = $photos[$id]->path;
                }
                if ($removals !== []) {
                    $product->photos()->whereKey($removals)->delete();
                }
                $product->id_gambar_produk = $product->photos()->firstOrFail()->id;
                $product->save();
                $product->load(['coverPhoto', 'photos']);

                DB::afterCommit(function () use ($obsolete) {
                    foreach ($obsolete as $path) {
                        $this->deleteUpload($path);
                    }
                });

                return $product;
            });
        } catch (Throwable $exception) {
            foreach ($uploaded as $path) {
                $this->deleteUpload($path);
            }
            throw $exception;
        }
    }

    private function store(UploadedFile $file): string
    {
        $filename = $file->hashName();
        $file->move(public_path(self::UPLOAD_DIRECTORY), $filename);

        return self::UPLOAD_DIRECTORY.'/'.$filename;
    }

    private function deleteUpload(string $path): void
    {
        // Seeded products can share a file. Only remove uploads owned by this workflow.
        if (dirname($path) === self::UPLOAD_DIRECTORY && is_file(public_path($path))) {
            @unlink(public_path($path));
        }
    }
}
