@extends('mail.layout')

@section('title')
    {{ $heading }} · GUIT4R
@endsection

@section('heading')
    {{ $heading }}
@endsection

@section('action', 'Open battle')

@section('message')
    <p style="margin:0 0 22px; font-size:16px; line-height:1.5; color:#b6b5c3;">
        {{ $bodyCopy }}
    </p>
@endsection

@section('footer')
    @include('mail.partials.notification-settings')
@endsection
