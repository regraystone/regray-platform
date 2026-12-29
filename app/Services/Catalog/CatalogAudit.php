<?php

namespace App\Services\Catalog;

use App\Exceptions\ActionBlocked;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/** The audit log of the catalog's saves. Call it inside the save's transaction. */
class CatalogAudit
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * An item added, with what it was added with.
     *
     * @param  array<string, mixed>  $values  Its name first.
     */
    public function created(User $by, Model $item, array $values): void
    {
        $values = array_filter($values, fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
        $this->audit->record($by, 'catalog.created', $item, array_map(fn (mixed $value): array => [null, $value], $values));
    }

    /**
     * The fields a save changed. A save that changed nothing is refused.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function updated(User $by, Model $item, array $before, array $after): void
    {
        $changes = [];

        foreach ($after as $field => $value) {
            if (self::same($before[$field] ?? null, $value)) {
                continue;
            }

            $changes[$field] = [$before[$field] ?? null, $value];
        }

        if ($changes === []) {
            throw new ActionBlocked('Nothing changed.');
        }

        $this->audit->record($by, 'catalog.updated', $item, $changes);
    }

    public function switched(User $by, Model $item, bool $on, string $name): void
    {
        $this->audit->record($by, 'catalog.switched', $item, ['item' => [null, $name], 'is_active' => [! $on, $on]]);
    }

    public function archived(User $by, Model $item, string $name): void
    {
        $this->audit->record($by, 'catalog.archived', $item, ['name' => [$name, null]]);
    }

    public function restored(User $by, Model $item, string $name): void
    {
        $this->audit->record($by, 'catalog.restored', $item, ['name' => [null, $name]]);
    }

    private static function same(mixed $old, mixed $new): bool
    {
        $text = fn (mixed $value): string => match (true) {
            $value === null || $value === '' || $value === [] => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };

        return $text($old) === $text($new);
    }
}
