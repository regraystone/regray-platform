<?php

namespace App\Enums;

/** Where a quotation stands, worked out by App\Models\Quotation. */
enum QuotationState: string
{
    case Draft = 'draft';
    case Withdrawn = 'withdrawn';
    case Waiting = 'waiting';
    case Returned = 'returned';
    case WithClient = 'with_client';
    case ChangesAsked = 'changes_asked';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Withdrawn => 'Withdrawn',
            self::Waiting => 'For approval',
            self::Returned => 'Returned by owner',
            self::WithClient => 'With the client',
            self::ChangesAsked => 'Changes asked',
            self::Accepted => 'Approved by client',
            self::Declined => 'Declined',
            self::Expired => 'Expired',
            self::Replaced => 'Replaced',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft, self::Withdrawn, self::Expired, self::Replaced => 'slate',
            self::Waiting => 'amber',
            self::Returned, self::Declined => 'rose',
            self::WithClient => 'sky',
            self::ChangesAsked => 'violet',
            self::Accepted => 'green',
        };
    }

    /** Sales can still change it. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Withdrawn, self::Returned], true);
    }
}
