@extends('layouts.app')

@section('title', 'Calendar')
@section('page-title', 'Calendar')
@section('page-subtitle', 'What happened each day: POs issued and received, client deliveries, BOM checks')

@section('content')
    @include('dashboard.partials.operations-calendar')
    @include('dashboard.partials.operations-calendar-script')
@endsection
