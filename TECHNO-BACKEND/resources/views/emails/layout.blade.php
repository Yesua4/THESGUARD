@php($frontend = config('app.frontend_url'))
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>@yield('subject', 'ThesisGuard')</title>
<style>
  @media only screen and (max-width: 520px) {
    .tg-card { width: 100% !important; border-radius: 0 !important; }
    .tg-pad { padding: 24px 18px !important; }
  }
</style>
</head>
<body style="margin:0; padding:0; background:#eef2f7; font-family:'Segoe UI', Arial, Helvetica, sans-serif; -webkit-text-size-adjust:100%;">
  @hasSection('preheader')
  <div style="display:none; max-height:0; overflow:hidden; opacity:0;">@yield('preheader')</div>
  @endif
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7; padding:24px 0;">
    <tr>
      <td align="center" style="padding:0 8px;">
        <table role="presentation" class="tg-card" width="100%" cellpadding="0" cellspacing="0" style="width:100%; max-width:520px; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 4px 18px rgba(10,31,68,0.08);">
          {{-- Header: logo + system name, ThesisGuard navy --}}
          <tr>
            <td style="background:#0a1f44; background-image:linear-gradient(135deg,#0a1f44,#1040a0); padding:22px 24px;">
              <table role="presentation" cellpadding="0" cellspacing="0">
                <tr>
                  <td style="padding-right:14px; vertical-align:middle;">
                    <img src="{{ $frontend }}/email-logo.png" width="52" height="54" alt="ThesisGuard logo"
                         style="display:block; width:52px; height:54px; border-radius:10px; border:0;">
                  </td>
                  <td style="vertical-align:middle;">
                    <div style="color:#ffffff; font-size:20px; font-weight:800; letter-spacing:0.02em;">Thesis<span style="color:#4ade80;">Guard</span></div>
                    <div style="color:#bfdbfe; font-size:12px; margin-top:2px;">Capstone and thesis management</div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          {{-- Gold rule, from the logo's shield --}}
          <tr><td style="height:4px; background:#d4a017; font-size:0; line-height:0;">&nbsp;</td></tr>
          <tr>
            <td class="tg-pad" style="padding:30px 28px; color:#334155; font-size:14px; line-height:1.65;">
              @yield('content')
            </td>
          </tr>
          <tr>
            <td style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:16px 28px; font-size:11px; line-height:1.6; color:#94a3b8;">
              @hasSection('footer_note')
                @yield('footer_note')<br>
              @endif
              This is an automated message from ThesisGuard. Please do not reply to this email.<br>
              <a href="{{ $frontend }}" style="color:#1040a0; text-decoration:none; word-break:break-all;">{{ preg_replace('#^https?://#', '', $frontend) }}</a>
              &nbsp;&middot;&nbsp; &copy; {{ date('Y') }} ThesisGuard
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
