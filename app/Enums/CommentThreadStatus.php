<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Whose turn it is in a comment thread.
 */
enum CommentThreadStatus: string implements HasLabel
{
    /** Someone else spoke last. */
    case Pending = 'pending';

    /** The owner (or an automation) spoke last. */
    case Answered = 'answered';

    /** Dismissed by hand, until someone writes again. */
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Para responder',
            self::Answered => 'Respondidas',
            self::Closed => 'Encerradas',
        };
    }
}
