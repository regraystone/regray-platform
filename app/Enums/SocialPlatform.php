<?php

namespace App\Enums;

enum SocialPlatform: string
{
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Pinterest = 'pinterest';
    case YouTube = 'youtube';
    case TikTok = 'tiktok';
    case LinkedIn = 'linkedin';

    public function label(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::Pinterest => 'Pinterest',
            self::YouTube => 'YouTube',
            self::TikTok => 'TikTok',
            self::LinkedIn => 'LinkedIn',
        };
    }
}
