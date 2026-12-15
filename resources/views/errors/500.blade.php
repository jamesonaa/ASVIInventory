@extends('errors.layout')

@section('title', 'Something Went Wrong')
@section('code', '500')
@section('label', 'Server Error')
@section('heading', 'Something Went Wrong')
@section('message', 'The system ran into a problem on our side. Try again in a minute. If it keeps happening, tell the admin what you were doing.')

@section('actions')
    <a href="{{ url()->current() }}" class="btn btn-asvi-primary err-btn">
        <i class="bi bi-arrow-clockwise me-2" aria-hidden="true"></i>Try Again
    </a>
    <a href="{{ url('/') }}" class="err-link">Back to Home</a>
@endsection
