@extends('mail.layouts.master')

@section('title', __('emails.verify.subject'))

@section('content')

    <h1 style="margin:0 0 24px;font-size:24px;color:#0f172a;">
        {{ __('emails.verify.title') }}
    </h1>

    <p style="margin:0 0 16px;">
        {{ __('emails.verify.greeting', ['name' => $user->first_name]) }}
    </p>

    <p style="margin:0 0 24px;">
        {{ __('emails.verify.description') }}
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td align="center" style="padding:12px 0 32px;">
                <a href="{{ $url }}"
                   style="display:inline-block;background-color:#0d9488;color:#ffffff;padding:14px 28px;border-radius:8px;text-decoration:none;font-weight:600;">
                    {{ __('emails.verify.button') }}
                </a>
            </td>
        </tr>
    </table>

    <p style="font-size:13px;color:#64748b;">
        {{ __('emails.verify.ignore') }}
    </p>

    <p style="font-size:12px;color:#94a3b8;">
        {{ __('emails.verify.link_hint') }}
    </p>

    <p style="font-size:12px;word-break:break-all;">
        <a href="{{ $url }}" style="color:#0d9488;">
            {{ $url }}
        </a>
    </p>

@endsection