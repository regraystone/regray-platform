<?php

namespace App\Enums;

/** How a client reached Regray (`leads.source`, `inquiries.source`). */
enum LeadSource: string
{
    case Chat = 'chat';
    case Form = 'form';
    case Showroom = 'showroom';
    case WalkIn = 'walk_in';
    case Phone = 'phone';
    case Email = 'email';
    case SocialMedia = 'social_media';

    public function label(): string
    {
        return match ($this) {
            self::Chat => 'Chat',
            self::Form => 'Form',
            self::Showroom => 'Showroom visit',
            self::WalkIn => 'Walk-in',
            self::Phone => 'Phone',
            self::Email => 'Email',
            self::SocialMedia => 'Social media',
        };
    }

    /**
     * The ways in that happen outside the app, which Marketing records.
     *
     * @return list<self>
     */
    public static function outside(): array
    {
        return [self::WalkIn, self::Phone, self::Email, self::SocialMedia];
    }

    /**
     * @param  list<self>  $cases
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $cases): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }
}
