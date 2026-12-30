@switch($origin)
    @case(\App\Enums\MailingOrigin::Buyer)
Você recebeu este e-mail porque {{ filled($productTitles) ? 'tem '.$productTitles.' na sua biblioteca' : 'comprou no site' }}.
        @break
    @case(\App\Enums\MailingOrigin::Trial)
Você recebeu este e-mail porque testou {{ $productTitles }}.
        @break
    @default
Você recebeu este e-mail porque tem uma conta no site.
@endswitch
