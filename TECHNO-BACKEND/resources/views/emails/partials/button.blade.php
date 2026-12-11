{{-- Bulletproof button: a table cell, so it renders in Outlook too. --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0;">
  <tr>
    <td style="border-radius:10px; background:#1040a0;">
      <a href="{{ $url }}" target="_blank"
         style="display:inline-block; padding:13px 26px; font-size:14px; font-weight:700; color:#ffffff; text-decoration:none; border-radius:10px;">{{ $label }}</a>
    </td>
  </tr>
</table>
<p style="margin:0 0 6px; font-size:12px; color:#64748b;">If the button doesn't work, copy this link into your browser:</p>
<p style="margin:0 0 18px; font-size:12px; word-break:break-all;"><a href="{{ $url }}" style="color:#1040a0;">{{ $url }}</a></p>
