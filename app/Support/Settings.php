<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * The settings the Administrator can change, each with the value it has until
 * they do. The limits are Regray's current ones. Read once for each request.
 */
final class Settings
{
    public const array DEFAULTS = [
        'files.per_project' => 10,
        'files.largest_mb' => 10,
        'files.message_mb' => 50,
        // What a loyalty point takes off in pesos, and the fewest that are used.
        'points.value' => 0.25,
        'points.minimum' => 1000,
    ];

    /** The least and the most each can be. */
    public const array RANGES = [
        'files.per_project' => [1, 50],
        'files.largest_mb' => [1, 50],
        'files.message_mb' => [1, 200],
    ];

    /** Quotation letters and the website's and inventory's photos keep this limit, whatever the settings say. */
    public const int FIXED_MB = 10;

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function int(string $name): int
    {
        // Never more than the server takes, which can become less after a limit was saved.
        return min((int) ($this->all()[$name] ?? self::DEFAULTS[$name]), self::most($name));
    }

    public function pointValue(): float
    {
        return (float) $this->all()['points.value'];
    }

    public function fewestPoints(): int
    {
        return (int) $this->all()['points.minimum'];
    }

    /** The most a limit can be here: PHP drops files past its own limits before the app sees them. */
    public static function most(string $name): int
    {
        $megabytes = fn (string $setting): int => intdiv(ini_parse_quantity((string) ini_get($setting)), 1024 * 1024);
        $server = array_filter(match ($name) {
            'files.per_project' => [(int) ini_get('max_file_uploads')],
            'files.largest_mb' => [$megabytes('upload_max_filesize'), $megabytes('post_max_size')],
            default => [$megabytes('post_max_size')],
            // PHP reads 0 as no limit.
        }, fn (int $limit): bool => $limit > 0);

        return min([self::RANGES[$name][1], ...$server]);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->loaded === null) {
            // Before the table exists, as during the first migration, the defaults hold.
            $saved = Schema::hasTable('settings') ? Setting::query()->pluck('value', 'name')->all() : [];
            $this->loaded = [...self::DEFAULTS, ...array_intersect_key($saved, self::DEFAULTS)];
        }

        return $this->loaded;
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $name => $value) {
            Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
        }

        $this->loaded = null;
    }
}
