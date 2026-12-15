@extends('errors.layout')

@section('title', 'Page Expired')
@section('code', '419')
@section('label', 'Page Expired')
@section('heading', 'This Page Has Expired')
@section('message', 'The page was left open too long, so your session timed out. Sign in again, then redo the last step.')

@section('actions')
    {{-- Signs out first (uses the existing logout route), then lands on the login page. --}}
    <form method="POST" action="{{ route('logout') }}" class="m-0">
        @csrf
        <button type="submit" class="btn btn-asvi-primary err-btn">
            <i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>Sign In Again
        </button>
    </form>
@endsection
