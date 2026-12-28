<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ config('app.name') }} - Verification Code</title>
</head>
<body style="font-family: Arial, sans-serif; color: #333; line-height: 1.6; padding: 20px;">
    <div style="max-width: 520px; margin: 0 auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <h2 style="margin-top: 0; color: #1e293b;">{{ config('app.name') }}</h2>
        <p>{{ __('messages.mfa_email_otp_greeting', ['name' => $data['name'] ?? 'User']) }}</p>
        <p>{{ __('messages.mfa_email_otp_body') }}</p>
        <div style="text-align: center; margin: 24px 0;">
            <span style="display: inline-block; font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 24px; background-color: #f1f5f9; border-radius: 6px; color: #0f172a;">
                {{ $data['otp'] }}
            </span>
        </div>
        <p style="font-size: 13px; color: #64748b;">{{ __('messages.mfa_email_otp_expiry') }}</p>
    </div>
</body>
</html>

