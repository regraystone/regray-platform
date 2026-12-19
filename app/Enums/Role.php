<?php

namespace App\Enums;

/**
 * The staff roles built so far, as docs/system-documentation.md names them.
 * Sales and Draftsman are here so Marketing can assign them; their own pages
 * and permissions come with their features.
 */
enum Role: string
{
    case Marketing = 'marketing';
    case Sales = 'sales';
    case Draftsman = 'draftsman';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Sales => 'Sales',
            self::Draftsman => 'Draftsman',
        };
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Marketing => Permission::cases(),
            self::Sales, self::Draftsman => [Permission::ChatsSend, Permission::ChatsDirect],
        };
    }
}
