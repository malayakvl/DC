
@extends('mail.layouts.master')

@section('title', __('emails.clinic_invitation.title'))

@section('content')

    <h1 style="margin:0 0 20px;font-size:24px;
               line-height:1.3;color:#0f172a;">
        {{ __('emails.clinic_invitation.title') }}
    </h1>

    <p style="margin:0 0 16px;">
        {{ __('emails.clinic_invitation.greeting') }}
    </p>

    <p style="margin:0 0 24px;">
        {{ __('emails.clinic_invitation.description') }}
    </p>

    <table role="presentation" width="100%"
           cellspacing="0" cellpadding="0"
           style="background-color:#f0fdfa;
                  border:1px solid #ccfbf1;
                  border-radius:12px;">
        <tr>
            <td style="padding:24px;">

                <div style="font-size:12px;color:#64748b;">
                    {{ __('emails.clinic_invitation.clinic') }}
                </div>

                <div style="font-size:21px;font-weight:700;
                            color:#115e59;margin:4px 0 16px;">
                    {{ $clinicName }}
                </div>

                <div style="font-size:12px;color:#64748b;">
                    {{ __('emails.clinic_invitation.invited_by') }}
                </div>

                <div style="font-size:15px;font-weight:600;
                            color:#334155;margin-top:4px;">
                    {{ $inviterName }}
                </div>

            </td>
        </tr>
    </table>

    @if($invitationMessage)
        <div style="margin:24px 0;padding:16px 20px;
                    background-color:#f8fafc;
                    border-left:3px solid #0d9488;
                    border-radius:4px;">

            <div style="font-size:12px;font-weight:600;
                        color:#64748b;margin-bottom:8px;">
                {{ __('emails.clinic_invitation.message') }}
            </div>

            <div style="color:#334155;white-space:pre-wrap;">{{ $invitationMessage }}</div>

        </div>
    @endif

    <p style="margin:24px 0;">
        {{ __('emails.clinic_invitation.instruction') }}
    </p>

    <table role="presentation" cellspacing="0"
           cellpadding="0" align="center"
           style="margin:28px auto;">
        <tr>
            <td align="center" bgcolor="#0d9488"
                style="border-radius:10px;">

                <a href="{{ $invitationUrl }}"
                   style="display:inline-block;
                          padding:14px 28px;
                          color:#ffffff;
                          font-size:15px;
                          font-weight:600;
                          text-decoration:none;">
                    {{ __('emails.clinic_invitation.button') }}
                </a>

            </td>
        </tr>
    </table>

    <p style="font-size:13px;color:#64748b;
              text-align:center;margin:16px 0;">
        {{ __('emails.clinic_invitation.expires', [
            'date' => $expiresAt
        ]) }}
    </p>

    <div style="margin:28px 0;padding:16px;
                background-color:#f8fafc;
                border-radius:8px;
                font-size:13px;color:#64748b;">

        {{ __('emails.clinic_invitation.privacy') }}

    </div>

    <p style="font-size:13px;color:#64748b;">
        {{ __('emails.clinic_invitation.ignore') }}
    </p>

    <p style="font-size:12px;color:#94a3b8;
              margin:24px 0 4px;">
        {{ __('emails.clinic_invitation.link_hint') }}
    </p>

    <a href="{{ $invitationUrl }}"
       style="font-size:12px;color:#0d9488;
              word-break:break-all;">
        {{ $invitationUrl }}
    </a>

@endsection
