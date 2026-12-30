<?php

namespace App\Support;

use App\Models\Size;
use App\Models\StockItem;
use App\Models\Thickness;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The sizes and thicknesses a stone in the inventory can have: those on the
 * Administrator's lists, in the metres and millimetres stock is kept in.
 */
final class SlabSizes
{
    /** How many metres each size unit is. */
    public const array METRES = ['mm' => 0.001, 'cm' => 0.01, 'm' => 1, 'in' => 0.0254, 'ft' => 0.3048];

    /** How many millimetres each thickness unit is. */
    public const array MILLIMETRES = ['mm' => 1, 'cm' => 10, 'in' => 25.4];

    public const int MOST_METRES = 99;

    public const int MOST_MILLIMETRES = 999;

    /** @return array{sizes: list<array{value: string, label: string}>, thicknesses: list<array{value: string, label: string}>} */
    public static function choices(): array
    {
        return [
            'sizes' => self::options(Size::query()->whereNull('archived_at')->where('is_active', true)->orderBy('unit')->orderBy('width')->orderBy('length')->get()
                ->map(fn (Size $size): array => [
                    'value' => self::size((float) $size->width * self::METRES[$size->unit], (float) $size->length * self::METRES[$size->unit]),
                    'label' => $size->label(),
                ])
                ->filter(fn (array $size): bool => self::isSlab(...self::sides($size['value'])))),
            'thicknesses' => self::options(Thickness::query()->whereNull('archived_at')->where('is_active', true)->orderBy('unit')->orderBy('value')->get()
                ->map(fn (Thickness $thickness): array => [
                    'value' => self::thickness((float) $thickness->value * self::MILLIMETRES[$thickness->unit]),
                    'label' => $thickness->label(),
                ])
                ->filter(fn (array $thickness): bool => self::isThickness((float) $thickness['value']))),
        ];
    }

    /**
     * Refuses a size or thickness that is not on the lists.
     *
     * @param  array{width: mixed, length: mixed, thickness: mixed}  $data
     * @param  array{width: mixed, length: mixed, thickness: mixed}|null  $now  What it has already, which stays allowed.
     */
    public static function check(array $data, ?array $now = null): void
    {
        $choices = self::choices();
        $size = self::size((float) $data['width'], (float) $data['length']);
        $thickness = self::thickness((float) $data['thickness']);
        $errors = [];

        if (! in_array($size, array_column($choices['sizes'], 'value'), true)
            && ($now === null || min(self::sides($size)) <= 0 || $size !== self::size((float) $now['width'], (float) $now['length']))) {
            $errors['width'] = 'Choose a size from the list.';
        }

        if (! in_array($thickness, array_column($choices['thicknesses'], 'value'), true)
            && ($now === null || (float) $thickness <= 0 || $thickness !== self::thickness((float) $now['thickness']))) {
            $errors['thickness'] = 'Choose a thickness from the list.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The rows of the lists that a stone's size and thickness come from.
     *
     * @param  array{width: mixed, length: mixed, thickness: mixed}  $data
     * @return array{size_id: int|null, thickness_id: int|null}
     */
    public static function rows(array $data): array
    {
        $size = self::size((float) $data['width'], (float) $data['length']);
        $thickness = self::thickness((float) $data['thickness']);

        return [
            'size_id' => Size::query()->whereNull('archived_at')->where('is_active', true)->orderBy('unit')->orderBy('id')->get()
                ->first(fn (Size $row): bool => self::size((float) $row->width * self::METRES[$row->unit], (float) $row->length * self::METRES[$row->unit]) === $size)?->id,
            'thickness_id' => Thickness::query()->whereNull('archived_at')->where('is_active', true)->orderBy('unit')->orderBy('id')->get()
                ->first(fn (Thickness $row): bool => self::thickness((float) $row->value * self::MILLIMETRES[$row->unit]) === $thickness)?->id,
        ];
    }

    /** Whether a slab can be this many metres. One entered in the wrong unit, such as 320 x 160 m, cannot. */
    public static function isSlab(float $width, float $length): bool
    {
        return round(min($width, $length), 2) > 0 && round(max($width, $length), 2) <= self::MOST_METRES;
    }

    public static function isThickness(float $millimetres): bool
    {
        return round($millimetres, 1) > 0 && round($millimetres, 1) <= self::MOST_MILLIMETRES;
    }

    /**
     * The same size written in two units is one choice.
     *
     * @param  Collection<int, array{value: string, label: string}>  $rows
     * @return list<array{value: string, label: string}>
     */
    private static function options(Collection $rows): array
    {
        return array_values($rows->unique('value')->all());
    }

    /** @return array{float, float} */
    private static function sides(string $size): array
    {
        [$width, $length] = explode('x', $size);

        return [(float) $width, (float) $length];
    }

    /** "3.2x1.6", as the forms send it back in two parts. */
    private static function size(float $width, float $length): string
    {
        return StockItem::number(round($width, 2)).'x'.StockItem::number(round($length, 2));
    }

    private static function thickness(float $millimetres): string
    {
        return StockItem::number(round($millimetres, 1));
    }
}
