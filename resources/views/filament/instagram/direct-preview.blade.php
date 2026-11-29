{{--
    Direct message preview for the Instagram automation form.
    Inline styles on purpose: the admin panel CSS does not scan this view.
--}}
@php
    /** @var string $directMessage */
    /** @var string|null $buttonLabel */
    /** @var string|null $buttonUrl */
    /** @var string|null $publicReply */
    $hasContent = filled($directMessage) || filled($buttonLabel);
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
        @if ($hasContent)
            <div style="align-self:flex-end;max-width:85%;border-radius:18px 18px 4px 18px;overflow:hidden;background:#262626">
                @if (filled($directMessage))
                    <div style="background:#3797f0;padding:9px 13px;font-size:14px;line-height:1.4;overflow-wrap:anywhere">
                        {!! nl2br(e($directMessage)) !!}
                    </div>
                @endif

                @if (filled($buttonLabel))
                    <div style="padding:10px 13px;text-align:center;font-size:14px;font-weight:600;border-top:1px solid rgba(255,255,255,.15)">
                        {{ $buttonLabel }}
                    </div>
                @endif
            </div>
            <span style="align-self:flex-end;font-size:11px;opacity:.5">Enviada automaticamente</span>
        @else
            <p style="text-align:center;font-size:13px;opacity:.55;margin:auto 0">Escreva a mensagem para ver a prévia.</p>
        @endif
    </div>
</div>

@if (filled($buttonUrl))
    <p style="margin-top:8px;font-size:12px;opacity:.7;overflow-wrap:anywhere">
        O botão abre {{ $buttonUrl }}
    </p>
@endif

@if (filled($publicReply))
    <div style="margin-top:14px;border-radius:12px;border:1px solid rgba(127,127,127,.25);padding:12px 14px;font-size:13px;line-height:1.4">
        <p style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.6;margin:0 0 6px">Resposta pública (exemplo sorteado)</p>
        <strong>ronaldoaireseng</strong> {{ $publicReply }}
    </div>
@endif

<p style="margin-top:10px;font-size:12px;opacity:.6">
    Na prévia, {{ '@' }}seguidor.exemplo aparece no lugar de {usuario}. O link curto muda para cada pessoa. No Instagram para computador o botão não aparece, só no app.
</p>
