@extends('errors.layout')

@section('title', '403 Access Denied')
@section('code', '403')
@section('label', 'Unauthorized')
@section('pollo', 'pollo-denied.webp')
@section('pollo-width', '341')
@section('heading', 'You Do Not Have Access to This Page')
@section('message')
    {{ $exception->getMessage() ?: 'Your current role does not have permission to open this module or perform this action.' }}
@endsection

@section('note')
    @auth
        <p class="err-note">
            Signed in as <strong>{{ auth()->user()->name }}</strong>
            (Role: <strong>{{ auth()->user()->role->name ?? 'Unassigned' }}</strong>).
            Contact an Administrator if you need additional access.
        </p>
    @endauth
@endsection

@section('actions')
    <a href="{{ auth()->check() ? route('portal.index') : route('login') }}" class="btn btn-asvi-primary err-btn">
        <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>{{ auth()->check() ? 'Back to Home' : 'Go to Sign In' }}
    </a>
@endsection
