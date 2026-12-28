<?php

namespace App\Services;

use App\Models\File;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockItem;
use App\Models\StockItemPhoto;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** The photos of a stone or a returned piece of furniture. They are private; its catalog page shows public copies. */
class StockPhotos
{
    public const int MOST = 12;

    /** All the photos of one form together, under what the server takes in one request. */
    public const int MOST_BYTES = 60 * 1024 * 1024;

    public function __construct(private readonly PrivateFiles $files) {}

    /**
     * What a form sends: the new photos, and which one is the main.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'photos' => ['array', 'max:'.self::MOST, function (string $attribute, mixed $photos, Closure $fail): void {
                $bytes = array_sum(array_map(fn (mixed $photo): int => $photo instanceof UploadedFile ? (int) $photo->getSize() : 0, (array) $photos));

                if ($bytes > self::MOST_BYTES) {
                    $fail('These photos are too big together. Add fewer, or smaller ones.');
                }
            }],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'main' => ['nullable', 'string', 'regex:/^[nk]\\d+$/'],
        ];
    }

    /**
     * Keeps these photos of a piece and adds the new ones, the main one first.
     *
     * @param  array<array-key, UploadedFile>  $new
     * @param  list<int>  $keep  The ids of the photos that stay.
     * @param  string|null  $main  "n0" for the first new one, or "k5" for the kept one with id 5.
     * @return bool Whether anything changed.
     */
    public function save(StockItem $item, array $new, array $keep, ?string $main, User $by): bool
    {
        $before = $item->photos()->get();
        $kept = $before->whereIn('id', $keep);
        $order = [...$kept->map(fn (StockItemPhoto $photo): string => "k{$photo->id}")->all(), ...array_map(fn (int|string $index): string => "n{$index}", array_keys($new))];

        if ($kept->count() !== count(array_unique($keep))) {
            throw ValidationException::withMessages(['photos' => 'The photos of this piece have changed. Reload the page and try again.']);
        }

        if ($order === [] || count($order) > self::MOST) {
            throw ValidationException::withMessages(['photos' => $order === [] ? 'Add at least 1 photo.' : 'Add up to '.self::MOST.' photos.']);
        }

        $main ??= $order[0];

        if (! in_array($main, $order, true)) {
            throw ValidationException::withMessages(['main' => 'Choose the main photo.']);
        }

        $order = [$main, ...array_values(array_diff($order, [$main]))];

        if ($order === $before->map(fn (StockItemPhoto $photo): string => "k{$photo->id}")->all()) {
            return false;
        }

        $files = [];

        foreach ($order as $key) {
            $files[] = $key[0] === 'k'
                ? $before->firstWhere('id', (int) substr($key, 1))?->file_id
                : $this->files->store($new[(int) substr($key, 1)], 'stock', $by)->id;
        }

        $item->photos()->delete();

        foreach ($files as $position => $file) {
            $item->photos()->create(['file_id' => $file, 'position' => $position]);
        }

        $item->unsetRelation('photos');

        return true;
    }

    /** Puts copies of a piece's photos on its product's page, instead of the ones there. A stone shows only its main one. */
    public function publish(Product $product, StockItem $item, bool $onlyMain): void
    {
        $old = $product->images()->with('file')->get();
        $product->images()->delete();

        foreach ($item->photos()->with('file')->limit($onlyMain ? 1 : self::MOST)->get() as $photo) {
            $product->images()->create(['file_id' => $this->copy($photo->file)->id, 'position' => $photo->position]);
        }

        // Copies nothing else shows. The originals stay with the piece.
        $paths = $old->map(fn (ProductImage $image): string => $image->file->path)->all();
        File::query()->whereKey($old->pluck('file_id'))->delete();
        DB::afterCommit(fn () => Storage::disk('public')->delete($paths));
        $product->unsetRelation('images');
    }

    private function copy(File $file): File
    {
        $path = 'stock/'.Str::uuid().'.'.pathinfo($file->path, PATHINFO_EXTENSION);
        $stream = Storage::disk($file->disk)->readStream($file->path);

        if ($stream === null || ! Storage::disk('public')->writeStream($path, $stream)) {
            throw new RuntimeException('The photo could not be copied.');
        }

        return File::query()->create([...$file->only(['original_name', 'mime_type', 'size_bytes', 'uploaded_by']), 'disk' => 'public', 'path' => $path]);
    }
}
