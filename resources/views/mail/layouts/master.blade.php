<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'DentalCareOS')</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#334155;">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0"
       style="background-color:#f1f5f9;">
    <tr>
        <td align="center" style="padding:40px 16px;">

            <table role="presentation" width="600" cellspacing="0" cellpadding="0"
                   style="width:100%;max-width:600px;background-color:#ffffff;border-radius:16px;border:1px solid #e2e8f0;">

                {{-- Header --}}
                <tr>
                    <td style="padding:28px 32px;border-bottom:1px solid #e2e8f0;">
                        <div style="font-size:26px;font-weight:700;color:#115e59;">
                            DentalCare<span style="color:#5cc9b5;">OS</span>
                        </div>

                        <div style="font-size:12px;color:#94a3b8;margin-top:6px;">
                            {{ __('emails.layout.subtitle') }}
                        </div>
                    </td>
                </tr>

                {{-- Accent --}}
                <tr>
                    <td height="4" style="background-color:#0d9488;"></td>
                </tr>

                {{-- Content --}}
                <tr>
                    <td style="padding:32px;font-size:15px;line-height:1.7;">
                        @yield('content')
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="padding:24px 32px;border-top:1px solid #e2e8f0;background-color:#f8fafc;border-radius:0 0 16px 16px;">

                        <p style="margin:0 0 8px;font-size:12px;color:#64748b;line-height:1.6;">
                            {{ __('emails.layout.automatic_message') }}
                        </p>

                        <p style="margin:0;font-size:11px;color:#94a3b8;">
                            &copy; {{ date('Y') }} DentalCareOS.
                            {{ __('emails.layout.rights_reserved') }}
                        </p>

                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>