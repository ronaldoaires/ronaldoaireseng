<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Social network a comment came from.
 */
enum CommentPlatform: string implements HasLabel
{
    case Instagram = 'instagram';
    case Youtube = 'youtube';

    public function getLabel(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::Youtube => 'YouTube',
        };
    }
}
