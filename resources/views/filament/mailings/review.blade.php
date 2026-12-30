{{--
    Review before sending a mailing.
    Inline styles on purpose: the admin panel CSS does not scan this view.
--}}
@php
    use App\Enums\MailingOrigin;

    /** @var \App\Models\Mailing $mailing */
    /** @var \App\Services\Mailing\MailingAudience $audience */
    $total = $audience->count();
    $titles = $mailing->products->pluck('title')->join(', ', ' e ');
    $parts = collect([
        [$audience->countFrom(MailingOrigin::Buyer), 'comprou', 'compraram'],
        [$audience->countFrom(MailingOrigin::Trial), 'fez o teste grátis', 'fizeram o teste grátis'],
        [$audience->countFrom(MailingOrigin::Account), 'só tem conta no site', 'só têm conta no site'],
    ])->filter(fn ($part) => $part[0] > 0)->map(fn ($part) => $part[0].' '.($part[0] === 1 ? $part[1] : $part[2]));
    $note = 'margin:8px 0 0;padding:10px 12px;border-radius:8px;font-size:13px;line-height:1.5;background:rgba(245,158,11,.14)';
@endphp

<div>
    <p style="font-size:18px;font-weight:700">
        {{ $total === 0 ? 'Ninguém receberia este aviso' : ($total === 1 ? '1 pessoa vai receber' : $total.' pessoas vão receber') }}
    </p>
    <p style="margin-top:2px;font-size:14px;opacity:.8">
        {{ $titles !== '' ? 'Produto: '.$titles.'.' : 'Todos os clientes.' }}
        {{ $parts->isNotEmpty() ? ucfirst($parts->join(', ', ' e ')).'.' : '' }}
    </p>

    @if ($total > 0)
        <details style="margin-top:8px;font-size:13px">
            <summary style="cursor:pointer">Ver quem recebe</summary>
            <ul style="margin-top:6px;max-height:160px;overflow:auto;opacity:.85">
                @foreach (array_slice($audience->recipients(), 0, 200) as $recipient)
                    <li>{{ $recipient['email'] }} ({{ mb_strtolower($recipient['origin']->getLabel()) }})</li>
                @endforeach
                @if ($total > 200)
                    <li>e mais {{ $total - 200 }}</li>
                @endif
            </ul>
        </details>
    @endif

    @if ($audience->ordersWithoutEmail() > 0)
        <p style="{{ $note }}">
            {{ $audience->ordersWithoutEmail() === 1 ? '1 compra foi feita' : $audience->ordersWithoutEmail().' compras foram feitas' }} sem e-mail.
            Avise pelo telefone, que está em Loja › Vendas.
        </p>
    @endif

    @if ($audience->optedOutCount() > 0)
        <p style="{{ $note }}">
            {{ $audience->optedOutCount() === 1 ? '1 pessoa fica de fora porque saiu' : $audience->optedOutCount().' pessoas ficam de fora porque saíram' }} da lista de novidades.
        </p>
    @endif

    @if ($simulated)
        <p style="{{ $note }}">O envio está desligado neste ambiente: os e-mails só vão para o log.</p>
    @elseif ($isLocal)
        <p style="{{ $note }}"><strong>Você está no site local, mas com o servidor de e-mail de verdade.</strong> Os endereços do banco local vão receber.</p>
    @endif

    <p style="margin-top:16px;font-size:13px;font-weight:600">Como fica o e-mail</p>
    <iframe title="Prévia do e-mail" sandbox="" srcdoc="{{ $html }}" style="margin-top:6px;width:100%;height:46vh;border:1px solid rgba(127,127,127,.3);border-radius:10px;background:#f1f5f9"></iframe>
</div>
