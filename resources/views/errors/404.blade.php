@extends('errors.layout')

@section('title', 'Page Not Found')
@section('code', '404')
@section('label', 'Not Found')
@section('heading', 'Page or Item Not Found')
@section('message', 'The link may be broken, the item or PO was deleted, or this module is currently turned off.')

@section('actions')
    <a href="{{ url('/') }}" class="btn btn-asvi-primary err-btn">
        <i class="bi bi-arrow-left me-2" aria-hidden="true"></i>Back to Home
    </a>
@endsection
