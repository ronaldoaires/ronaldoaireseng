{{--
    Direct message preview for the Instagram automation form.
    Inline styles on purpose: the admin panel CSS does not scan this view.
--}}
@php
    /** @var string $directMessage */
    /** @var string|null $publicReply */
    $linkPattern = '~(https?://[^\s<]+)~';
    $renderMessage = fn (string $text) => preg_replace(
        $linkPattern,
        '<span style="color:#93c5fd;text-decoration:underline;word-break:break-all">$1</span>',
        nl2br(e($text)),
    );
@endphp

<div style="border-radius:16px;overflow:hidden;border:1px solid rgba(127,127,127,.25);background:#000;color:#fff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif">
    <div style="display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid rgba(255,255,255,.12)">
        <span style="width:32px;height:32px;border-radius:9999px;background:linear-gradient(45deg,#f58529,#dd2a7b,#8134af);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px">RA</span>
        <span style="line-height:1.2">
            <strong style="font-size:14px">ronaldoaireseng</strong><br>
            <span style="font-size:11px;opacity:.6">Instagram · Direct</span>
        </span>
    </div>

    <div style="padding:16px 14px;min-height:140px;display:flex;flex-direction:column;justify-content:flex-end;gap:6px">
        @if (filled($directMessage))
            <div style="align-self:flex-end;max-width:85%;background:#3797f0;border-radius:18px 18px 4px 18px;padding:9px 13px;font-size:14px;line-height:1.4;overflow-wrap:anywhere">
                {!! $renderMessage($directMessage) !!}
            </div>
            <span style="align-self:flex-end;font-size:11px;opacity:.5">Enviada automaticamente</span>
        @else
            <p style="text-align:center;font-size:13px;opacity:.55;margin:auto 0">Escreva a mensagem para ver a prévia.</p>
        @endif
    </div>
</div>

@if (filled($publicReply))
    <div style="margin-top:14px;border-radius:12px;border:1px solid rgba(127,127,127,.25);padding:12px 14px;font-size:13px;line-height:1.4">
        <p style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.6;margin:0 0 6px">Resposta pública (exemplo sorteado)</p>
        <strong>ronaldoaireseng</strong> {{ $publicReply }}
    </div>
@endif

<p style="margin-top:10px;font-size:12px;opacity:.6">
    Na prévia, {{ '@' }}seguidor.exemplo aparece no lugar de {usuario}. O link curto muda para cada pessoa.
</p>
