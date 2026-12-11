@extends('emails.layout')
@section('subject', $isReset ? 'Your ThesisGuard password was reset' : 'Your ThesisGuard account is ready')
@section('preheader', 'Your temporary password for ThesisGuard. You will choose your own when you sign in.')
@section('content')
  <h2 style="margin:0 0 14px; font-size:19px; color:#0a1f44;">{{ $isReset ? 'Your password was reset' : 'Your account is ready' }}</h2>
  <p style="margin:0 0 12px;">Hi {{ $name }},</p>
  @if ($isReset)
    <p style="margin:0 0 12px;">{{ $by }} reset your ThesisGuard password. You have been signed out on every device. Sign in with this temporary password:</p>
  @else
    <p style="margin:0 0 12px;">{{ $by }} created a ThesisGuard account for you. Sign in with these details:</p>
  @endif
  <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin:16px 0; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:10px;">
    <tr>
      <td style="padding:14px 18px; font-size:13px;">
        <div style="color:#64748b;">Email</div>
        <div style="font-weight:700; color:#0a1f44; margin-bottom:10px;">{{ $email }}</div>
        <div style="color:#64748b;">Temporary password</div>
        <div style="font-family:Consolas, 'Courier New', monospace; font-size:20px; font-weight:700; color:#0a1f44; letter-spacing:0.06em;">{{ $password }}</div>
      </td>
    </tr>
  </table>
  <ol style="margin:0 0 12px; padding-left:20px;">
    <li>Click the button below and sign in with the email and temporary password above.</li>
    <li>ThesisGuard will ask you to choose your own password before you can do anything else.</li>
  </ol>
  @include('emails.partials.button', ['url' => $loginUrl, 'label' => 'Sign in to ThesisGuard'])
  <p style="margin:0;"><strong>This temporary password expires on {{ $expires }}</strong> and stops working as soon as you choose your own password. If it expires, use <em>Forgot password</em> on the sign-in page.</p>
@endsection
@section('footer_note', "Don't share this password. ThesisGuard staff will never ask you for it.")
