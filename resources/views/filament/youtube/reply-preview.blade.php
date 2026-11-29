{{--
    Reply preview for the YouTube automation form.
    Inline styles on purpose: the admin panel CSS does not scan this view.
--}}
@php
    /** @var string|null $reply */
    /** @var string|null $linkUrl */
@endphp

<div style="border-radius:16px;border:1px solid rgba(127,127,127,.25);background:#0f0f0f;color:#f1f1f1;padding:14px;font-family:Roboto,Arial,sans-serif;font-size:14px;line-height:1.45">
    <div style="display:flex;gap:10px">
        <span style="width:32px;height:32px;border-radius:9999px;background:#5b6b7f;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700">S</span>
        <div>
            <span style="font-size:12px;font-weight:600">{{ '@' }}seguidor.exemplo</span>
            <span style="font-size:12px;opacity:.6">há 2 minutos</span>
            <p style="margin:2px 0 0">Me manda o link!</p>
        </div>
    </div>

    <div style="display:flex;gap:10px;margin:14px 0 0 42px">
        <span style="width:24px;height:24px;border-radius:9999px;background:linear-gradient(135deg,#2563eb,#7c3aed);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700">RA</span>
        <div style="min-width:0">
            <span style="font-size:12px;font-weight:600;background:#3f3f3f;border-radius:9999px;padding:1px 7px">{{ '@' }}ronaldoaireseng</span>
            @if (filled($reply))
                <p style="margin:4px 0 0;overflow-wrap:anywhere">{!! nl2br(e($reply)) !!}</p>
            @else
                <p style="margin:4px 0 0;opacity:.55">Escreva uma versão da resposta para ver a prévia.</p>
            @endif
        </div>
    </div>
</div>

@if (filled($linkUrl))
    <p style="margin-top:8px;font-size:12px;opacity:.7;overflow-wrap:anywhere">
        O link curto passa pelo seu site e abre o destino. Ex: {{ $linkUrl }}
    </p>
@endif

<p style="margin-top:10px;font-size:12px;opacity:.6">
    A prévia sorteia uma das versões. O site confere os comentários novos a cada 5 minutos e responde só uma vez cada pessoa por vídeo. O YouTube pode segurar para revisão respostas com link: confira em "Comentários retidos para revisão" no YouTube Studio.
</p>
