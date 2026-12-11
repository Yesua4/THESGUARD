@extends('emails.layout')
@section('subject', 'Reset your ThesisGuard password')
@section('preheader', 'Use this link to choose a new ThesisGuard password.')
@section('content')
  <h2 style="margin:0 0 14px; font-size:19px; color:#0a1f44;">Reset your password</h2>
  <p style="margin:0 0 12px;">Hi {{ $name }},</p>
  <p style="margin:0 0 12px;">We received a request to reset the password for your ThesisGuard account ({{ $email }}). Click the button to choose a new password:</p>
  @include('emails.partials.button', ['url' => $url, 'label' => 'Choose a new password'])
  <p style="margin:0 0 12px;"><strong>This link expires in {{ $minutes }} minutes</strong> and works only once. To get a new one, use <em>Forgot password</em> on the sign-in page again.</p>
@endsection
@section('footer_note', "If you didn't ask to reset your password, ignore this email; your password stays the same.")
