<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Outcome of one automation run (one matched comment).
 */
enum InstagramRunStatus: string implements HasColor, HasLabel
{
    case Sent = 'sent';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sent => 'Enviado',
            self::Failed => 'Falhou',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Sent => 'success',
            self::Failed => 'danger',
        };
    }
}
