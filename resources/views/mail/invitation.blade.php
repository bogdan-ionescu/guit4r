@extends('mail.layout')

@section('title', $challenge ? 'A GUIT4R battle challenge' : ($activated ? 'Your GUIT4R membership is active' : 'You’re invited to GUIT4R'))
@section('heading', $challenge ? 'You’ve been challenged' : ($activated ? 'Your membership is active' : 'You’re invited'))
@section('action', ($existingMember ?? false) ? 'Review the challenge' : ($activated ? 'View your profile' : 'Open invitation'))

@section('message')
<p style="margin:0 0 10px; font-size:16px; line-height:1.5; color:#f5f4fa;">
    <strong style="color:#d2c4ff;">{{ '@'.$sender }}</strong>
    {{ $challenge ? 'challenged you to a guitar battle on GUIT4R.' : 'invited you to join GUIT4R.' }}
</p>
@if ($activated)
    <p style="margin:0 0 22px; font-size:16px; line-height:1.5; color:#b6b5c3;">
        {{ $challenge ? 'This challenge also activates your membership. Sign in to review it and decide whether to accept.' : 'Your membership is active. Sign in to challenge guitarists and vote on battles.' }}
    </p>
@elseif (! ($existingMember ?? false))
    <p style="margin:0 0 22px; font-size:16px; line-height:1.5; color:#b6b5c3;">
        {{ $challenge ? 'Create your account with this email address to view the challenge and decide whether to accept it.' : 'Use this email address when you create your account.' }}
    </p>
@endif
@endsection

@if (($existingMember ?? false) && isset($notificationSettingsUrl))
    @section('footer')
        @include('mail.partials.notification-settings')
    @endsection
@endif
