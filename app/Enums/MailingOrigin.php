<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Why a person is on the list of a mailing. Also decides the sentence at the
 * end of the e-mail that explains why it was received.
 */
enum MailingOrigin: string implements HasLabel
{
    case Buyer = 'buyer';
    case Trial = 'trial';
    case Account = 'account';

    public function getLabel(): string
    {
        return match ($this) {
            self::Buyer => 'Comprou',
            self::Trial => 'Teste grátis',
            self::Account => 'Conta no site',
        };
    }
}
