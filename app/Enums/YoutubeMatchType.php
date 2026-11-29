<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How a YouTube comment is compared with the keywords of an automation.
 */
enum YoutubeMatchType: string implements HasDescription, HasLabel
{
    case Exact = 'exact';
    case Contains = 'contains';

    public function getLabel(): string
    {
        return match ($this) {
            self::Exact => 'Palavra exata',
            self::Contains => 'Contém a palavra',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Exact => 'O comentário precisa ser só a palavra-chave. Ex: "link".',
            self::Contains => 'A palavra-chave pode estar no meio do texto. Ex: "me manda o link".',
        };
    }
}
