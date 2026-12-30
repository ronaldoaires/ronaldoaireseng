<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SavedReplyKind: string implements HasColor, HasLabel
{
    /** Inserted in the reply box with one click. */
    case Answer = 'answer';

    /** Picked at random when thanking several comments at once. */
    case Thanks = 'thanks';

    public function getLabel(): string
    {
        return match ($this) {
            self::Answer => 'Resposta pronta',
            self::Thanks => 'Agradecimento',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Answer => 'info',
            self::Thanks => 'success',
        };
    }
}
