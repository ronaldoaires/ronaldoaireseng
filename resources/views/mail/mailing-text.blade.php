{!! $mailing->subject !!}

Olá{!! $greetingName ? ', '.$greetingName : '' !!}!

{!! $plainBody !!}
@if ($mailing->button_url)

{!! $mailing->button_label !!}: {!! $mailing->button_url !!}
@endif

--
{!! html_entity_decode(trim(view('mail.partials.mailing-reason', ['origin' => $origin, 'productTitles' => $productTitles])->render()), ENT_QUOTES) !!}
Dúvidas? Responda este e-mail.
@if ($unsubscribeUrl)
Não quero receber novidades: {!! $unsubscribeUrl !!}
@endif
