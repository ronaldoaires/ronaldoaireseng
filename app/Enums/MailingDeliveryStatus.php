<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Situation of one mailing for one person.
 */
enum MailingDeliveryStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Simulated = 'simulated';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Unknown = 'unknown';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Na fila',
            self::Sending => 'Enviando',
            self::Sent => 'Enviado',
            self::Simulated => 'Simulado',
            self::Skipped => 'Não enviado',
            self::Failed => 'Falhou',
            self::Unknown => 'Incerto',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::Skipped => 'gray',
            self::Sending, self::Simulated => 'info',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Unknown => 'warning',
        };
    }
}
