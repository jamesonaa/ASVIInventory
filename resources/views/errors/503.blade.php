@extends('errors.layout')

@section('title', 'Under Maintenance')
@section('code', '503')
@section('label', 'Maintenance')
@section('heading', 'Pollo Is Doing Maintenance')
@section('message', 'The system is being updated right now. Please come back in a few minutes.')

@section('actions')
    <a href="{{ url()->current() }}" class="btn btn-asvi-primary err-btn">
        <i class="bi bi-arrow-clockwise me-2" aria-hidden="true"></i>Try Again
    </a>
@endsection
