@extends('emails.layout')
@section('subject', 'Verify your email address')
@section('preheader', 'Confirm your email to finish setting up your ThesisGuard account.')
@section('content')
  <h2 style="margin:0 0 14px; font-size:19px; color:#0a1f44;">Verify your email address</h2>
  <p style="margin:0 0 12px;">Hi {{ $name }},</p>
  <p style="margin:0 0 12px;">Thanks for creating a ThesisGuard account. To finish setting it up, confirm that this is your email address:</p>
  @include('emails.partials.button', ['url' => $url, 'label' => 'Verify my email'])
  <p style="margin:0 0 12px;"><strong>This link expires in {{ $hours }} hours</strong> and can be used only once. If it expires, sign in and choose <em>Send a new link</em>.</p>
  <p style="margin:0; color:#64748b;">Until your email is verified you can sign in, but you can't use the rest of ThesisGuard.</p>
@endsection
@section('footer_note', "If you didn't create a ThesisGuard account, you can ignore this email; no account will be activated.")
