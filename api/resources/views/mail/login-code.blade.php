<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{{ $code }} is your {{ $appName }} sign-in code</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
  {{-- Inbox preview text --}}
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;">Your sign-in code is {{ $code }}. It expires in {{ $minutes }} minutes.</div>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;">
    <tr>
      <td align="center" style="padding:40px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:440px;">
          {{-- Brand --}}
          <tr>
            <td style="padding:0 4px 16px;">
              <table role="presentation" cellpadding="0" cellspacing="0">
                <tr>
                  <td style="width:32px;height:32px;background:#18181b;border-radius:8px;color:#fafafa;font-size:15px;font-weight:700;text-align:center;line-height:32px;">L</td>
                  <td style="padding-left:10px;font-size:15px;font-weight:600;color:#18181b;">{{ $appName }}</td>
                </tr>
              </table>
            </td>
          </tr>

          {{-- Card --}}
          <tr>
            <td style="background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;padding:32px 28px;">
              <h1 style="margin:0 0 8px;font-size:20px;line-height:28px;font-weight:600;color:#18181b;">Your sign-in code</h1>
              <p style="margin:0 0 24px;font-size:14px;line-height:22px;color:#52525b;">Enter this code on the sign-in page to continue.</p>

              <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center" style="background:#f4f4f5;border-radius:10px;padding:18px 12px;">
                    <span style="font-family:'SF Mono',SFMono-Regular,Menlo,Consolas,'Liberation Mono',monospace;font-size:34px;line-height:40px;font-weight:700;letter-spacing:10px;color:#18181b;">{{ $code }}</span>
                  </td>
                </tr>
              </table>

              <p style="margin:24px 0 0;font-size:14px;line-height:22px;color:#52525b;">
                This code expires in <strong style="color:#18181b;">{{ $minutes }} minutes</strong> and can be used once.
              </p>

              <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:24px;">
                <tr>
                  <td style="background:#18181b;border-radius:8px;">
                    <a href="{{ $appUrl }}/login" style="display:inline-block;padding:10px 18px;font-size:14px;font-weight:600;color:#fafafa;text-decoration:none;">Go to sign in</a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          {{-- Footer --}}
          <tr>
            <td style="padding:20px 4px 0;font-size:12px;line-height:18px;color:#71717a;">
              If you didn't try to sign in, you can safely ignore this email — no one can get in without this code.<br>
              Sent by {{ $appName }} · <a href="{{ $appUrl }}" style="color:#71717a;">{{ preg_replace('#^https?://#', '', $appUrl) }}</a>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
