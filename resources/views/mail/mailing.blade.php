{{-- E-mail clients ignore stylesheets: everything inline, layout in tables. --}}
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $mailing->subject }}</title>
    <style>
        .body p { margin: 0 0 16px; }
        .body h2 { margin: 24px 0 8px; font-size: 19px; line-height: 1.3; color: #0f172a; }
        .body h3 { margin: 20px 0 8px; font-size: 17px; line-height: 1.3; color: #0f172a; }
        .body ul, .body ol { margin: 0 0 16px; padding-left: 22px; }
        .body li p { margin: 0 0 6px; }
        .body a { color: #2447b8; }
    </style>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1e293b">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9">
        <tr>
            <td align="center" style="padding:24px 12px">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px">
                    <tr>
                        <td style="padding:20px 28px;background:#18233f;border-radius:12px 12px 0 0;color:#ffffff;font-size:16px;font-weight:bold">
                            <a href="{{ route('home') }}" style="color:#ffffff;text-decoration:none">{{ config('app.name') }}</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px">
                            <h1 style="margin:0 0 20px;font-size:23px;line-height:1.3;color:#0f172a">{{ $mailing->subject }}</h1>
                            <p style="margin:0 0 16px">Olá{{ $greetingName ? ', '.$greetingName : '' }}!</p>

                            <div class="body">{!! $body !!}</div>

                            @if ($mailing->button_url)
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px">
                                    <tr>
                                        <td style="background:#2447b8;border-radius:8px">
                                            <a href="{{ $mailing->button_url }}" style="display:inline-block;padding:13px 24px;color:#ffffff;font-weight:bold;text-decoration:none">{{ $mailing->button_label }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 28px 24px;border-top:1px solid #e2e8f0;font-size:13px;line-height:1.5;color:#64748b">
                            <p style="margin:0 0 6px">@include('mail.partials.mailing-reason')</p>
                            <p style="margin:0">
                                Dúvidas? Responda este e-mail.
                                @if ($unsubscribeUrl)
                                    <a href="{{ $unsubscribeUrl }}" style="color:#64748b">Não quero receber novidades</a>
                                @endif
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
