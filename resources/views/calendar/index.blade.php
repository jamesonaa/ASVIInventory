@extends('layouts.app')

@section('title', 'Calendar')
@section('page-title', 'Calendar')
@section('page-subtitle', 'Projects, deliveries and what was done each day')

@section('content')
    @include('dashboard.partials.operations-calendar')
    @include('dashboard.partials.operations-calendar-script')
@endsection
