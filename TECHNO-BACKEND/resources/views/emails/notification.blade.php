@extends('emails.layout')
@section('subject', $notificationTitle)
@section('preheader', $notificationMessage)
@section('content')
  <h2 style="margin:0 0 14px; font-size:19px; color:#0a1f44;">{{ $notificationTitle }}</h2>
  <p style="margin:0 0 6px;">{{ $notificationMessage }}</p>
  @include('emails.partials.button', ['url' => config('app.frontend_url') . '/login', 'label' => 'Open ThesisGuard'])
@endsection
@section('footer_note', "You're receiving this because you have a ThesisGuard account. The same notification is waiting in the app.")
