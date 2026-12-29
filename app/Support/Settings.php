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
    ];

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function int(string $name): int
    {
        return (int) ($this->all()[$name] ?? self::DEFAULTS[$name]);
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
